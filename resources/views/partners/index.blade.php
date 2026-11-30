@extends('tyro-dashboard::layouts.admin')

@section('title', 'Family Partner Ledger')

@section('breadcrumb')
<a href="{{ route($dashboardRoute::name('index')) }}">Dashboard</a>
<span class="breadcrumb-separator">/</span>
<span>Family Ledger</span>
@endsection

@section('content')
<div class="page-header">
    <div class="page-header-row">
        <div>
            <h1 class="page-title">Family Partner Ledger (পারিবারিক খতিয়ান)</h1>
            <p class="page-description">Track partner equity, personal drawings, household bills and home groceries separately from shop P&L.</p>
        </div>
        <a href="{{ route('partners.create') }}" class="btn btn-primary">+ Add Partner</a>
    </div>
</div>

<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 1rem; margin-bottom: 1rem;">
    <div class="card">
        <div class="card-body" style="padding: 1rem 1.25rem;">
            <div style="font-size: 0.75rem; text-transform: uppercase; color: var(--muted-foreground); font-weight: 600;">Total Capital In (মোট মূলধন)</div>
            <div style="font-size: 1.5rem; font-weight: 700; color: var(--success, #10b981); margin-top: 0.25rem;">৳{{ number_format($totalCapital, 2) }}</div>
        </div>
    </div>
    <div class="card">
        <div class="card-body" style="padding: 1rem 1.25rem;">
            <div style="font-size: 0.75rem; text-transform: uppercase; color: var(--muted-foreground); font-weight: 600;">Total Drawings (মোট উত্তোলন)</div>
            <div style="font-size: 1.5rem; font-weight: 700; color: var(--danger, #ef4444); margin-top: 0.25rem;">৳{{ number_format($totalDrawings, 2) }}</div>
        </div>
    </div>
    <div class="card">
        <div class="card-body" style="padding: 1rem 1.25rem;">
            <div style="font-size: 0.75rem; text-transform: uppercase; color: var(--muted-foreground); font-weight: 600;">Home Groceries (বাজার)</div>
            <div style="font-size: 1.5rem; font-weight: 700; color: var(--warning, #f59e0b); margin-top: 0.25rem;">৳{{ number_format($totalRations, 2) }}</div>
        </div>
    </div>
    <div class="card">
        <div class="card-body" style="padding: 1rem 1.25rem;">
            <div style="font-size: 0.75rem; text-transform: uppercase; color: var(--muted-foreground); font-weight: 600;">Net Partner Equity</div>
            <div style="font-size: 1.5rem; font-weight: 700; color: var(--primary, #0ea5e9); margin-top: 0.25rem;">৳{{ number_format($totalEquity, 2) }}</div>
        </div>
    </div>
</div>

<div class="card">
    @if($partners->count())
    <div class="table-container">
        <table class="table">
            <thead>
                <tr>
                    <th>Partner</th>
                    <th>Relationship</th>
                    <th>Equity %</th>
                    <th style="text-align: right;">Opening Capital</th>
                    <th style="text-align: right;">Current Balance</th>
                    <th style="text-align: center;">Entries</th>
                    <th style="text-align: center;">Status</th>
                    <th style="text-align: right;">Actions</th>
                </tr>
            </thead>
            <tbody>
                @foreach($partners as $p)
                <tr>
                    <td>
                        <a href="{{ route('partners.show', $p) }}" style="font-weight: 700; color: var(--primary);">{{ $p->name }}</a>
                        @if($p->phone)<div style="font-size: 11px; color: var(--muted-foreground);">{{ $p->phone }}</div>@endif
                    </td>
                    <td><span class="badge badge-secondary">{{ ucfirst($p->relationship) }}</span></td>
                    <td>{{ number_format($p->equity_percent, 2) }}%</td>
                    <td style="text-align: right;">৳{{ number_format($p->opening_capital, 2) }}</td>
                    <td style="text-align: right; font-weight: 700; color: {{ $p->current_balance < 0 ? 'var(--danger, #ef4444)' : 'var(--success, #10b981)' }};">
                        ৳{{ number_format($p->current_balance, 2) }}
                    </td>
                    <td style="text-align: center;">
                        <span class="badge badge-secondary">{{ $p->transactions_count }} tx</span>
                        <span class="badge badge-secondary">{{ $p->rations_count }} ration</span>
                    </td>
                    <td style="text-align: center;">
                        <span class="badge {{ $p->status === 'active' ? 'badge-success' : 'badge-danger' }}">{{ ucfirst($p->status) }}</span>
                    </td>
                    <td>
                        <div class="action-buttons" style="justify-content: flex-end;">
                            <a href="{{ route('partners.show', $p) }}" class="btn btn-secondary">Ledger</a>
                            <a href="{{ route('partners.edit', $p) }}" class="btn btn-secondary">Edit</a>
                        </div>
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    @if($partners->hasPages()) <div class="pagination">{{ $partners->links() }}</div> @endif
    @else
    <div class="empty-state">
        <h3 class="empty-state-title">No partners yet</h3>
        <p class="empty-state-description">Add the family members or partners who share this business.</p>
        <a href="{{ route('partners.create') }}" class="btn btn-primary">Add Partner</a>
    </div>
    @endif
</div>
@endsection
