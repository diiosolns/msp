<?php
namespace App\Services\Savings;

use App\Models\Savings\SavingsProduct;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class SavingsProductService
{
    public function __construct(private readonly SavingsAccess $scope) {}
    public function create(array $data): SavingsProduct
    {
        $this->scope->authorize('savings.products.create');
        return DB::transaction(function () use ($data) {
            // Blank code: the next number from the savings product Number sequence.
            if (blank($data['code'] ?? null)) {
                $data['code'] = app(\App\Services\Tenancy\ReferenceNumberGenerator::class)->next($this->scope->tenantId(), 'savings_product');
            }
            $record = SavingsProduct::query()->create(array_merge($data, ['tenant_id' => $this->scope->tenantId()]));
            $this->scope->audit('savings.product.created', 'savings_products', $record->id, null, $record->toArray());
            return $record;
        }, 3);
    }
    public function update(int $id, array $data): SavingsProduct
    {
        $this->scope->authorize('savings.products.update');
        return DB::transaction(function () use ($id, $data) {
            $record = SavingsProduct::query()->where('tenant_id', $this->scope->tenantId())->lockForUpdate()->findOrFail($id);
            if (blank($data['code'] ?? null)) unset($data['code']); // blank keeps the current code
            $hasAccounts = $record->savingsAccounts()->exists();
            if ($hasAccounts && collect(['currency_code','product_type','interest_calculation'])->contains(fn ($key) => array_key_exists($key, $data) && (string) $data[$key] !== (string) $record->{$key})) {
                throw ValidationException::withMessages(['product' => 'Currency, type and interest calculation cannot change once accounts exist.']);
            }
            $before = $record->toArray();
            $record->fill($data)->save();
            $this->scope->audit('savings.product.updated', 'savings_products', $record->id, $before, $record->toArray());
            return $record;
        }, 3);
    }
}
