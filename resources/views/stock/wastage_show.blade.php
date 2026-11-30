@extends('tyro-dashboard::layouts.admin')

@section('title', 'Wastage Detail')

@section('breadcrumb')
<a href="{{ route($dashboardRoute::name('index')) }}">Dashboard</a>
<span class="breadcrumb-separator">/</span>
<a href="{{ route('wastages.index') }}">Stock Wastage</a>
<span class="breadcrumb-separator">/</span>
<span>{{ $wastage->wastage_no }}</span>
@endsection

@section('content')
@include('reports.partials.print-styles')

<div class="page-header no-print">
    <div class="page-header-row">
        <div>
            <h1 class="page-title">Wastage {{ $wastage->wastage_no }}</h1>
            <p class="page-description">{{ $wastage->date->format('d M, Y') }} · {{ \App\Models\StockWastage::reasonOptions()[$wastage->reason] ?? $wastage->reason }}</p>
        </div>
        <div style="display: flex; gap: 0.5rem;">
            <button onclick="window.print()" class="btn btn-primary">🖨️ Print</button>
            <a href="{{ route('wastages.index') }}" class="btn btn-secondary">← Back</a>
        </div>
    </div>
</div>

<div class="card" id="printable-report" style="padding: 1.5rem;">
    @include('reports.partials.header', ['reportTitle' => 'Stock Wastage Voucher (নষ্ট পণ্য ভাউচার)'])

    <table class="table" style="width: 100%;">
        <thead>
            <tr>
                <th>SL</th>
                <th>Product</th>
                <th style="text-align: right;">Quantity</th>
                <th style="text-align: right;">Unit Cost (৳)</th>
                <th style="text-align: right;">Line Cost (৳)</th>
            </tr>
        </thead>
        <tbody>
            @foreach($wastage->items as $i => $item)
            <tr>
                <td>{{ $i + 1 }}</td>
                <td>{{ $item->product?->name }}</td>
                <td style="text-align: right; font-family: monospace;">{{ number_format($item->quantity, 2) }} {{ $item->product?->unit?->short_code }}</td>
                <td style="text-align: right; font-family: monospace;">৳{{ number_format($item->unit_cost, 2) }}</td>
                <td style="text-align: right; font-family: monospace; font-weight: 700;">৳{{ number_format($item->line_cost, 2) }}</td>
            </tr>
            @endforeach
        </tbody>
        <tfoot>
            <tr style="background: var(--muted, rgba(148,163,184,0.08)); font-weight: 800;">
                <td colspan="2" style="text-align: right;">Total:</td>
                <td style="text-align: right; font-family: monospace;">{{ number_format($wastage->total_quantity, 2) }}</td>
                <td></td>
                <td style="text-align: right; font-family: monospace; color: var(--danger, #ef4444);">৳{{ number_format($wastage->total_cost, 2) }}</td>
            </tr>
        </tfoot>
    </table>

    @if($wastage->notes)
        <p style="margin-top: 12px; font-size: 12px;"><strong>Notes:</strong> {{ $wastage->notes }}</p>
    @endif

    @include('reports.partials.footer')
</div>
@endsection
