<?php
namespace App\Services\Payments;
use Illuminate\Validation\ValidationException;
final class PaymentMoney
{
    public static function units(mixed $amount): int
    {
        $s=trim((string)$amount);
        if(!preg_match('/^-?\d{1,14}(?:\.\d{1,4})?$/D',$s)) throw ValidationException::withMessages(['amount'=>'Enter a valid amount with at most four decimal places.']);
        $negative=str_starts_with($s,'-');$s=ltrim($s,'-');[$whole,$fraction]=array_pad(explode('.',$s,2),2,'');
        $n=((int)$whole)*10000+(int)str_pad($fraction,4,'0');return $negative?-$n:$n;
    }
    public static function format(int $units): string
    { $neg=$units<0?'-':'';$units=abs($units);return $neg.intdiv($units,10000).'.'.str_pad((string)($units%10000),4,'0',STR_PAD_LEFT); }
}
