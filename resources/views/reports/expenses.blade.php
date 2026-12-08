@extends('tyro-dashboard::layouts.admin')

@section('title', 'Expense Report')

@section('breadcrumb')
<a href="{{ route($dashboardRoute::name('index')) }}">Dashboard</a>
<span class="breadcrumb-separator">/</span>
<a href="{{ route('reports.index') }}">Reports</a>
<span class="breadcrumb-separator">/</span>
<span>Expenses</span>
@endsection

@section('content')
<div class="page-header no-print">
    <div class="page-header-row">
        <div>
            <h1 class="page-title">Expense Report (দোকানের যাবতীয় খরচ)</h1>
            <p class="page-description">Petty cash, rent, utilities and every other overhead — by category and payment channel.</p>
        </div>
        <div style="display: flex; gap: 0.5rem;">
            <a href="{{ request()->fullUrlWithQuery(['export' => 'csv']) }}" class="btn btn-secondary">⬇ CSV</a>
            <button onclick="window.print()" class="btn btn-primary">🖨️ Print / PDF</button>
        </div>
    </div>
</div>

{{-- KPI strip --}}
<div class="no-print" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 1rem; margin-bottom: 1.25rem;">
    <div class="card">
        <div class="card-body" style="padding: 1rem 1.25rem;">
            <div style="font-size: 0.72rem; text-transform: uppercase; letter-spacing: 0.03em; color: var(--muted-foreground); font-weight: 700;">Total Spend</div>
            <div style="font-size: 1.45rem; font-weight: 700; margin-top: 0.25rem; font-family: ui-monospace, monospace; color: var(--danger, #ef4444);">৳{{ number_format($totalExpense, 2) }}</div>
            <div style="font-size: 0.75rem; color: var(--muted-foreground); margin-top: 0.15rem;">All categories in range</div>
        </div>
    </div>
    <div class="card">
        <div class="card-body" style="padding: 1rem 1.25rem;">
            <div style="font-size: 0.72rem; text-transform: uppercase; letter-spacing: 0.03em; color: var(--muted-foreground); font-weight: 700;">Cash Out</div>
            <div style="font-size: 1.45rem; font-weight: 700; margin-top: 0.25rem; font-family: ui-monospace, monospace;">৳{{ number_format($cashExpense, 2) }}</div>
            <div style="font-size: 0.75rem; color: var(--muted-foreground); margin-top: 0.15rem;">Paid from the drawer</div>
        </div>
    </div>
    <div class="card">
        <div class="card-body" style="padding: 1rem 1.25rem;">
            <div style="font-size: 0.72rem; text-transform: uppercase; letter-spacing: 0.03em; color: var(--muted-foreground); font-weight: 700;">Bank &amp; Wallets</div>
            <div style="font-size: 1.45rem; font-weight: 700; margin-top: 0.25rem; font-family: ui-monospace, monospace;">৳{{ number_format($bankExpense + $walletExpense, 2) }}</div>
            <div style="font-size: 0.75rem; color: var(--muted-foreground); margin-top: 0.15rem;">Bank ৳{{ number_format($bankExpense, 2) }} · MFS ৳{{ number_format($walletExpense, 2) }}</div>
        </div>
    </div>
    <div class="card">
        <div class="card-body" style="padding: 1rem 1.25rem;">
            <div style="font-size: 0.72rem; text-transform: uppercase; letter-spacing: 0.03em; color: var(--muted-foreground); font-weight: 700;">Vouchers</div>
            <div style="font-size: 1.45rem; font-weight: 700; margin-top: 0.25rem; font-family: ui-monospace, monospace;">{{ $totalVouchers }}</div>
            <div style="font-size: 0.75rem; color: var(--muted-foreground); margin-top: 0.15rem;">Recorded entries</div>
        </div>
    </div>
</div>

{{-- Filters --}}
<div class="card filter-card no-print" style="margin-bottom: 1.5rem;">
    <div class="card-body" style="padding: 1rem;">
        <form method="GET" action="{{ route('reports.expenses') }}" style="display: flex; gap: 0.75rem; align-items: flex-end; flex-wrap: wrap;">
            <div class="form-group" style="margin: 0; min-width: 150px;">
                <label class="form-label" style="font-size: 0.75rem;">From Date</label>
                <input type="date" name="from_date" value="{{ $fromDate }}" class="form-input">
            </div>
            <div class="form-group" style="margin: 0; min-width: 150px;">
                <label class="form-label" style="font-size: 0.75rem;">To Date</label>
                <input type="date" name="to_date" value="{{ $toDate }}" class="form-input">
            </div>
            <div class="form-group" style="margin: 0; min-width: 170px;">
                <label class="form-label" style="font-size: 0.75rem;">Category</label>
                <select name="category_id" class="form-select">
                    <option value="">All categories</option>
                    @foreach($categories as $category)
                        <option value="{{ $category->id }}" @selected((string) $categoryId === (string) $category->id)>{{ $category->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="form-group" style="margin: 0; min-width: 160px;">
                <label class="form-label" style="font-size: 0.75rem;">Payment Method</label>
                <select name="payment_method" class="form-select">
                    <option value="">All methods</option>
                    @foreach(\App\Helpers\PaymentMethods::options() as $value => $label)
                        <option value="{{ $value }}" @selected($paymentMethod === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="form-group" style="margin: 0; min-width: 200px; flex: 1;">
                <label class="form-label" style="font-size: 0.75rem;">Search</label>
                <input type="text" name="search" value="{{ $search }}" class="form-input" placeholder="Voucher, reference or note…">
            </div>
            <div style="display: flex; gap: 0.5rem;">
                <button type="submit" class="btn btn-primary" style="padding: 0.5rem 1rem;">Filter</button>
                <a href="{{ route('reports.expenses') }}" class="btn btn-secondary" style="padding: 0.5rem 1rem;">Reset</a>
            </div>
        </form>
    </div>
</div>

{{-- Category breakdown --}}
@if($categoryStats->isNotEmpty())
<div class="card no-print" style="margin-bottom: 1.5rem;">
    <div class="card-body" style="padding: 1.15rem 1.25rem;">
        <h2 style="font-size: 0.8rem; font-weight: 800; text-transform: uppercase; letter-spacing: 0.04em; margin: 0 0 1rem;">Spend by Category (খাতভিত্তিক বিশ্লেষণ)</h2>

        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(230px, 1fr)); gap: 0.85rem;">
            @foreach($categoryStats as $stat)
                <div style="border: 1px solid var(--border); border-radius: 9px; padding: 0.85rem 0.95rem;">
                    <div style="display: flex; align-items: baseline; justify-content: space-between; gap: 0.5rem;">
                        <strong style="font-size: 0.82rem;">{{ $stat['name'] }}</strong>
                        <span style="font-size: 0.68rem; font-weight: 700; font-family: ui-monospace, monospace; color: var(--primary, #2563eb);">{{ $stat['percent'] }}%</span>
                    </div>
                    <div style="font-size: 0.68rem; color: var(--muted-foreground); margin-top: 2px;">{{ $stat['vouchers'] }} {{ \Illuminate\Support\Str::plural('voucher', $stat['vouchers']) }}</div>
                    <div style="font-size: 0.95rem; font-weight: 700; font-family: ui-monospace, monospace; color: var(--danger, #ef4444); margin-top: 0.35rem;">৳{{ number_format($stat['total'], 2) }}</div>
                    <div style="height: 5px; border-radius: 999px; background: var(--muted, rgba(148,163,184,0.18)); margin-top: 0.5rem; overflow: hidden;">
                        <div style="height: 100%; width: {{ min($stat['percent'], 100) }}%; background: var(--primary, #2563eb); border-radius: 999px;"></div>
                    </div>
                </div>
            @endforeach
        </div>
    </div>
</div>
@endif

{{-- Voucher table (printable) --}}
<div class="card" id="printable-report" style="padding: 1.5rem;">
    @include('reports.partials.header', ['reportTitle' => 'Expense Report (দোকানের যাবতীয় খরচ)'])

    <table class="table" style="width: 100%;">
        <thead>
            <tr>
                <th>Voucher</th>
                <th>Date</th>
                <th>Category</th>
                <th>Payment Method</th>
                <th>Spent By</th>
                <th>Reference / Note</th>
                <th style="text-align: right;">Amount (৳)</th>
            </tr>
        </thead>
        <tbody>
            @forelse($expenses as $expense)
            <tr>
                <td style="font-family: monospace; font-weight: 700;">{{ $expense->voucher_no }}</td>
                <td style="font-family: monospace;">{{ $expense->expense_date?->format('d/m/Y') }}</td>
                <td>{{ $expense->category?->name ?? '—' }}</td>
                <td>{{ \App\Helpers\PaymentMethods::label($expense->payment_method) }}</td>
                <td>{{ $expense->user?->name ?? '—' }}</td>
                <td style="font-size: 12px;">{{ $expense->reference ?: ($expense->note ?: '—') }}</td>
                <td style="text-align: right; font-family: monospace; font-weight: 700; color: #b91c1c;">৳{{ number_format($expense->amount, 2) }}</td>
            </tr>
            @empty
            <tr><td colspan="7" style="text-align: center;">এই সময়ের জন্য কোনো খরচ পাওয়া যায়নি।</td></tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr style="background: var(--muted, rgba(148, 163, 184, 0.05)); font-weight: 800;">
                <td colspan="6" style="text-align: right;">মোট খরচ (Total):</td>
                <td style="text-align: right; font-family: monospace; color: #b91c1c;">৳{{ number_format($totalExpense, 2) }}</td>
            </tr>
        </tfoot>
    </table>

    @if($expenses->hasPages())
        <div class="pagination no-print" style="margin-top: 1rem;">{{ $expenses->links() }}</div>
    @endif

    @include('reports.partials.footer')
</div>

@include('reports.partials.print-styles')
@endsection
