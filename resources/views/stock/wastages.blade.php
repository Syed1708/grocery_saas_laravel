@extends('tyro-dashboard::layouts.admin')

@section('title', 'Stock Wastage')

@section('breadcrumb')
<a href="{{ route($dashboardRoute::name('index')) }}">Dashboard</a>
<span class="breadcrumb-separator">/</span>
<span>Stock Wastage</span>
@endsection

@section('content')
<div class="page-header">
    <div class="page-header-row">
        <div>
            <h1 class="page-title">Stock Wastage (স্টক ক্ষতি ও নষ্ট পণ্য)</h1>
            <p class="page-description">Write off damaged, expired or spoiled stock. Losses are valued at purchase cost and counted in P&amp;L.</p>
        </div>
        <a href="{{ route('wastages.create') }}" class="btn btn-primary">+ Record Wastage</a>
    </div>
</div>

<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 1rem; margin-bottom: 1rem;">
    <div class="card">
        <div class="card-body" style="padding: 1rem 1.25rem;">
            <div style="font-size: 0.75rem; text-transform: uppercase; color: var(--muted-foreground); font-weight: 600;">Loss This Month</div>
            <div style="font-size: 1.5rem; font-weight: 700; color: var(--danger, #ef4444); margin-top: 0.25rem;">৳{{ number_format($lossThisMonth, 2) }}</div>
        </div>
    </div>
    <div class="card">
        <div class="card-body" style="padding: 1rem 1.25rem;">
            <div style="font-size: 0.75rem; text-transform: uppercase; color: var(--muted-foreground); font-weight: 600;">Total Loss</div>
            <div style="font-size: 1.5rem; font-weight: 700; margin-top: 0.25rem;">৳{{ number_format($totalLoss, 2) }}</div>
        </div>
    </div>
</div>

<div class="card filter-card" style="margin-bottom: 1rem;">
    <div class="card-body" style="padding: 1rem;">
        <form method="GET" action="{{ route('wastages.index') }}" style="display: flex; gap: 0.75rem; align-items: flex-end; flex-wrap: wrap;">
            <div class="form-group" style="margin: 0; min-width: 200px;">
                <label class="form-label" style="font-size: 11px;">Reason</label>
                <select name="reason" class="form-select">
                    <option value="">All reasons</option>
                    @foreach(\App\Models\StockWastage::reasonOptions() as $value => $label)
                        <option value="{{ $value }}" {{ request('reason') === $value ? 'selected' : '' }}>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="form-group" style="margin: 0;">
                <label class="form-label" style="font-size: 11px;">From</label>
                <input type="date" name="from_date" class="form-input" value="{{ request('from_date') }}">
            </div>
            <div class="form-group" style="margin: 0;">
                <label class="form-label" style="font-size: 11px;">To</label>
                <input type="date" name="to_date" class="form-input" value="{{ request('to_date') }}">
            </div>
            <button type="submit" class="btn btn-primary">Filter</button>
            @if(request()->hasAny(['reason', 'from_date', 'to_date']))
                <a href="{{ route('wastages.index') }}" class="btn btn-secondary">Clear</a>
            @endif
        </form>
    </div>
</div>

<div class="card">
    @if($wastages->count())
    <div class="table-container">
        <table class="table">
            <thead>
                <tr>
                    <th>Wastage No</th>
                    <th>Date</th>
                    <th>Reason</th>
                    <th>Items</th>
                    <th style="text-align: right;">Qty</th>
                    <th style="text-align: right;">Loss (৳)</th>
                    <th style="text-align: right;">Actions</th>
                </tr>
            </thead>
            <tbody>
                @foreach($wastages as $w)
                <tr>
                    <td><a href="{{ route('wastages.show', $w) }}" style="font-family: monospace; font-weight: 700; color: var(--primary);">{{ $w->wastage_no }}</a></td>
                    <td>{{ $w->date->format('d M, Y') }}</td>
                    <td><span class="badge badge-danger">{{ \App\Models\StockWastage::reasonOptions()[$w->reason] ?? $w->reason }}</span></td>
                    <td style="font-size: 12px;">
                        @foreach($w->items->take(3) as $item)
                            <div>{{ $item->product?->name }} — {{ number_format($item->quantity, 2) }}</div>
                        @endforeach
                        @if($w->items->count() > 3)
                            <div style="color: var(--muted-foreground);">+{{ $w->items->count() - 3 }} more</div>
                        @endif
                    </td>
                    <td style="text-align: right; font-family: monospace;">{{ number_format($w->total_quantity, 2) }}</td>
                    <td style="text-align: right; font-family: monospace; font-weight: 700; color: var(--danger, #ef4444);">৳{{ number_format($w->total_cost, 2) }}</td>
                    <td style="text-align: right;">
                        <form action="{{ route('wastages.destroy', $w) }}" method="POST" onsubmit="return confirm('ওয়েস্টেজ মুছে স্টক ফেরত দেবেন?');">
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
    @if($wastages->hasPages()) <div class="pagination">{{ $wastages->links() }}</div> @endif
    @else
    <div class="empty-state">
        <h3 class="empty-state-title">No wastage recorded</h3>
        <p class="empty-state-description">Record spoiled or damaged stock to keep inventory and P&amp;L accurate.</p>
        <a href="{{ route('wastages.create') }}" class="btn btn-primary">Record Wastage</a>
    </div>
    @endif
</div>
@endsection
