@extends('pdf.sheet')

@php($money = fn (int $cents) => number_format($cents / 100, 2, ',', ' ').' MAD')

@section('title', "Facture {$order->invoice->number}")
@section('foot')Facture de démonstration, issue d'un paiement simulé.@endsection

@section('content')
    <table class="head">
        <tr>
            <td>
                <h1>Facture</h1>
                <p>{{ $order->invoice->number }}<br><span class="soft">Émise le {{ $order->invoice->issued_at->locale('fr')->isoFormat('D MMMM YYYY') }}</span></p>
            </td>
            <td class="brand">EduFlow<br><span class="soft" style="font-weight: normal; font-size: 10pt">{{ $order->institution->name }}<br>{{ $order->institution->city }}</span></td>
        </tr>
    </table>

    <p class="soft" style="margin: 0">Facturé à</p>
    <p style="margin: 0 0 8mm"><strong>{{ $order->user->name }}</strong><br>{{ $order->user->email }}</p>

    <table class="lines">
        <tr><th>Désignation</th><th class="num">Montant</th></tr>
        <tr><td>{{ $order->label }}</td><td class="num">{{ $money($order->subtotal_cents) }}</td></tr>
        @if ($order->discount_cents > 0)
            <tr><td>Remise {{ $order->coupon?->code }}</td><td class="num">-{{ $money($order->discount_cents) }}</td></tr>
        @endif
        <tr><td style="border-bottom: 0"><strong>Total payé</strong></td><td class="num" style="border-bottom: 0; font-size: 14pt"><strong>{{ $money($order->total_cents) }}</strong></td></tr>
    </table>

    <p class="soft">Référence de commande {{ $order->reference }}, payée le {{ $order->paid_at?->format('d/m/Y') }}.</p>
@endsection
