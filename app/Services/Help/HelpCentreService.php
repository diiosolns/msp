<?php

declare(strict_types=1);

namespace App\Services\Help;

use App\Support\TenantContext;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class HelpCentreService
{
    public function layout(Authenticatable $user): string
    {
        $tenantId = app()->bound(TenantContext::class) ? app(TenantContext::class)->id() : null;
        return $tenantId ? 'layouts.app' : ((bool) ($user->is_platform_admin ?? false) ? 'layouts.platform' : 'layouts.app');
    }

    public function topics(): array
    {
        return config('microfinance_docs', []);
    }

    public function findTopic(string $slug): ?array
    {
        foreach ($this->topics() as $topic) {
            if (($topic['slug'] ?? null) === $slug) return $topic;
        }
        return null;
    }

    public function search(string $term): array
    {
        $term = trim($term);
        if ($term === '') return $this->topics();
        return array_values(array_filter($this->topics(), static function (array $topic) use ($term): bool {
            $text = implode(' ', [
                $topic['title'] ?? '', $topic['category'] ?? '',
                $topic['subtitle'] ?? '', $topic['intro'] ?? '',
                implode(' ', array_map(static fn (array $section): string =>
                    ($section['heading'] ?? '') . ' ' . implode(' ', $section['steps'] ?? []),
                    $topic['sections'] ?? [])),
            ]);
            return mb_stripos($text, $term) !== false;
        }));
    }

    public function adminContacts(): array
    {
        if (!config('microfinance_support.show_platform_admins', true) || !Schema::hasTable('sys_users')) return [];
        if (!Schema::hasColumn('sys_users', 'is_platform_admin') || !Schema::hasColumn('sys_users', 'email')) return [];

        $columns = ['id', 'name', 'email'];
        $hasPhone = Schema::hasColumn('sys_users', 'phone') && (bool) config('microfinance_support.show_admin_phones', false);
        if ($hasPhone) $columns[] = 'phone';

        $query = DB::table('sys_users')->where('is_platform_admin', 1);
        if (Schema::hasColumn('sys_users', 'status')) $query->where('status', 'active');
        $ids = config('microfinance_support.admin_user_ids', []);
        if ($ids) $query->whereIn('id', $ids);

        return $query->orderBy('name')->limit(25)->get($columns)->map(static function ($admin) use ($hasPhone): array {
            return [
                'name' => (string) ($admin->name ?: 'Platform administrator'),
                'email' => filter_var($admin->email, FILTER_VALIDATE_EMAIL) ? (string) $admin->email : null,
                'phone' => $hasPhone ? (string) ($admin->phone ?? '') : '',
            ];
        })->all();
    }

    public function supportDetails(): array
    {
        $admins = $this->adminContacts();
        $email = trim((string) config('microfinance_support.email', ''));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $email = '';
        // When no shared mailbox is configured, use a listed active administrator's email.
        if ($email === '') {
            foreach ($admins as $admin) {
                if ($admin['email']) { $email = $admin['email']; break; }
            }
        }
        $wa = preg_replace('/\D+/', '', (string) config('microfinance_support.whatsapp', ''));
        // WhatsApp expects international number without +, 00 or punctuation.
        if (str_starts_with($wa, '00')) $wa = substr($wa, 2);
        if (strlen($wa) < 8 || strlen($wa) > 15) $wa = '';

        return [
            'name' => config('microfinance_support.name', 'Platform Support'),
            'email' => $email,
            'whatsapp' => $wa,
            'admins' => $admins,
            'hours' => config('microfinance_support.hours'),
            'replyTime' => config('microfinance_support.reply_time'),
        ];
    }

    public function whatsappLink(string $number, string $message): ?string
    {
        $digits = preg_replace('/\D+/', '', $number);
        if (str_starts_with($digits, '00')) $digits = substr($digits, 2);
        if (strlen($digits) < 8 || strlen($digits) > 15) return null;
        return 'https://wa.me/' . $digits . '?text=' . rawurlencode($message);
    }
}
