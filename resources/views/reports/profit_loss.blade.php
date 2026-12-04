@extends('tyro-dashboard::layouts.admin')

@section('title', 'Profit & Loss')

@section('breadcrumb')
<a href="{{ route($dashboardRoute::name('index')) }}">Dashboard</a>
<span class="breadcrumb-separator">/</span>
<span>Reports</span>
<span class="breadcrumb-separator">/</span>
<span>Profit & Loss</span>
@endsection

@section('content')
@include('reports.partials.print-styles')

<div class="page-header no-print">
    <div class="page-header-row">
        <div>
            <h1 class="page-title">Profit &amp; Loss Statement (লাভ-ক্ষতি হিসাব)</h1>
            <p class="page-description">Revenue, cost of goods sold, operating expenses and net profit for the selected period.</p>
        </div>
        <div style="display: flex; gap: 0.5rem;">
            <a href="{{ request()->fullUrlWithQuery(['export' => 'csv']) }}" class="btn btn-secondary">⬇ CSV</a>
            <button onclick="window.print()" class="btn btn-primary">🖨️ Print / PDF</button>
        </div>
    </div>
</div>

<div class="card filter-card no-print" style="margin-bottom: 1.5rem;">
    <div class="card-body" style="padding: 1rem;">
        <form method="GET" action="{{ route('reports.profit-loss') }}" style="display: flex; gap: 1rem; align-items: flex-end; flex-wrap: wrap;">
            <div class="form-group" style="margin: 0;">
                <label class="form-label" style="font-size: 0.75rem;">From Date</label>
                <input type="date" name="from_date" value="{{ $fromDate }}" class="form-input" style="height: 38px;">
            </div>
            <div class="form-group" style="margin: 0;">
                <label class="form-label" style="font-size: 0.75rem;">To Date</label>
                <input type="date" name="to_date" value="{{ $toDate }}" class="form-input" style="height: 38px;">
            </div>
            <button type="submit" class="btn btn-primary" style="height: 38px;">Show P&amp;L</button>
            <a href="{{ route('reports.profit-loss') }}" class="btn btn-secondary" style="height: 38px; display: flex; align-items: center;">Reset</a>
        </form>
    </div>
</div>

<div class="card" id="printable-report" style="padding: 1.5rem;">
    @include('reports.partials.header', ['reportTitle' => 'Profit & Loss Statement (লাভ-ক্ষতি বিবরণী)'])

    <table class="table" style="width: 100%;">
        <tbody>
            <tr style="background: var(--muted, rgba(148,163,184,0.08)); font-weight: 800;">
                <td colspan="2">REVENUE (আয়)</td>
            </tr>
            <tr>
                <td>Sales Subtotal (মোট বিক্রয়)</td>
                <td style="text-align: right; font-family: monospace;">৳{{ number_format($salesSubtotal, 2) }}</td>
            </tr>
            <tr>
                <td>Less: Discount (বাট্টা)</td>
                <td style="text-align: right; font-family: monospace; color: var(--danger, #ef4444);">−৳{{ number_format($salesDiscount, 2) }}</td>
            </tr>
            <tr style="font-weight: 700;">
                <td>Net Revenue</td>
                <td style="text-align: right; font-family: monospace;">৳{{ number_format($salesSubtotal - $salesDiscount, 2) }}</td>
            </tr>
            <tr>
                <td></td>
                <td style="text-align: right; font-family: monospace; color: var(--muted-foreground); font-size: 11px;">Gross margin {{ number_format($grossMarginPercent, 1) }}% · Net margin {{ number_format($netMarginPercent, 1) }}%</td>
            </tr>

            <tr style="background: var(--muted, rgba(148,163,184,0.08)); font-weight: 800;">
                <td colspan="2">COST OF GOODS SOLD (বিক্রীত পণ্যের ক্রয়মূল্য)</td>
            </tr>
            <tr>
                <td>Gross COGS</td>
                <td style="text-align: right; font-family: monospace;">৳{{ number_format($cogs, 2) }}</td>
            </tr>
            <tr>
                <td>Less: Restocked Returns</td>
                <td style="text-align: right; font-family: monospace; color: var(--success, #10b981);">−৳{{ number_format($restockValue, 2) }}</td>
            </tr>
            <tr style="font-weight: 700;">
                <td>Net COGS</td>
                <td style="text-align: right; font-family: monospace;">৳{{ number_format($netCogs, 2) }}</td>
            </tr>

            <tr style="background: var(--success, #10b981); color: #fff; font-weight: 800;">
                <td>GROSS PROFIT (মোট লাভ)</td>
                <td style="text-align: right; font-family: monospace;">৳{{ number_format($grossProfit, 2) }}</td>
            </tr>

            <tr style="background: var(--muted, rgba(148,163,184,0.08)); font-weight: 800;">
                <td colspan="2">OPERATING EXPENSES (পরিচালন ব্যয়)</td>
            </tr>
            <tr>
                <td>Shop Expenses</td>
                <td style="text-align: right; font-family: monospace;">৳{{ number_format($operatingExpenses, 2) }}</td>
            </tr>
            <tr>
                <td>Payroll (বেতন)</td>
                <td style="text-align: right; font-family: monospace;">৳{{ number_format($payroll, 2) }}</td>
            </tr>
            <tr style="font-weight: 700;">
                <td>Damaged Returns Loss (ফেরত নষ্ট পণ্য)</td>
                <td style="text-align: right; font-family: monospace;">৳{{ number_format($damagedValue, 2) }}</td>
            </tr>
            <tr>
                <td>Stock Wastage Loss (স্টক ক্ষতি)</td>
                <td style="text-align: right; font-family: monospace;">৳{{ number_format($stockWastageLoss, 2) }}</td>
            </tr>
            <tr>
                <td>Total Damaged Goods Loss</td>
                <td style="text-align: right; font-family: monospace; color: var(--danger, #ef4444);">৳{{ number_format($damagedGoodsLoss, 2) }}</td>
            </tr>
            <tr style="font-weight: 700;">
                <td>Total Operating Expenses</td>
                <td style="text-align: right; font-family: monospace; color: var(--danger, #ef4444);">৳{{ number_format($totalOpex, 2) }}</td>
            </tr>

            <tr style="background: var(--muted, rgba(148,163,184,0.08)); font-weight: 800;">
                <td colspan="2">OTHER INCOME (অন্যান্য আয়)</td>
            </tr>
            <tr>
                <td>Other Income</td>
                <td style="text-align: right; font-family: monospace; color: var(--success, #10b981);">৳{{ number_format($otherIncome, 2) }}</td>
            </tr>

            <tr style="background: {{ $netProfit >= 0 ? 'var(--success, #10b981)' : 'var(--danger, #ef4444)' }}; color: #fff; font-weight: 800; font-size: 1.05rem;">
                <td>{{ $netProfit >= 0 ? 'NET PROFIT (নিট লাভ)' : 'NET LOSS (নিট ক্ষতি)' }}</td>
                <td style="text-align: right; font-family: monospace;">৳{{ number_format($netProfit, 2) }}</td>
            </tr>
        </tbody>
    </table>

    <p style="font-size: 11px; color: var(--muted-foreground); margin-top: 12px;">
        Family drawings, household bills and home groceries are equity movements and are intentionally excluded from this statement.
    </p>
</div>
@endsection
