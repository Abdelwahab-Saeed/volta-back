@props(['status'])

@php
    $tone = ['paid' => 'badge-success', 'awaiting' => 'badge-warning', 'refund_needed' => 'badge-danger'][$status] ?? 'badge-neutral';
@endphp
<span class="{{ $tone }} whitespace-nowrap">{{ \App\View\PaymentLabels::ORDER[$status] ?? $status }}</span>
