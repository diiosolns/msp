{{-- Phase 7B: a status shown as text in a badge (colour is a hint, never the only signal). --}}
@props(['status' => null, 'label' => null])
@php
    $key = strtolower((string) $status);
    $tone = match (true) {
        in_array($key, ['active','approved','posted','completed','matched','verified','closed_ok','paid','settled','cleared','success'], true) => 'green',
        in_array($key, ['pending','pending_approval','submitted','in_review','under_review','awaiting','processing','journal_posted','journal_pending','confirmed'], true) => 'blue',
        in_array($key, ['draft','returned','approved_pending','pending_disbursement','partially_paid','overdue','in_arrears','expired','timing','disputed'], true) => 'orange',
        in_array($key, ['rejected','cancelled','failed','reversed','written_off','exception','unmatched','internal_only','provider_only','blocked','suspended'], true) => 'red',
        default => 'secondary',
    };
    $text = $label ?? ucfirst(str_replace('_', ' ', (string) $status));
@endphp
<span {{ $attributes->class(['badge', 'msp-status', "bg-{$tone}-lt"]) }}>{{ $text }}</span>
