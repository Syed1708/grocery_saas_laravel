@extends('tyro-dashboard::layouts.admin')

@section('title', 'Reports')

@section('breadcrumb')
<a href="{{ route($dashboardRoute::name('index')) }}">Dashboard</a>
<span class="breadcrumb-separator">/</span>
<span>Reports</span>
@endsection

@section('content')
<div class="page-header">
    <div class="page-header-row">
        <div>
            <h1 class="page-title">Reports &amp; Financials (রিপোর্ট হাব)</h1>
            <p class="page-description">Every report in one place — pick a module, then set its date range and filters.</p>
        </div>
    </div>
</div>

{{-- Live KPI strip --}}
<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 1rem; margin-bottom: 1.75rem;">
    <div class="card">
        <div class="card-body" style="padding: 1rem 1.25rem;">
            <div style="font-size: 0.72rem; text-transform: uppercase; letter-spacing: 0.03em; color: var(--muted-foreground); font-weight: 700;">Today's Sales</div>
            <div style="font-size: 1.45rem; font-weight: 700; margin-top: 0.25rem; font-family: ui-monospace, monospace;">৳{{ number_format($stats['todaySalesTotal'], 2) }}</div>
            <div style="font-size: 0.75rem; color: var(--muted-foreground); margin-top: 0.15rem;">{{ $stats['todayInvoicesCount'] }} {{ Str::plural('invoice', $stats['todayInvoicesCount']) }} today</div>
        </div>
    </div>

    <div class="card">
        <div class="card-body" style="padding: 1rem 1.25rem;">
            <div style="font-size: 0.72rem; text-transform: uppercase; letter-spacing: 0.03em; color: var(--muted-foreground); font-weight: 700;">Today's Collected</div>
            <div style="font-size: 1.45rem; font-weight: 700; margin-top: 0.25rem; font-family: ui-monospace, monospace; color: var(--success, #10b981);">৳{{ number_format($stats['todayCollected'], 2) }}</div>
            <div style="font-size: 0.75rem; color: var(--muted-foreground); margin-top: 0.15rem;">Cash &amp; digital at counter</div>
        </div>
    </div>

    <div class="card">
        <div class="card-body" style="padding: 1rem 1.25rem;">
            <div style="font-size: 0.72rem; text-transform: uppercase; letter-spacing: 0.03em; color: var(--muted-foreground); font-weight: 700;">Customer Dues (বাকি)</div>
            <div style="font-size: 1.45rem; font-weight: 700; margin-top: 0.25rem; font-family: ui-monospace, monospace; color: var(--danger, #ef4444);">৳{{ number_format($stats['customerDue'], 2) }}</div>
            <div style="font-size: 0.75rem; color: var(--muted-foreground); margin-top: 0.15rem;">Outstanding receivables</div>
        </div>
    </div>

    <div class="card">
        <div class="card-body" style="padding: 1rem 1.25rem;">
            <div style="font-size: 0.72rem; text-transform: uppercase; letter-spacing: 0.03em; color: var(--muted-foreground); font-weight: 700;">Low Stock Alerts</div>
            <div style="font-size: 1.45rem; font-weight: 700; margin-top: 0.25rem; font-family: ui-monospace, monospace; color: {{ $stats['lowStockCount'] > 0 ? 'var(--warning, #f59e0b)' : 'var(--success, #10b981)' }};">{{ $stats['lowStockCount'] }} {{ Str::plural('item', $stats['lowStockCount']) }}</div>
            <div style="font-size: 0.75rem; color: var(--muted-foreground); margin-top: 0.15rem;">Below alert buffer</div>
        </div>
    </div>
</div>

{{-- Report catalogue --}}
<div style="display: flex; align-items: baseline; justify-content: space-between; margin-bottom: 0.75rem; gap: 1rem; flex-wrap: wrap;">
    <h2 style="font-size: 0.82rem; font-weight: 800; text-transform: uppercase; letter-spacing: 0.04em; margin: 0; color: var(--foreground);">Specialized Reporting Modules (সকল রিপোর্ট মডিউল)</h2>
    <span style="font-size: 0.75rem; color: var(--muted-foreground);">Select a module to view its filters</span>
</div>

<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 1rem;">
    @foreach($cards as $card)
        <a href="{{ route($card['route']) }}"
           class="card report-hub-card"
           style="text-decoration: none; color: inherit; display: flex; flex-direction: column; justify-content: space-between; padding: 1.15rem; border: 1px solid var(--border); transition: box-shadow 0.15s ease, border-color 0.15s ease, transform 0.15s ease;">

            <div>
                <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 0.7rem;">
                    <span aria-hidden="true" style="width: 38px; height: 38px; border-radius: 9px; display: flex; align-items: center; justify-content: center; font-size: 1.05rem; background: {{ $card['color'] }}1a;">
                        {{ $card['icon'] }}
                    </span>
                    <span style="font-size: 0.6rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.05em; padding: 2px 8px; border-radius: 999px; background: var(--muted, rgba(148,163,184,0.12)); color: var(--muted-foreground);">
                        {{ $card['badge'] }}
                    </span>
                </div>

                <h3 style="font-size: 0.9rem; font-weight: 700; margin: 0 0 0.4rem; line-height: 1.3;">{{ $card['title'] }}</h3>
                <p style="font-size: 0.76rem; color: var(--muted-foreground); line-height: 1.5; margin: 0;">{{ $card['description'] }}</p>
            </div>

            <div style="display: flex; align-items: center; justify-content: space-between; margin-top: 0.9rem; padding-top: 0.7rem; border-top: 1px solid var(--border);">
                <div>
                    <div style="font-size: 0.62rem; text-transform: uppercase; letter-spacing: 0.04em; color: var(--muted-foreground);">{{ $card['metric_label'] }}</div>
                    <div style="font-size: 0.8rem; font-weight: 700; font-family: ui-monospace, monospace;">{{ $card['metric_value'] }}</div>
                </div>
                <span style="font-size: 0.85rem; color: var(--muted-foreground);">→</span>
            </div>
        </a>
    @endforeach
</div>

<style>
    .report-hub-card:hover {
        border-color: var(--primary, #2563eb) !important;
        box-shadow: 0 4px 14px rgba(15, 23, 42, 0.10);
        transform: translateY(-1px);
    }
</style>
@endsection
