<?php
namespace Tests\Unit;
use App\Support\Money\Decimal;
use PHPUnit\Framework\TestCase;
class DecimalTest extends TestCase {
 public function test_arithmetic_is_exact_where_floats_are_not(): void {
  $this->assertNotSame(0.3, 0.1 + 0.2);
  $this->assertTrue(Decimal::eq(Decimal::add('0.1','0.2'),'0.3'));
  // 9999999999999999.9999 cannot be held by a double; DECIMAL(20,4) can.
  $this->assertSame('9999999999999999.9999', Decimal::fmt(Decimal::add('9999999999999999.9998','0.0001')));
  $this->assertSame(1, Decimal::cmp('10000000000000000.0000','9999999999999999.9999'));
  $this->assertSame('0.0001', Decimal::fmt(Decimal::sub('1000000000000.0001','1000000000000')));
 }
 public function test_rounding_is_half_up_at_the_requested_scale(): void {
  $this->assertSame('2.6750', Decimal::fmt('2.67499999'));
  $this->assertSame('2.6749', Decimal::fmt('2.67494999'));
  $this->assertSame('1.0050', Decimal::fmt('1.00495'));
  $this->assertSame('0.33333333', Decimal::fmt(Decimal::div('1','3', Decimal::RATE), Decimal::RATE));
  $this->assertSame('12.3457', Decimal::fmt(Decimal::mul('1.23456789','10')));
 }
 public function test_input_validation(): void {
  $this->assertTrue(Decimal::isValid('12.3456'));
  $this->assertFalse(Decimal::isValid('12.34567'));
  $this->assertFalse(Decimal::isValid('-1'));
  $this->assertTrue(Decimal::isValid('-1', Decimal::MONEY, true));
  $this->assertFalse(Decimal::isValid('1e5'));
  $this->assertTrue(Decimal::isZero(null));
 }
}
