<?php
namespace Tests\Unit;
use PHPUnit\Framework\TestCase;
use App\Services\Loans\ScheduleGenerator;
class ScheduleGeneratorTest extends TestCase {
 public function test_schedule_principal_sums_to_original_principal(): void {
  $rows=(new ScheduleGenerator)->reducingBalance(1200000,18,12,'2026-11-01');
  $this->assertCount(12,$rows); $this->assertEqualsWithDelta(1200000,array_sum(array_column($rows,'principal_due')),0.05);
 }
}
