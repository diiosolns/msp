<?php

declare(strict_types=1);

namespace Tests\Feature\V1;

use App\Models\Loans\LoanProduct;
use Illuminate\Database\Eloquent\Model;
use ReflectionClass;

/** Phase 2: models read and write DECIMAL columns at their exact scale (no float, no cents rounding). */
final class MoneyPrecisionTest extends MariaDbTestCase
{
    public function test_every_model_decimal_cast_matches_the_column_scale(): void
    {
        $schema = json_decode((string) file_get_contents(base_path('database/schema/v1_release_schema.json')), true);
        $wrong = [];
        $checked = 0;
        foreach (glob(app_path('Models/{,*/}*.php'), GLOB_BRACE) as $file) {
            $class = 'App\\Models\\' . str_replace([app_path('Models') . '/', '/', '.php'], ['', '\\', ''], $file);
            if (!class_exists($class) || (new ReflectionClass($class))->isAbstract() || !is_subclass_of($class, Model::class)) {
                continue;
            }
            $model = new $class();
            foreach ($schema['tables'][$model->getTable()]['columns'] ?? [] as $column => $def) {
                if ($def['data_type'] !== 'decimal') {
                    continue;
                }
                $checked++;
                $cast = $model->getCasts()[$column] ?? 'none';
                if ($cast !== 'decimal:' . $def['scale']) {
                    $wrong[] = "{$class}::{$column} {$def['type']} cast {$cast}";
                }
            }
        }
        $this->assertGreaterThan(100, $checked);
        $this->assertSame([], $wrong);
    }

    public function test_four_decimal_amounts_and_eight_decimal_rates_round_trip_exactly(): void
    {
        $tenant = $this->tenant('PREC');
        app(\App\Support\TenantContext::class)->set($tenant->id);
        $product = LoanProduct::query()->forceCreate([
            'tenant_id' => $tenant->id, 'code' => 'PREC', 'name' => 'Precision', 'currency_code' => 'TZS',
            'min_principal' => '0.0001', 'max_principal' => '9999999999999999.9999', 'term_unit' => 'month',
            'interest_method' => 'flat', 'annual_interest_rate' => '18.12345678', 'repayment_frequency' => 'monthly', 'status' => 'active',
        ]);
        $fresh = LoanProduct::query()->findOrFail($product->id);
        $this->assertSame('0.0001', $fresh->min_principal);
        $this->assertSame('9999999999999999.9999', $fresh->max_principal);
        $this->assertSame('18.12345678', $fresh->annual_interest_rate);
    }
}
