@extends('tyro-dashboard::layouts.admin')

@section('title', 'Stock Transfer Detail')

@section('breadcrumb')
<a href="{{ route($dashboardRoute::name('index')) }}">Dashboard</a>
<span class="breadcrumb-separator">/</span>
<a href="{{ route('stock-transfers.index') }}">Stock Transfers</a>
<span class="breadcrumb-separator">/</span>
<span>{{ $transfer->transfer_no }}</span>
@endsection

@section('content')
@include('reports.partials.print-styles')

<div class="page-header no-print">
    <div class="page-header-row">
        <div>
            <h1 class="page-title">Transfer {{ $transfer->transfer_no }}</h1>
            <p class="page-description">{{ $transfer->fromBranch?->name }} → {{ $transfer->toBranch?->name }} · Dispatched {{ $transfer->dispatch_date->format('d M, Y') }}</p>
        </div>
        <div style="display: flex; gap: 0.5rem;">
            <button onclick="window.print()" class="btn btn-primary">🖨️ Print</button>
            <a href="{{ route('stock-transfers.index') }}" class="btn btn-secondary">← Back</a>
        </div>
    </div>
</div>

<div class="card" style="margin-bottom: 1rem;">
    <div class="card-body" style="display: flex; gap: 2rem; flex-wrap: wrap;">
        <div>
            <span style="font-size: 0.7rem; text-transform: uppercase; color: var(--muted-foreground);">Status</span>
            <div style="margin-top: 4px;">
                <span class="badge {{ $transfer->status === 'completed' ? 'badge-success' : ($transfer->status === 'cancelled' ? 'badge-danger' : 'badge-secondary') }}">
                    {{ ucfirst($transfer->status) }}
                </span>
            </div>
        </div>
        <div>
            <span style="font-size: 0.7rem; text-transform: uppercase; color: var(--muted-foreground);">Items / Value</span>
            <div style="font-weight: 700; margin-top: 4px;">{{ $transfer->total_items }} items · ৳{{ number_format($transfer->total_cost, 2) }}</div>
        </div>
        @if($transfer->driver_name)
        <div>
            <span style="font-size: 0.7rem; text-transform: uppercase; color: var(--muted-foreground);">Driver / Vehicle</span>
            <div style="margin-top: 4px;">{{ $transfer->driver_name }} {{ $transfer->driver_phone ? '· ' . $transfer->driver_phone : '' }} {{ $transfer->vehicle_no ? '· ' . $transfer->vehicle_no : '' }}</div>
        </div>
        @endif
        @if($transfer->receive_date)
        <div>
            <span style="font-size: 0.7rem; text-transform: uppercase; color: var(--muted-foreground);">Received</span>
            <div style="margin-top: 4px;">{{ $transfer->receive_date->format('d M, Y') }}</div>
        </div>
        @endif
    </div>
</div>

<div class="card" id="printable-report" style="padding: 1.5rem;">
    @include('reports.partials.header', ['reportTitle' => 'Stock Transfer Challan (স্টক ট্রান্সফার চালান)'])

    <table class="table" style="width: 100%;">
        <thead>
            <tr>
                <th>SL</th>
                <th>Product</th>
                <th style="text-align: right;">Sent</th>
                <th style="text-align: right;">Received</th>
                <th style="text-align: right;">Damage</th>
                <th style="text-align: right;">Unit Cost (৳)</th>
                <th style="text-align: right;">Line Cost (৳)</th>
            </tr>
        </thead>
        <tbody>
            @foreach($transfer->items as $i => $item)
            <tr>
                <td>{{ $i + 1 }}</td>
                <td>{{ $item->product?->name }}</td>
                <td style="text-align: right; font-family: monospace;">{{ number_format($item->quantity_sent, 2) }}</td>
                <td style="text-align: right; font-family: monospace;">{{ $item->quantity_received !== null ? number_format($item->quantity_received, 2) : '—' }}</td>
                <td style="text-align: right; font-family: monospace; color: {{ (float) $item->transit_damage > 0 ? 'var(--danger, #ef4444)' : 'inherit' }};">
                    {{ (float) $item->transit_damage > 0 ? number_format($item->transit_damage, 2) : '—' }}
                </td>
                <td style="text-align: right; font-family: monospace;">৳{{ number_format($item->unit_cost, 2) }}</td>
                <td style="text-align: right; font-family: monospace; font-weight: 700;">৳{{ number_format($item->line_cost, 2) }}</td>
            </tr>
            @endforeach
        </tbody>
    </table>

    @include('reports.partials.footer')
</div>

@if($transfer->status === 'dispatched')
<div class="card no-print" style="margin-top: 1rem;">
    <div class="card-body">
        <h3 style="font-size: 0.95rem; font-weight: 700; margin-bottom: 0.75rem;">Confirm Receipt (গ্রহণ নিশ্চিত করুন)</h3>
        <p style="font-size: 12px; color: var(--muted-foreground); margin-bottom: 0.75rem;">
            Every line must reconcile: <strong>received + damaged = sent</strong>. Transit damage is auto-logged as branch wastage.
        </p>

        <form action="{{ route('stock-transfers.receive', $transfer) }}" method="POST">
            @csrf

            <div class="form-group" style="max-width 220px; margin-bottom: 1rem;">
                <label class="form-label" style="font-size: 11px;">Receive Date</label>
                <input type="date" name="receive_date" class="form-input" value="{{ now()->toDateString() }}" required style="max-width: 220px;">
            </div>

            <div class="table-container">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Product</th>
                            <th style="text-align: right;">Sent</th>
                            <th style="text-align: right;">Received</th>
                            <th style="text-align: right;">Damaged</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($transfer->items as $i => $item)
                        <tr>
                            <td>
                                {{ $item->product?->name }}
                                <input type="hidden" name="items[{{ $i }}][id]" value="{{ $item->id }}">
                            </td>
                            <td style="text-align: right; font-family: monospace;">{{ number_format($item->quantity_sent, 2) }}</td>
                            <td style="text-align: right;">
                                <input type="number" step="0.01" min="0" max="{{ $item->quantity_sent }}"
                                    name="items[{{ $i }}][quantity_received]" class="form-input"
                                    value="{{ $item->quantity_sent }}" style="text-align: right; max-width: 120px; margin-left: auto;">
                            </td>
                            <td style="text-align: right;">
                                <input type="number" step="0.01" min="0" max="{{ $item->quantity_sent }}"
                                    name="items[{{ $i }}][transit_damage]" class="form-input"
                                    value="0" style="text-align: right; max-width: 120px; margin-left: auto;">
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div style="display: flex; gap: 0.75rem; justify-content: flex-end; margin-top: 1rem;">
                <button type="submit" class="btn btn-primary">Confirm Receipt</button>
            </div>
        </form>

        <form action="{{ route('stock-transfers.cancel', $transfer) }}" method="POST" style="margin-top: 1rem; padding-top: 1rem; border-top: 1px solid var(--border);"
              onsubmit="return confirm('ট্রান্সফার বাতিল করে স্টক ফেরত দেবেন?');">
            @csrf
            <button type="submit" class="btn btn-danger">Cancel Transfer</button>
        </form>
    </div>
</div>
@endif
@endsection
