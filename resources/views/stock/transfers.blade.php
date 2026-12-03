@extends('tyro-dashboard::layouts.admin')

@section('title', 'Stock Transfers')

@section('breadcrumb')
<a href="{{ route($dashboardRoute::name('index')) }}">Dashboard</a>
<span class="breadcrumb-separator">/</span>
<span>Stock Transfers</span>
@endsection

@section('content')
<div class="page-header">
    <div class="page-header-row">
        <div>
            <h1 class="page-title">Inter-Branch Stock Transfers (শাখার মধ্যে স্টক স্থানান্তর)</h1>
            <p class="page-description">Dispatch stock to another branch, then confirm receipt and reconcile any transit damage.</p>
        </div>
        <a href="{{ route('stock-transfers.create') }}" class="btn btn-primary">+ New Transfer</a>
    </div>
</div>

<div class="card filter-card" style="margin-bottom: 1rem;">
    <div class="card-body" style="padding: 1rem;">
        <form method="GET" action="{{ route('stock-transfers.index') }}" style="display: flex; gap: 0.75rem; align-items: flex-end; flex-wrap: wrap;">
            <div class="form-group" style="margin: 0; min-width: 160px;">
                <label class="form-label" style="font-size: 11px;">Status</label>
                <select name="status" class="form-select">
                    <option value="">All statuses</option>
                    <option value="dispatched" {{ request('status') === 'dispatched' ? 'selected' : '' }}>Dispatched</option>
                    <option value="completed" {{ request('status') === 'completed' ? 'selected' : '' }}>Completed</option>
                    <option value="cancelled" {{ request('status') === 'cancelled' ? 'selected' : '' }}>Cancelled</option>
                </select>
            </div>
            <div class="form-group" style="margin: 0; min-width: 160px;">
                <label class="form-label" style="font-size: 11px;">Direction</label>
                <select name="direction" class="form-select">
                    <option value="">Both</option>
                    <option value="sent" {{ request('direction') === 'sent' ? 'selected' : '' }}>Sent from this branch</option>
                    <option value="received" {{ request('direction') === 'received' ? 'selected' : '' }}>Received by this branch</option>
                </select>
            </div>
            <button type="submit" class="btn btn-primary">Filter</button>
            @if(request()->hasAny(['status', 'direction']))
                <a href="{{ route('stock-transfers.index') }}" class="btn btn-secondary">Clear</a>
            @endif
        </form>
    </div>
</div>

<div class="card">
    @if($transfers->count())
    <div class="table-container">
        <table class="table">
            <thead>
                <tr>
                    <th>Transfer No</th>
                    <th>Dispatch</th>
                    <th>From → To</th>
                    <th style="text-align: right;">Items</th>
                    <th style="text-align: right;">Value (৳)</th>
                    <th style="text-align: center;">Status</th>
                    <th style="text-align: right;">Actions</th>
                </tr>
            </thead>
            <tbody>
                @foreach($transfers as $t)
                <tr>
                    <td><a href="{{ route('stock-transfers.show', $t) }}" style="font-family: monospace; font-weight: 700; color: var(--primary);">{{ $t->transfer_no }}</a></td>
                    <td>{{ $t->dispatch_date->format('d M, Y') }}</td>
                    <td style="font-size: 12px;">{{ $t->fromBranch?->name }} <span style="color: var(--muted-foreground);">→</span> {{ $t->toBranch?->name }}</td>
                    <td style="text-align: right;">{{ $t->total_items }}</td>
                    <td style="text-align: right; font-family: monospace; font-weight: 700;">৳{{ number_format($t->total_cost, 2) }}</td>
                    <td style="text-align: center;">
                        <span class="badge {{ $t->status === 'completed' ? 'badge-success' : ($t->status === 'cancelled' ? 'badge-danger' : 'badge-secondary') }}">
                            {{ ucfirst($t->status) }}
                        </span>
                    </td>
                    <td>
                        <div class="action-buttons" style="justify-content: flex-end;">
                            <a href="{{ route('stock-transfers.show', $t) }}" class="btn btn-secondary">View</a>
                            @if($t->status === 'dispatched' && (int) $t->to_branch_id === (int) (session('active_branch_id') ?? 0))
                                <a href="{{ route('stock-transfers.show', $t) }}" class="btn btn-primary">Receive</a>
                            @endif
                        </div>
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    @if($transfers->hasPages()) <div class="pagination">{{ $transfers->links() }}</div> @endif
    @else
    <div class="empty-state">
        <h3 class="empty-state-title">No transfers yet</h3>
        <p class="empty-state-description">Move stock between branches to keep each branch's inventory accurate.</p>
        <a href="{{ route('stock-transfers.create') }}" class="btn btn-primary">New Transfer</a>
    </div>
    @endif
</div>
@endsection
