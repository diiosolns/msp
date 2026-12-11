{{-- Phase 7B: a monetary amount, right-aligned with tabular figures and its currency. The stored decimal string
     is shown exactly (thousands separated); with :decimals it is rounded half away from zero on its digits.
     Nothing is converted to float. See App\Support\Ui\Money. --}}
@props(['amount' => null, 'currency' => null, 'decimals' => null])
@php($p = \App\Support\Ui\Money::parts($amount, $decimals === null ? null : (int) $decimals))
<span {{ $attributes->class(['msp-money', 'msp-negative' => $p['negative']]) }}>@if($currency && ! $p['empty'])<span class="msp-ccy">{{ $currency }}</span>@endif{{ $p['text'] }}</span>
