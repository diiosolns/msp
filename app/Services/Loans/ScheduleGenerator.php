<?php
namespace App\Services\Loans;
use Carbon\CarbonImmutable;
final class ScheduleGenerator {
    public function reducingBalance(float $principal,float $annualRate,int $termMonths,string $firstDueDate): array {
        if($principal<=0 || $termMonths<=0) throw new \InvalidArgumentException('Principal and term must be positive.');
        $r=($annualRate/100)/12; $payment=$r>0 ? $principal*$r/(1-pow(1+$r,-$termMonths)) : $principal/$termMonths;
        $balance=$principal; $date=CarbonImmutable::parse($firstDueDate); $rows=[];
        for($i=1;$i<=$termMonths;$i++){
            $interest=round($balance*$r,2); $principalDue=$i===$termMonths ? round($balance,2) : round($payment-$interest,2);
            $balance=max(0,round($balance-$principalDue,2));
            $rows[]=['installment_no'=>$i,'due_date'=>$date->addMonths($i-1)->toDateString(),'principal_due'=>$principalDue,'interest_due'=>$interest,'fees_due'=>0,'penalty_due'=>0,'total_due'=>round($principalDue+$interest,2),'principal_paid'=>0,'interest_paid'=>0,'fees_paid'=>0,'penalty_paid'=>0,'status'=>'pending'];
        } return $rows;
    }
}
