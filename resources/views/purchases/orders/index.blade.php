@extends('tyro-dashboard::layouts.admin')

@section('title', 'Purchase Orders')

@section('breadcrumb')
<a href="{{ route($dashboardRoute::name('index')) }}">Dashboard</a>
<span class="breadcrumb-separator">/</span>
<a href="{{ route('purchases.index') }}">Purchases</a>
<span class="breadcrumb-separator">/</span>
<span>Purchase Orders</span>
@endsection

@section('content')
<div class="page-header">
    <div class="page-header-row">
        <div>
            <h1 class="page-title">Purchase Orders (ক্রয় অর্ডার / চাহিদা সিট)</h1>
            <p class="page-description">Raise a reorder sheet for a supplier's SR and convert it into a purchase chalan when stock arrives.</p>
        </div>
        <a href="{{ route('purchases.orders.create') }}" class="btn btn-primary">+ New Order</a>
    </div>
</div>

<div class="card filter-card" style="margin-bottom: 1rem;">
    <div class="card-body" style="padding: 1rem;">
        <form method="GET" action="{{ route('purchases.orders.index') }}" style="display: flex; gap: 0.75rem; align-items: flex-end; flex-wrap: wrap;">
            <div class="form-group" style="margin: 0; min-width: 150px;">
                <label class="form-label" style="font-size: 11px;">Status</label>
                <select name="status" class="form-select">
                    <option value="">All</option>
                    <option value="draft" {{ request('status') === 'draft' ? 'selected' : '' }}>Draft</option>
                    <option value="sent_to_sr" {{ request('status') === 'sent_to_sr' ? 'selected' : '' }}>Sent to SR</option>
                    <option value="converted" {{ request('status') === 'converted' ? 'selected' : '' }}>Converted</option>
                    <option value="cancelled" {{ request('status') === 'cancelled' ? 'selected' : '' }}>Cancelled</option>
                </select>
            </div>
            <div class="form-group" style="margin: 0; min-width: 200px;">
                <label class="form-label" style="font-size: 11px;">Supplier</label>
                <select name="supplier_id" class="form-select">
                    <option value="">All suppliers</option>
                    @foreach($suppliers as $s)
                        <option value="{{ $s->id }}" {{ request('supplier_id') == $s->id ? 'selected' : '' }}>{{ $s->name }}</option>
                    @endforeach
                </select>
            </div>
            <button type="submit" class="btn btn-primary">Filter</button>
        </form>
    </div>
</div>

<div class="card">
    @if($orders->count())
    <div class="table-container">
        <table class="table">
            <thead>
                <tr>
                    <th>Order No</th>
                    <th>Date</th>
                    <th>Supplier</th>
                    <th style="text-align: right;">Items</th>
                    <th style="text-align: right;">Est. Total (৳)</th>
                    <th style="text-align: center;">Status</th>
                    <th style="text-align: right;">Actions</th>
                </tr>
            </thead>
            <tbody>
                @foreach($orders as $o)
                <tr>
                    <td><a href="{{ route('purchases.orders.show', $o) }}" style="font-family: monospace; font-weight: 700; color: var(--primary);">{{ $o->order_no }}</a></td>
                    <td>{{ $o->order_date->format('d M, Y') }}</td>
                    <td>{{ $o->supplier?->name }}</td>
                    <td style="text-align: right;">{{ $o->total_items }}</td>
                    <td style="text-align: right; font-family: monospace; font-weight: 700;">৳{{ number_format($o->estimated_total, 2) }}</td>
                    <td style="text-align: center;">
                        <span class="badge {{ $o->status === 'converted' ? 'badge-success' : ($o->status === 'cancelled' ? 'badge-danger' : 'badge-secondary') }}">
                            {{ str_replace('_', ' ', ucfirst($o->status)) }}
                        </span>
                    </td>
                    <td style="text-align: right;">
                        <form action="{{ route('purchases.orders.destroy', $o) }}" method="POST" onsubmit="return confirm('অর্ডার মুছে ফেলবেন?');">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn-danger" style="padding: 2px 8px; font-size: 11px;">Delete</button>
                        </form>
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    @if($orders->hasPages()) <div class="pagination">{{ $orders->links() }}</div> @endif
    @else
    <div class="empty-state">
        <h3 class="empty-state-title">No purchase orders</h3>
        <p class="empty-state-description">Raise a reorder sheet when you need stock from a supplier.</p>
        <a href="{{ route('purchases.orders.create') }}" class="btn btn-primary">New Order</a>
    </div>
    @endif
</div>
@endsection
