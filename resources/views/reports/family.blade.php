@extends('tyro-dashboard::layouts.admin')

@section('title', 'Family Ledger Report')

@section('breadcrumb')
<a href="{{ route($dashboardRoute::name('index')) }}">Dashboard</a>
<span class="breadcrumb-separator">/</span>
<span>Reports</span>
<span class="breadcrumb-separator">/</span>
<span>Family Ledger</span>
@endsection

@section('content')
@include('reports.partials.print-styles')

<div class="page-header no-print">
    <div class="page-header-row">
        <div>
            <h1 class="page-title">Family Partner Statement (পারিবারিক খতিয়ান রিপোর্ট)</h1>
            <p class="page-description">Partner drawings, household bills and home groceries, kept separate from shop P&amp;L.</p>
        </div>
        <div style="display: flex; gap: 0.5rem;">
            <a href="{{ request()->fullUrlWithQuery(['export' => 'csv']) }}" class="btn btn-secondary">⬇ CSV</a>
            <button onclick="window.print()" class="btn btn-primary">🖨️ Print / PDF</button>
        </div>
    </div>
</div>

<div class="card filter-card no-print" style="margin-bottom: 1.5rem;">
    <div class="card-body" style="padding: 1rem;">
        <form method="GET" action="{{ route('reports.family') }}" style="display: flex; gap: 1rem; align-items: flex-end; flex-wrap: wrap;">
            <div class="form-group" style="margin: 0; min-width: 200px;">
                <label class="form-label" style="font-size: 0.75rem;">Partner</label>
                <select name="partner_id" class="form-select" style="height: 38px;">
                    <option value="">Select partner</option>
                    @foreach($partners as $p)
                        <option value="{{ $p->id }}" {{ request('partner_id') == $p->id ? 'selected' : '' }}>{{ $p->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="form-group" style="margin: 0; min-width: 160px;">
                <label class="form-label" style="font-size: 0.75rem;">Statement Type</label>
                <select name="statement_type" class="form-select" style="height: 38px;">
                    <option value="all" {{ $statementType === 'all' ? 'selected' : '' }}>All Movements</option>
                    <option value="drawings" {{ $statementType === 'drawings' ? 'selected' : '' }}>Drawings / Bills Only</option>
                    <option value="rations" {{ $statementType === 'rations' ? 'selected' : '' }}>Home Groceries Only</option>
                </select>
            </div>
            <div class="form-group" style="margin: 0;">
                <label class="form-label" style="font-size: 0.75rem;">From Date</label>
                <input type="date" name="from_date" value="{{ $fromDate }}" class="form-input" style="height: 38px;">
            </div>
            <div class="form-group" style="margin: 0;">
                <label class="form-label" style="font-size: 0.75rem;">To Date</label>
                <input type="date" name="to_date" value="{{ $toDate }}" class="form-input" style="height: 38px;">
            </div>
            <button type="submit" class="btn btn-primary" style="height: 38px;">Show Statement</button>
            <a href="{{ route('reports.family') }}" class="btn btn-secondary" style="height: 38px; display: flex; align-items: center;">Reset</a>
        </form>
    </div>
</div>

@if($selectedPartner)
<div class="card" id="printable-report" style="padding: 1.5rem;">
    @include('reports.partials.header', ['reportTitle' => 'Partner Statement: ' . $selectedPartner->name])

    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 1rem; background: var(--muted, rgba(148,163,184,0.08)); border: 1px solid var(--border); padding: 12px; border-radius: 8px; margin-bottom: 16px;">
        <div>
            <span style="font-size: 0.7rem; color: var(--muted-foreground); text-transform: uppercase;">Partner</span>
            <strong style="display: block; font-size: 0.95rem;">{{ $selectedPartner->name }}</strong>
        </div>
        <div>
            <span style="font-size: 0.7rem; color: var(--muted-foreground); text-transform: uppercase;">Relationship</span>
            <strong style="display: block; font-size: 0.95rem;">{{ ucfirst($selectedPartner->relationship) }}</strong>
        </div>
        <div>
            <span style="font-size: 0.7rem; color: var(--muted-foreground); text-transform: uppercase;">Current Balance</span>
            <strong style="display: block; font-size: 1.05rem; font-family: monospace;">৳{{ number_format($selectedPartner->current_balance, 2) }}</strong>
        </div>
        <div>
            <span style="font-size: 0.7rem; color: var(--muted-foreground); text-transform: uppercase;">Period</span>
            <strong style="display: block; font-size: 0.9rem;">{{ date('d M, Y', strtotime($fromDate)) }} – {{ date('d M, Y', strtotime($toDate)) }}</strong>
        </div>
    </div>

    @if($statementType !== 'rations')
    <h3 style="font-size: 0.9rem; font-weight: 800; border-bottom: 1px solid var(--border); padding-bottom: 4px; margin-bottom: 8px;">Movements (লেনদেন)</h3>
    <div class="table-container" style="margin-bottom: 16px;">
        <table class="table" style="width: 100%;">
            <thead>
                <tr>
                    <th>Voucher</th>
                    <th>Date</th>
                    <th>Type</th>
                    <th>Purpose</th>
                    <th style="text-align: right;">Amount (৳)</th>
                </tr>
            </thead>
            <tbody>
                @forelse($transactions as $t)
                <tr>
                    <td style="font-family: monospace;">{{ $t->voucher_no }}</td>
                    <td style="font-family: monospace;">{{ $t->transaction_date->format('d/m/Y') }}</td>
                    <td>{{ str_replace('_', ' ', ucfirst($t->type)) }}</td>
                    <td>{{ $t->purpose ?? '—' }}</td>
                    <td style="text-align: right; font-family: monospace; font-weight: 700;">{{ $t->isInflow() ? '+' : '−' }}৳{{ number_format($t->amount, 2) }}</td>
                </tr>
                @empty
                <tr><td colspan="5" style="text-align: center; color: var(--muted-foreground);">কোনো লেনদেন নেই।</td></tr>
                @endforelse
            </tbody>
            <tfoot>
                <tr style="background: var(--muted, rgba(148,163,184,0.08)); font-weight: 800;">
                    <td colspan="4" style="text-align: right;">Capital In (+) / Drawings Out (−):</td>
                    <td style="text-align: right; font-family: monospace;">৳{{ number_format($totalInjected, 2) }} / ৳{{ number_format($totalDrawn, 2) }}</td>
                </tr>
            </tfoot>
        </table>
    </div>
    @endif

    @if($statementType !== 'drawings')
    <h3 style="font-size: 0.9rem; font-weight: 800; border-bottom: 1px solid var(--border); padding-bottom: 4px; margin-bottom: 8px;">Home Groceries (পারিবারিক বাজার)</h3>
    <div class="table-container">
        <table class="table" style="width: 100%;">
            <thead>
                <tr>
                    <th>Ration No</th>
                    <th>Date</th>
                    <th>Items</th>
                    <th style="text-align: right;">Total Cost (৳)</th>
                </tr>
            </thead>
            <tbody>
                @forelse($rations as $r)
                <tr>
                    <td style="font-family: monospace;">{{ $r->ration_no }}</td>
                    <td style="font-family: monospace;">{{ $r->ration_date->format('d/m/Y') }}</td>
                    <td style="font-size: 12px;">
                        @foreach($r->items as $item)
                            {{ $item->product?->name }} ({{ number_format($item->quantity, 2) }}){{ !$loop->last ? ', ' : '' }}
                        @endforeach
                    </td>
                    <td style="text-align: right; font-family: monospace; font-weight: 700;">৳{{ number_format($r->total_cost, 2) }}</td>
                </tr>
                @empty
                <tr><td colspan="4" style="text-align: center; color: var(--muted-foreground);">কোনো বাজার নেই।</td></tr>
                @endforelse
            </tbody>
            <tfoot>
                <tr style="background: var(--muted, rgba(148,163,184,0.08)); font-weight: 800;">
                    <td colspan="3" style="text-align: right;">Total Home Groceries:</td>
                    <td style="text-align: right; font-family: monospace;">৳{{ number_format($totalRations, 2) }}</td>
                </tr>
            </tfoot>
        </table>
    </div>
    @endif
</div>
@else
<div class="card">
    <div class="empty-state">
        <h3 class="empty-state-title">Select a partner</h3>
        <p class="empty-state-description">Choose a partner above to generate their statement.</p>
    </div>
</div>
@endif
@endsection
