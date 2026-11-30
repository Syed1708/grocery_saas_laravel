@extends('tyro-dashboard::layouts.admin')

@section('title', 'Purchase Order Detail')

@section('breadcrumb')
<a href="{{ route($dashboardRoute::name('index')) }}">Dashboard</a>
<span class="breadcrumb-separator">/</span>
<a href="{{ route('purchases.orders.index') }}">Purchase Orders</a>
<span class="breadcrumb-separator">/</span>
<span>{{ $order->order_no }}</span>
@endsection

@section('content')
@include('reports.partials.print-styles')

<div class="page-header no-print">
    <div class="page-header-row">
        <div>
            <h1 class="page-title">Purchase Order {{ $order->order_no }}</h1>
            <p class="page-description">{{ $order->supplier?->name }} · {{ $order->order_date->format('d M, Y') }}</p>
        </div>
        <div style="display: flex; gap: 0.5rem;">
            <button onclick="window.print()" class="btn btn-primary">🖨️ Print</button>
            <a href="{{ route('purchases.orders.index') }}" class="btn btn-secondary">← Back</a>
        </div>
    </div>
</div>

<div class="card no-print" style="margin-bottom: 1rem;">
    <div class="card-body" style="display: flex; gap: 1rem; align-items: flex-end; flex-wrap: wrap;">
        <form action="{{ route('purchases.orders.status', $order) }}" method="POST" style="display: flex; gap: 0.5rem; align-items: flex-end;">
            @csrf
            @method('PATCH')
            <div class="form-group" style="margin: 0;">
                <label class="form-label" style="font-size: 11px;">Update Status</label>
                <select name="status" class="form-select">
                    <option value="draft" {{ $order->status === 'draft' ? 'selected' : '' }}>Draft</option>
                    <option value="sent_to_sr" {{ $order->status === 'sent_to_sr' ? 'selected' : '' }}>Sent to SR</option>
                    <option value="converted" {{ $order->status === 'converted' ? 'selected' : '' }}>Converted</option>
                    <option value="cancelled" {{ $order->status === 'cancelled' ? 'selected' : '' }}>Cancelled</option>
                </select>
            </div>
            <button type="submit" class="btn btn-primary">Update</button>
        </form>
        <a href="{{ route('purchases.create') }}" class="btn btn-secondary">Create Purchase Chalan</a>
    </div>
</div>

<div class="card" id="printable-report" style="padding: 1.5rem;">
    @include('reports.partials.header', ['reportTitle' => 'Purchase Order / Demand Sheet (ক্রয় অর্ডার)'])

    <table class="table" style="width: 100%;">
        <thead>
            <tr>
                <th>SL</th>
                <th>Product</th>
                <th style="text-align: right;">Ordered Qty</th>
                <th style="text-align: right;">Stock at Order</th>
                <th style="text-align: right;">Unit Cost (৳)</th>
                <th style="text-align: right;">Line Total (৳)</th>
            </tr>
        </thead>
        <tbody>
            @foreach($order->items as $i => $item)
            <tr>
                <td>{{ $i + 1 }}</td>
                <td>{{ $item->product?->name }}</td>
                <td style="text-align: right; font-family: monospace;">{{ number_format($item->quantity, 2) }}</td>
                <td style="text-align: right; font-family: monospace; color: var(--muted-foreground);">{{ number_format($item->current_stock, 2) }}</td>
                <td style="text-align: right; font-family: monospace;">৳{{ number_format($item->unit_cost, 2) }}</td>
                <td style="text-align: right; font-family: monospace; font-weight: 700;">৳{{ number_format($item->line_total, 2) }}</td>
            </tr>
            @endforeach
        </tbody>
        <tfoot>
            <tr style="background: var(--muted, rgba(148,163,184,0.08)); font-weight: 800;">
                <td colspan="5" style="text-align: right;">Estimated Total:</td>
                <td style="text-align: right; font-family: monospace;">৳{{ number_format($order->estimated_total, 2) }}</td>
            </tr>
        </tfoot>
    </table>

    @include('reports.partials.footer')
</div>
@endsection
