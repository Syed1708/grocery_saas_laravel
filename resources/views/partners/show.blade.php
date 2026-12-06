@extends('tyro-dashboard::layouts.admin')

@section('title', 'Partner Ledger')

@section('breadcrumb')
<a href="{{ route($dashboardRoute::name('index')) }}">Dashboard</a>
<span class="breadcrumb-separator">/</span>
<a href="{{ route('partners.index') }}">Family Ledger</a>
<span class="breadcrumb-separator">/</span>
<span>{{ $partner->name }}</span>
@endsection

@section('content')
<div class="page-header">
    <div class="page-header-row">
        <div>
            <h1 class="page-title">{{ $partner->name }} — Ledger (খতিয়ান)</h1>
            <p class="page-description">{{ ucfirst($partner->relationship) }} · Equity {{ number_format($partner->equity_percent, 2) }}% · Monthly allowance ৳{{ number_format($partner->monthly_allowance, 2) }}</p>
        </div>
        <div style="display: flex; gap: 0.5rem; flex-wrap: wrap;">
            <a href="{{ route('partners.statement', $partner) }}" target="_blank" class="btn btn-primary">🖨️ Statement PDF</a>
            <a href="{{ route('partners.edit', $partner) }}" class="btn btn-secondary">Edit</a>
            <a href="{{ route('partners.index') }}" class="btn btn-secondary">← Back</a>
        </div>
    </div>
</div>

<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 1rem; margin-bottom: 1rem;">
    <div class="card">
        <div class="card-body" style="padding: 1rem 1.25rem;">
            <div style="font-size: 0.75rem; text-transform: uppercase; color: var(--muted-foreground); font-weight: 600;">Opening Capital</div>
            <div style="font-size: 1.4rem; font-weight: 700; margin-top: 0.25rem;">৳{{ number_format($partner->opening_capital, 2) }}</div>
        </div>
    </div>
    <div class="card">
        <div class="card-body" style="padding: 1rem 1.25rem;">
            <div style="font-size: 0.75rem; text-transform: uppercase; color: var(--muted-foreground); font-weight: 600;">Current Balance</div>
            <div style="font-size: 1.4rem; font-weight: 700; margin-top: 0.25rem; color: {{ $partner->current_balance < 0 ? 'var(--danger, #ef4444)' : 'var(--success, #10b981)' }};">৳{{ number_format($partner->current_balance, 2) }}</div>
        </div>
    </div>
</div>

{{-- Record a movement --}}
<div class="card" style="margin-bottom: 1rem;">
    <div class="card-body">
        <h3 style="font-size: 0.95rem; font-weight: 700; margin-bottom: 0.75rem;">Record Movement (লেনদেন এন্ট্রি)</h3>
        <form action="{{ route('partners.transactions.store', $partner) }}" method="POST">
            @csrf
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 0.75rem; align-items: flex-end;">
                <div class="form-group" style="margin: 0;">
                    <label class="form-label" style="font-size: 11px;">Type</label>
                    <select name="type" class="form-select" required>
                        <option value="cash_drawing">Cash Drawing (নগদ উত্তোলন)</option>
                        <option value="bank_drawing">Bank Drawing (ব্যাংক উত্তোলন)</option>
                        <option value="capital_injection">Capital Injection (মূলধন জমা)</option>
                        <option value="household_expense">Household Expense (পারিবারিক খরচ)</option>
                        <option value="profit_distribution">Profit Distribution (লাভ বণ্টন)</option>
                    </select>
                </div>
                <div class="form-group" style="margin: 0;">
                    <label class="form-label" style="font-size: 11px;">Amount (৳)</label>
                    <input type="number" step="0.01" min="0.01" name="amount" class="form-input" required>
                </div>
                <div class="form-group" style="margin: 0;">
                    <label class="form-label" style="font-size: 11px;">Date</label>
                    <input type="date" name="transaction_date" class="form-input" value="{{ now()->toDateString() }}" required>
                </div>
                <div class="form-group" style="margin: 0;">
                    <label class="form-label" style="font-size: 11px;">Payment Method</label>
                    <select name="payment_method" class="form-select" required>
                        @foreach(\App\Helpers\PaymentMethods::options() as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-group" style="margin: 0;">
                    <label class="form-label" style="font-size: 11px;">Voucher No</label>
                    <input type="text" name="voucher_no" class="form-input" value="{{ $nextVoucher }}" required style="font-family: monospace;">
                </div>
                <div class="form-group" style="margin: 0;">
                    <label class="form-label" style="font-size: 11px;">Purpose</label>
                    <input type="text" name="purpose" class="form-input" placeholder="e.g. পারিবারিক চিকিৎসা">
                </div>
                <button type="submit" class="btn btn-primary" style="height: 38px;">Add</button>
            </div>
        </form>
    </div>
</div>

{{-- Home groceries --}}
<div class="card" style="margin-bottom: 1rem;">
    <div class="card-body">
        <h3 style="font-size: 0.95rem; font-weight: 700; margin-bottom: 0.75rem;">Home Groceries (পারিবারিক বাজার — ক্রয়মূল্যে)</h3>
        <form action="{{ route('partners.rations.store', $partner) }}" method="POST">
            @csrf
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 0.75rem; align-items: flex-end;">
                <div class="form-group" style="margin: 0;">
                    <label class="form-label" style="font-size: 11px;">Product</label>
                    <select name="items[0][product_id]" class="form-select" required>
                        <option value="">Select product</option>
                        @foreach($products as $product)
                            <option value="{{ $product->id }}">{{ $product->name }} ({{ $product->unit?->short_code ?? 'pc' }})</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-group" style="margin: 0;">
                    <label class="form-label" style="font-size: 11px;">Quantity</label>
                    <input type="number" step="0.01" min="0.01" name="items[0][quantity]" class="form-input" required>
                </div>
                <div class="form-group" style="margin: 0;">
                    <label class="form-label" style="font-size: 11px;">Date</label>
                    <input type="date" name="ration_date" class="form-input" value="{{ now()->toDateString() }}" required>
                </div>
                <div class="form-group" style="margin: 0;">
                    <label class="form-label" style="font-size: 11px;">Ration No</label>
                    <input type="text" name="ration_no" class="form-input" value="{{ $nextRation }}" required style="font-family: monospace;">
                </div>
                <button type="submit" class="btn btn-primary" style="height: 38px;">Take Groceries</button>
            </div>
        </form>
    </div>
</div>

{{-- Movement history --}}
<div class="card" style="margin-bottom: 1rem;">
    <div class="table-container">
        <table class="table">
            <thead>
                <tr>
                    <th>Voucher</th>
                    <th>Date</th>
                    <th>Type</th>
                    <th>Purpose</th>
                    <th>Method</th>
                    <th style="text-align: right;">Amount</th>
                    <th style="text-align: right;"></th>
                </tr>
            </thead>
            <tbody>
                @forelse($transactions as $t)
                <tr>
                    <td style="font-family: monospace; font-size: 12px;">{{ $t->voucher_no }}</td>
                    <td>{{ $t->transaction_date->format('d M, Y') }}</td>
                    <td>
                        <span class="badge {{ $t->isInflow() ? 'badge-success' : 'badge-danger' }}">
                            {{ str_replace('_', ' ', ucfirst($t->type)) }}
                        </span>
                    </td>
                    <td>{{ $t->purpose ?? '—' }}</td>
                    <td>{{ \App\Helpers\PaymentMethods::label($t->payment_method) }}</td>
                    <td style="text-align: right; font-weight: 700; color: {{ $t->isInflow() ? 'var(--success, #10b981)' : 'var(--danger, #ef4444)' }};">
                        {{ $t->isInflow() ? '+' : '−' }}৳{{ number_format($t->amount, 2) }}
                    </td>
                    <td style="text-align: right;">
                        <div style="display: inline-flex; gap: 4px; justify-content: flex-end;">
                            <a href="{{ route('partners.transactions.voucher', $t) }}" target="_blank"
                               class="btn btn-secondary" style="padding: 2px 8px; font-size: 11px;"
                               title="Print voucher PDF">🖨️ PDF</a>
                            <form action="{{ route('partners.transactions.destroy', $t) }}" method="POST" onsubmit="return confirm('লেনদেন মুছে ফেলবেন? অ্যাকাউন্ট ব্যালেন্সও ফিরিয়ে নেওয়া হবে।');" style="margin: 0;">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-danger" style="padding: 2px 8px; font-size: 11px;">Delete</button>
                            </form>
                        </div>
                    </td>
                </tr>
                @empty
                <tr><td colspan="7" style="text-align: center; color: var(--muted-foreground); padding: 1.5rem;">No movements recorded yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($transactions->hasPages()) <div class="pagination">{{ $transactions->links() }}</div> @endif
</div>

{{-- Ration history --}}
<div class="card">
    <div class="table-container">
        <table class="table">
            <thead>
                <tr>
                    <th>Ration No</th>
                    <th>Date</th>
                    <th>Items</th>
                    <th style="text-align: right;">Total Cost</th>
                    <th style="text-align: right;"></th>
                </tr>
            </thead>
            <tbody>
                @forelse($rations as $r)
                <tr>
                    <td style="font-family: monospace; font-size: 12px;">{{ $r->ration_no }}</td>
                    <td>{{ $r->ration_date->format('d M, Y') }}</td>
                    <td style="font-size: 12px;">
                        @foreach($r->items as $item)
                            <div>{{ $item->product?->name }} — {{ number_format($item->quantity, 2) }} × ৳{{ number_format($item->unit_cost, 2) }}</div>
                        @endforeach
                    </td>
                    <td style="text-align: right; font-weight: 700;">৳{{ number_format($r->total_cost, 2) }}</td>
                    <td style="text-align: right;">
                        <div style="display: inline-flex; gap: 4px; justify-content: flex-end;">
                            <a href="{{ route('partners.rations.invoice', $r) }}" target="_blank"
                               class="btn btn-secondary" style="padding: 2px 8px; font-size: 11px;"
                               title="Print ration invoice PDF">🖨️ PDF</a>
                            <form action="{{ route('partners.rations.destroy', $r) }}" method="POST" onsubmit="return confirm('রেশন মুছে স্টক ফেরত দেবেন?');" style="margin: 0;">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-danger" style="padding: 2px 8px; font-size: 11px;">Delete</button>
                            </form>
                        </div>
                    </td>
                </tr>
                @empty
                <tr><td colspan="5" style="text-align: center; color: var(--muted-foreground); padding: 1.5rem;">No home groceries taken yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($rations->hasPages()) <div class="pagination">{{ $rations->links() }}</div> @endif
</div>
@endsection
