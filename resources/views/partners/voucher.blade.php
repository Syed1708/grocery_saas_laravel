<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Voucher {{ $transaction->voucher_no }} — {{ $partner->name }}</title>
    @include('partners.partials.doc-styles')
</head>
<body>
@php
    $labels = [
        'cash_drawing' => 'Cash Drawing (নগদ উত্তোলন)',
        'bank_drawing' => 'Bank Drawing (ব্যাংক উত্তোলন)',
        'capital_injection' => 'Capital Injection (মূলধন জমা)',
        'household_expense' => 'Household Expense (পারিবারিক খরচ)',
        'profit_distribution' => 'Profit Distribution (লাভ বণ্টন)',
    ];
    $inflow = $transaction->isInflow();
@endphp

<div class="doc">
    <div class="doc-toolbar">
        <a href="{{ route('partners.show', $partner) }}" class="doc-btn">← Back to Ledger</a>
        <button type="button" onclick="window.print()" class="doc-btn doc-btn-primary">🖨️ Print / Save as PDF</button>
    </div>

    <div class="doc-masthead">
        <div>
            <h1 class="doc-shop-name">{{ $shop['name'] }}</h1>
            <div class="doc-shop-meta">{{ $shop['name_en'] }}</div>
            <div class="doc-shop-meta">{{ $shop['address'] }}</div>
            <div class="doc-shop-meta">Phone: {{ $shop['phone'] }}</div>
        </div>
        <div class="doc-title-box">
            <div class="doc-title">Partner Voucher</div>
            <div class="doc-ref">{{ $transaction->voucher_no }}</div>
        </div>
    </div>

    <div class="doc-meta">
        <div>
            <div class="doc-meta-label">Partner</div>
            <div class="doc-meta-value">{{ $partner->name }}</div>
        </div>
        <div>
            <div class="doc-meta-label">Relationship</div>
            <div class="doc-meta-value">{{ ucfirst($partner->relationship) }}</div>
        </div>
        <div>
            <div class="doc-meta-label">Date</div>
            <div class="doc-meta-value mono">{{ $transaction->transaction_date->format('d M, Y') }}</div>
        </div>
        <div>
            <div class="doc-meta-label">Movement Type</div>
            <div class="doc-meta-value">{{ $labels[$transaction->type] ?? ucfirst($transaction->type) }}</div>
        </div>
        <div>
            <div class="doc-meta-label">Payment Method</div>
            <div class="doc-meta-value">{{ \App\Helpers\PaymentMethods::label($transaction->payment_method) }}</div>
        </div>
        <div>
            <div class="doc-meta-label">Account</div>
            <div class="doc-meta-value">{{ $transaction->account?->name ?? '—' }}</div>
        </div>
        <div>
            <div class="doc-meta-label">Branch</div>
            <div class="doc-meta-value">{{ $transaction->branch?->name ?? '—' }}</div>
        </div>
        <div>
            <div class="doc-meta-label">Direction</div>
            <div class="doc-meta-value">
                <span class="doc-badge {{ $inflow ? 'doc-badge-in' : 'doc-badge-out' }}">
                    {{ $inflow ? 'Money In' : 'Money Out' }}
                </span>
            </div>
        </div>
    </div>

    <div class="doc-amount">
        <div class="doc-amount-label">{{ $inflow ? 'Amount Received (জমা)' : 'Amount Paid Out (প্রদান)' }}</div>
        <div class="doc-amount-value {{ $inflow ? 'doc-amount-in' : 'doc-amount-out' }}">
            {{ $inflow ? '+' : '−' }}৳{{ number_format($transaction->amount, 2) }}
        </div>
    </div>

    <table class="doc-table">
        <thead>
            <tr>
                <th style="width: 32%;">Description</th>
                <th>Details</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td><strong>Purpose</strong></td>
                <td>{{ $transaction->purpose ?: '—' }}</td>
            </tr>
            <tr>
                <td><strong>Partner Equity After</strong></td>
                <td class="num">৳{{ number_format($partner->current_balance, 2) }}</td>
            </tr>
            <tr>
                <td><strong>Recorded At</strong></td>
                <td class="mono">{{ $transaction->created_at?->format('d M, Y h:i A') }}</td>
            </tr>
        </tbody>
        <tfoot>
            <tr>
                <td class="num">Total</td>
                <td class="num">৳{{ number_format($transaction->amount, 2) }}</td>
            </tr>
        </tfoot>
    </table>

    @if($transaction->notes)
        <div class="doc-notes"><strong>Notes:</strong> {{ $transaction->notes }}</div>
    @endif

    <div class="doc-sign">
        <div>
            <div class="doc-sign-line"></div>
            <div class="doc-sign-label">Partner Signature (পার্টনার)</div>
        </div>
        <div>
            <div class="doc-sign-line"></div>
            <div class="doc-sign-label">Prepared By (প্রস্তুতকারক)</div>
        </div>
        <div>
            <div class="doc-sign-line"></div>
            <div class="doc-sign-label">Authorized (অনুমোদনকারী)</div>
        </div>
    </div>

    <div class="doc-foot">
        Generated {{ $shop['print_time'] }} · {{ $shop['name_en'] }} · Voucher {{ $transaction->voucher_no }}
    </div>
</div>
</body>
</html>
