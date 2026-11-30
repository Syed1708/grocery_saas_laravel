@extends('tyro-dashboard::layouts.admin')

@section('title', 'Purchase Return Detail')

@section('breadcrumb')
<a href="{{ route($dashboardRoute::name('index')) }}">Dashboard</a>
<span class="breadcrumb-separator">/</span>
<a href="{{ route('purchases.returns.index') }}">Purchase Returns</a>
<span class="breadcrumb-separator">/</span>
<span>{{ $return->return_no }}</span>
@endsection

@section('content')
@include('reports.partials.print-styles')

<div class="page-header no-print">
    <div class="page-header-row">
        <div>
            <h1 class="page-title">Purchase Return {{ $return->return_no }}</h1>
            <p class="page-description">{{ $return->supplier?->name }} · {{ $return->return_date->format('d M, Y') }}</p>
        </div>
        <div style="display: flex; gap: 0.5rem;">
            <button onclick="window.print()" class="btn btn-primary">🖨️ Print</button>
            <a href="{{ route('purchases.returns.index') }}" class="btn btn-secondary">← Back</a>
        </div>
    </div>
</div>

<div class="card" id="printable-report" style="padding: 1.5rem;">
    @include('reports.partials.header', ['reportTitle' => 'Purchase Return Voucher (মহাজন ফেরত ভাউচার)'])

    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 1rem; background: var(--muted, rgba(148,163,184,0.08)); border: 1px solid var(--border); padding: 12px; border-radius: 8px; margin-bottom: 16px;">
        <div>
            <span style="font-size: 0.7rem; color: var(--muted-foreground); text-transform: uppercase;">Supplier</span>
            <strong style="display: block;">{{ $return->supplier?->name }}</strong>
        </div>
        <div>
            <span style="font-size: 0.7rem; color: var(--muted-foreground); text-transform: uppercase;">Settlement</span>
            <strong style="display: block;">{{ str_replace('_', ' ', ucfirst($return->settlement_type)) }}</strong>
        </div>
        <div>
            <span style="font-size: 0.7rem; color: var(--muted-foreground); text-transform: uppercase;">Refund / Due Cut</span>
            <strong style="display: block; font-family: monospace;">৳{{ number_format($return->refund_amount, 2) }} / ৳{{ number_format($return->due_deduction, 2) }}</strong>
        </div>
        <div>
            <span style="font-size: 0.7rem; color: var(--muted-foreground); text-transform: uppercase;">Total</span>
            <strong style="display: block; font-family: monospace;">৳{{ number_format($return->total_amount, 2) }}</strong>
        </div>
    </div>

    <table class="table" style="width: 100%;">
        <thead>
            <tr>
                <th>SL</th>
                <th>Product</th>
                <th style="text-align: right;">Qty</th>
                <th style="text-align: right;">Unit Cost (৳)</th>
                <th style="text-align: right;">Line Total (৳)</th>
                <th>Reason</th>
            </tr>
        </thead>
        <tbody>
            @foreach($return->items as $i => $item)
            <tr>
                <td>{{ $i + 1 }}</td>
                <td>{{ $item->product?->name }}</td>
                <td style="text-align: right; font-family: monospace;">{{ number_format($item->quantity, 2) }}</td>
                <td style="text-align: right; font-family: monospace;">৳{{ number_format($item->unit_cost, 2) }}</td>
                <td style="text-align: right; font-family: monospace; font-weight: 700;">৳{{ number_format($item->line_total, 2) }}</td>
                <td>{{ $item->reason ?? '—' }}</td>
            </tr>
            @endforeach
        </tbody>
    </table>

    @include('reports.partials.footer')
</div>
@endsection
