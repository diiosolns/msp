<?php

namespace App\Services\Platform;

use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use stdClass;

class PlatformSubscriptionService
{
    public const STATUSES = ['pending', 'trialing', 'active', 'past_due', 'suspended', 'cancelled', 'expired'];

    public function find(int $id): stdClass
    {
        return DB::table('sub_subscriptions as s')
            ->join('tenant_institutions as t', 't.id', '=', 's.tenant_id')
            ->join('sub_plans as p', 'p.id', '=', 's.plan_id')
            ->select('s.*', 't.legal_name as tenant_name', 't.code as tenant_code', 'p.name as plan_name', 'p.code as plan_code', 'p.billing_cycle as plan_billing_cycle')
            ->where('s.id', $id)->first() ?? abort(404);
    }

    public function browse(array $filters): LengthAwarePaginator
    {
        $q = DB::table('sub_subscriptions as s')
            ->join('tenant_institutions as t', 't.id', '=', 's.tenant_id')
            ->join('sub_plans as p', 'p.id', '=', 's.plan_id')
            ->select('s.*', 't.legal_name as tenant_name', 't.code as tenant_code', 'p.name as plan_name');

        if (!empty($filters['search'])) {
            $search = trim($filters['search']);
            $q->where(function ($query) use ($search) {
                $query->where('t.legal_name', 'like', "%{$search}%")
                    ->orWhere('t.code', 'like', "%{$search}%")
                    ->orWhere('p.name', 'like', "%{$search}%")
                    ->orWhere('s.id', 'like', "%{$search}%");
            });
        }
        if (!empty($filters['status'])) $q->where('s.status', $filters['status']);
        if (!empty($filters['tenant_id'])) $q->where('s.tenant_id', $filters['tenant_id']);
        if (!empty($filters['plan_id'])) $q->where('s.plan_id', $filters['plan_id']);
        return $q->orderByDesc('s.id')->paginate(15)->withQueryString();
    }

    public function tenants(): \Illuminate\Support\Collection
    {
        return DB::table('tenant_institutions')->select('id', 'legal_name', 'code')->orderBy('legal_name')->get();
    }

    public function plans(): \Illuminate\Support\Collection
    {
        return DB::table('sub_plans')->select('id', 'name', 'code', 'price', 'currency_code', 'billing_cycle', 'is_active')
            ->orderBy('name')->get();
    }

    public function save(array $data, ?int $id = null, ?int $actorId = null): int
    {
        return DB::transaction(function () use ($data, $id, $actorId) {
            $current = $id ? DB::table('sub_subscriptions')->where('id', $id)->lockForUpdate()->first() : null;
            if ($id && !$current) abort(404);

            $tenantId = (int) $data['tenant_id'];
            $planId = (int) $data['plan_id'];
            $plan = DB::table('sub_plans')->where('id', $planId)->first();
            if (!$plan) throw ValidationException::withMessages(['plan_id' => 'The selected plan does not exist.']);
            if (!$id && !(bool)$plan->is_active) throw ValidationException::withMessages(['plan_id' => 'Select an active plan for a new subscription.']);

            $start = Carbon::parse($data['starts_at']);
            $end = !empty($data['ends_at']) ? Carbon::parse($data['ends_at']) : null;
            $trial = !empty($data['trial_ends_at']) ? Carbon::parse($data['trial_ends_at']) : null;
            if ($end && $end->lte($start)) throw ValidationException::withMessages(['ends_at' => 'End must be after start.']);
            if ($trial && ($trial->lt($start) || ($end && $trial->gt($end)))) {
                throw ValidationException::withMessages(['trial_ends_at' => 'Trial end must fall between the start and end dates.']);
            }

            $status = $data['status'];
            if (in_array($status, ['active', 'trialing'], true)) {
                $conflict = DB::table('sub_subscriptions')->where('tenant_id', $tenantId)
                    ->whereIn('status', ['active', 'trialing'])
                    ->when($id, fn($q) => $q->where('id', '<>', $id))
                    ->where(function ($q) use ($start, $end) {
                        // Overlapping interval check, treating null end as unbounded.
                        $q->whereNull('ends_at')->orWhere('ends_at', '>', $start->toDateTimeString());
                    })
                    ->when($end, fn($q) => $q->where('starts_at', '<', $end->toDateTimeString()))
                    ->exists();
                if ($conflict) throw ValidationException::withMessages(['status' => 'This institution already has an overlapping active or trial subscription.']);
            }

            $cancelledAt = $current?->cancelled_at;
            if ($status === 'cancelled' && $current?->status !== 'cancelled') $cancelledAt = now()->toDateTimeString();
            if ($status !== 'cancelled') $cancelledAt = null;

            $values = [
                'tenant_id' => $tenantId, 'plan_id' => $planId, 'status' => $status,
                'starts_at' => $start->toDateTimeString(), 'ends_at' => $end?->toDateTimeString(),
                'trial_ends_at' => $trial?->toDateTimeString(), 'cancelled_at' => $cancelledAt,
                'billing_currency' => strtoupper($data['billing_currency']),
                'agreed_price' => $data['agreed_price'],
                'metadata' => empty($data['metadata']) ? null : json_encode(json_decode($data['metadata'], true), JSON_THROW_ON_ERROR),
                'updated_at' => now(),
            ];
            if ($id) {
                if ($current->tenant_id != $tenantId && DB::table('sub_invoices')->where('subscription_id', $id)->exists()) {
                    throw ValidationException::withMessages(['tenant_id' => 'Cannot change institution after invoices have been issued.']);
                }
                if ($current->billing_currency !== $values['billing_currency'] && DB::table('sub_invoices')->where('subscription_id', $id)->exists()) {
                    throw ValidationException::withMessages(['billing_currency' => 'Cannot change billing currency after invoices have been issued.']);
                }
                DB::table('sub_subscriptions')->where('id', $id)->update($values);
                $result = $id;
            } else {
                $values['created_at'] = now();
                $result = DB::table('sub_subscriptions')->insertGetId($values);
            }
            Log::notice('Platform subscription saved', ['subscription_id' => $result, 'actor_id' => $actorId, 'action' => $id ? 'update' : 'create']);
            return $result;
        }, 3);
    }

    public function renew(int $id, string $newEnd, ?int $actorId): void
    {
        DB::transaction(function () use ($id, $newEnd, $actorId) {
            $row = DB::table('sub_subscriptions')->where('id', $id)->lockForUpdate()->first();
            if (!$row) abort(404);
            if (in_array($row->status, ['cancelled', 'suspended'], true)) {
                throw ValidationException::withMessages(['ends_at' => 'Suspended or cancelled subscriptions require administrative review before renewal.']);
            }
            $base = $row->ends_at && Carbon::parse($row->ends_at)->isFuture() ? Carbon::parse($row->ends_at) : now();
            $end = Carbon::parse($newEnd);
            if ($end->lte($base) || $end->lte(Carbon::parse($row->starts_at))) {
                throw ValidationException::withMessages(['ends_at' => 'The new expiry must be later than the current expiry (or today if already expired).']);
            }
            $conflict = DB::table('sub_subscriptions')->where('tenant_id', $row->tenant_id)->where('id', '<>', $id)
                ->whereIn('status', ['active', 'trialing'])
                ->where('starts_at', '<', $end->toDateTimeString())
                ->where(fn($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', $row->starts_at))->exists();
            if ($conflict) throw ValidationException::withMessages(['ends_at' => 'Renewal overlaps another active subscription.']);
            DB::table('sub_subscriptions')->where('id', $id)->update(['ends_at' => $end, 'status' => 'active', 'cancelled_at' => null, 'updated_at' => now()]);
            Log::notice('Platform subscription renewed (billing not generated)', ['subscription_id' => $id, 'actor_id' => $actorId, 'new_end' => $newEnd]);
        }, 3);
    }

    public function cancel(int $id, ?int $actorId): void
    {
        DB::transaction(function () use ($id, $actorId) {
            $row = DB::table('sub_subscriptions')->where('id', $id)->lockForUpdate()->first();
            if (!$row) abort(404);
            if ($row->status === 'cancelled') throw ValidationException::withMessages(['status' => 'Subscription is already cancelled.']);
            DB::table('sub_subscriptions')->where('id', $id)->update(['status' => 'cancelled', 'cancelled_at' => now(), 'updated_at' => now()]);
            Log::warning('Platform subscription cancelled', ['subscription_id' => $id, 'actor_id' => $actorId]);
        }, 3);
    }

    public function delete(int $id, ?int $actorId): void
    {
        DB::transaction(function () use ($id, $actorId) {
            $row = DB::table('sub_subscriptions')->where('id', $id)->lockForUpdate()->first();
            if (!$row) abort(404);
            if (!in_array($row->status, ['pending', 'cancelled', 'expired'], true)) {
                throw ValidationException::withMessages(['delete' => 'Only pending, cancelled or expired subscriptions may be deleted. Cancel an active subscription first.']);
            }
            if (DB::table('sub_invoices')->where('subscription_id', $id)->exists()) {
                throw ValidationException::withMessages(['delete' => 'Subscription has invoices and must be retained for billing history.']);
            }
            DB::table('sub_subscriptions')->where('id', $id)->delete();
            Log::warning('Platform subscription deleted', ['subscription_id' => $id, 'actor_id' => $actorId]);
        }, 3);
    }

    public function invoices(int $id): \Illuminate\Support\Collection
    {
        return DB::table('sub_invoices')->where('subscription_id', $id)->orderByDesc('issued_at')->limit(50)->get();
    }

    public function payments(int $id): \Illuminate\Support\Collection
    {
        return DB::table('sub_payments as pay')
            ->join('sub_invoices as inv', 'inv.id', '=', 'pay.invoice_id')
            ->where('inv.subscription_id', $id)
            ->whereColumn('pay.tenant_id', 'inv.tenant_id')
            ->select('pay.*', 'inv.invoice_number')->orderByDesc('pay.paid_at')->limit(50)->get();
    }
}
