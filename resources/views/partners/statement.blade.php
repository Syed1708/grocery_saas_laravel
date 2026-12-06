<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Statement — {{ $partner->name }}</title>
    @include('partners.partials.doc-styles')
</head>
<body>
@php
    $labels = [
        'cash_drawing' => 'Cash Drawing',
        'bank_drawing' => 'Bank Drawing',
        'capital_injection' => 'Capital Injection',
        'household_expense' => 'Household Expense',
        'profit_distribution' => 'Profit Distribution',
    ];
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
            <div class="doc-title">Partner Statement</div>
            <div class="doc-ref">{{ $partner->name }}</div>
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
            <div class="doc-meta-label">Equity Share</div>
            <div class="doc-meta-value mono">{{ number_format($partner->equity_percent, 2) }}%</div>
        </div>
        <div>
            <div class="doc-meta-label">Opening Capital</div>
            <div class="doc-meta-value mono">৳{{ number_format($partner->opening_capital, 2) }}</div>
        </div>
        <div>
            <div class="doc-meta-label">Current Balance</div>
            <div class="doc-meta-value mono" style="color: {{ $partner->current_balance < 0 ? '#b91c1c' : '#047857' }}">
                ৳{{ number_format($partner->current_balance, 2) }}
            </div>
        </div>
        <div>
            <div class="doc-meta-label">Period</div>
            <div class="doc-meta-value mono">All records</div>
        </div>
    </div>

    <div class="doc-amount">
        <div>
            <div class="doc-amount-label">Net Partner Equity</div>
            <div style="font-size: 9.5px; color: #64748b; margin-top: 2px;">
                opening + injections − drawings − groceries
            </div>
        </div>
        <div class="doc-amount-value {{ $partner->current_balance < 0 ? 'doc-amount-out' : 'doc-amount-in' }}">
            ৳{{ number_format($partner->current_balance, 2) }}
        </div>
    </div>

    <div class="doc-section">1. Movements (লেনদেন)</div>
    {{-- A4 with 14mm side margins gives 182mm (688px) of content. Fixed layout
         keeps the amount columns from being squeezed; the widths below are
         measured so no cell wraps at 10.5px. --}}
    <table class="doc-table doc-table-dense" style="table-layout: fixed;">
        <colgroup>
            <col style="width: 24px;">
            <col style="width: 62px;">
            <col style="width: 74px;">
            <col style="width: 104px;">
            <col>
            <col style="width: 44px;">
            <col style="width: 70px;">
            <col style="width: 70px;">
        </colgroup>
        <thead>
            <tr>
                <th class="center">#</th>
                <th>Date</th>
                <th>Voucher</th>
                <th>Type</th>
                <th>Purpose</th>
                <th class="center">Method</th>
                <th class="num">In</th>
                <th class="num">Out</th>
            </tr>
        </thead>
        <tbody>
            @forelse($transactions as $i => $t)
                <tr>
                    <td class="center">{{ $i + 1 }}</td>
                    <td class="mono">{{ $t->transaction_date->format('d/m/Y') }}</td>
                    <td class="mono">{{ $t->voucher_no }}</td>
                    <td>{{ $labels[$t->type] ?? ucfirst($t->type) }}</td>
                    <td>{{ $t->purpose ?: '—' }}</td>
                    <td class="center">{{ strtoupper($t->payment_method) }}</td>
                    <td class="num" style="color: #047857;">{{ $t->isInflow() ? number_format($t->amount, 2) : '—' }}</td>
                    <td class="num" style="color: #b91c1c;">{{ $t->isInflow() ? '—' : number_format($t->amount, 2) }}</td>
                </tr>
            @empty
                <tr><td colspan="8" class="center">No movements recorded.</td></tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr>
                <td colspan="6" class="num">Totals</td>
                <td class="num">{{ number_format($totalInjected, 2) }}</td>
                <td class="num">{{ number_format($totalDrawn, 2) }}</td>
            </tr>
        </tfoot>
    </table>

    <div class="doc-section">2. Home Groceries (পারিবারিক বাজার)</div>
    <table class="doc-table doc-table-dense">
        <thead>
            <tr>
                <th style="width: 34px;" class="center">#</th>
                <th style="width: 76px;">Date</th>
                <th style="width: 96px;">Ration No</th>
                <th>Items</th>
                <th class="num" style="width: 92px;">Total Cost</th>
            </tr>
        </thead>
        <tbody>
            @forelse($rations as $i => $r)
                <tr>
                    <td class="center">{{ $i + 1 }}</td>
                    <td class="mono">{{ $r->ration_date->format('d/m/Y') }}</td>
                    <td class="mono">{{ $r->ration_no }}</td>
                    <td style="font-size: 10px;">
                        @foreach($r->items as $item)
                            {{ $item->product?->name }} ({{ number_format($item->quantity, 2) }}){{ !$loop->last ? ', ' : '' }}
                        @endforeach
                    </td>
                    <td class="num">৳{{ number_format($r->total_cost, 2) }}</td>
                </tr>
            @empty
                <tr><td colspan="5" class="center">No home groceries taken.</td></tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr>
                <td colspan="4" class="num">Total Home Groceries</td>
                <td class="num">{{ number_format($totalRations, 2) }}</td>
            </tr>
        </tfoot>
    </table>

    <div class="doc-section">3. Summary (সারসংক্ষেপ)</div>
    <table class="doc-table">
        <tbody>
            <tr>
                <td>Opening Capital</td>
                <td class="num">৳{{ number_format($partner->opening_capital, 2) }}</td>
            </tr>
            <tr>
                <td>+ Capital Injected</td>
                <td class="num" style="color: #047857;">৳{{ number_format($totalInjected, 2) }}</td>
            </tr>
            <tr>
                <td>− Drawings &amp; Household Bills</td>
                <td class="num" style="color: #b91c1c;">৳{{ number_format($totalDrawn, 2) }}</td>
            </tr>
            <tr>
                <td>− Home Groceries (at cost)</td>
                <td class="num" style="color: #b91c1c;">৳{{ number_format($totalRations, 2) }}</td>
            </tr>
        </tbody>
        <tfoot>
            <tr>
                <td class="num">Net Partner Equity</td>
                <td class="num">৳{{ number_format($partner->current_balance, 2) }}</td>
            </tr>
        </tfoot>
    </table>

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
        Generated {{ $shop['print_time'] }} · {{ $shop['name_en'] }} · Statement for {{ $partner->name }}
    </div>
</div>
</body>
</html>
