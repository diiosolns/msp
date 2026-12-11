<?php
namespace Tests\Unit;
use PHPUnit\Framework\TestCase;
use App\Services\Loans\ScheduleGenerator;
use App\Support\Money\Decimal;
class ScheduleGeneratorTest extends TestCase {
 public function test_schedule_principal_sums_to_original_principal(): void {
  $rows=(new ScheduleGenerator)->reducingBalance(1200000,18,12,'2026-11-01');
  $this->assertCount(12,$rows); $this->assertEqualsWithDelta(1200000,array_sum(array_column($rows,'principal_due')),0.05);
 }
 public function test_schedule_is_exact_for_large_principal_with_fractional_cents(): void {
  // 15 significant digits plus four decimals: beyond what a double represents exactly.
  $rows=(new ScheduleGenerator)->reducingBalance('987654321098.7654','18.50000000',36,'2026-11-01');
  $this->assertTrue(Decimal::eq(Decimal::add(...array_column($rows,'principal_due')),'987654321098.7654'));
  foreach($rows as $row){
   $this->assertMatchesRegularExpression('/^\d+\.\d{4}$/',$row['principal_due']);
   $this->assertTrue(Decimal::eq($row['total_due'],Decimal::add($row['principal_due'],$row['interest_due'])));
  }
  // First month's interest: 987654321098.7654 × 18.5% / 12 = 15226337450.2726..., to cents.
  $this->assertSame('15226337450.2700',$rows[0]['interest_due']);
 }
 public function test_zero_rate_splits_principal_and_last_installment_takes_the_remainder(): void {
  $rows=(new ScheduleGenerator)->reducingBalance('100.00',0,3,'2026-11-01');
  $this->assertSame(['33.3300','33.3300','33.3400'],array_column($rows,'principal_due'));
 }
}
