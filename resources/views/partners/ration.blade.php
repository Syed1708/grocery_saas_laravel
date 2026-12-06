<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Ration {{ $ration->ration_no }} — {{ $partner->name }}</title>
    @include('partners.partials.doc-styles')
</head>
<body>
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
            <div class="doc-title">Home Grocery Invoice</div>
            <div class="doc-ref">{{ $ration->ration_no }}</div>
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
            <div class="doc-meta-label">Ration Date</div>
            <div class="doc-meta-value mono">{{ $ration->ration_date->format('d M, Y') }}</div>
        </div>
        <div>
            <div class="doc-meta-label">Branch</div>
            <div class="doc-meta-value">{{ $ration->branch?->name ?? '—' }}</div>
        </div>
        <div>
            <div class="doc-meta-label">Total Items</div>
            <div class="doc-meta-value">{{ $ration->items->count() }}</div>
        </div>
        <div>
            <div class="doc-meta-label">Valued At</div>
            <div class="doc-meta-value">Purchase Cost</div>
        </div>
    </div>

    <table class="doc-table">
        <thead>
            <tr>
                <th style="width: 42px;" class="center">#</th>
                <th>Product</th>
                <th class="num" style="width: 80px;">Qty</th>
                <th class="num" style="width: 60px;">Unit</th>
                <th class="num" style="width: 95px;">Unit Cost</th>
                <th class="num" style="width: 105px;">Line Total</th>
            </tr>
        </thead>
        <tbody>
            @foreach($ration->items as $i => $item)
                <tr>
                    <td class="center">{{ $i + 1 }}</td>
                    <td>{{ $item->product?->name ?? '—' }}</td>
                    <td class="num">{{ number_format($item->quantity, 2) }}</td>
                    <td class="num">{{ $item->unit?->short_code ?? $item->product?->unit?->short_code ?? 'pc' }}</td>
                    <td class="num">৳{{ number_format($item->unit_cost, 2) }}</td>
                    <td class="num">৳{{ number_format($item->line_total, 2) }}</td>
                </tr>
            @endforeach
        </tbody>
        <tfoot>
            <tr>
                <td colspan="5" class="num">Grand Total</td>
                <td class="num">৳{{ number_format($ration->total_cost, 2) }}</td>
            </tr>
        </tfoot>
    </table>

    <div class="doc-amount">
        <div class="doc-amount-label">Charged To Partner Equity (পার্টনার হিসাবে বরাদ্দ)</div>
        <div class="doc-amount-value doc-amount-out">৳{{ number_format($ration->total_cost, 2) }}</div>
    </div>

    <div class="doc-notes">
        These goods were taken from shop stock at <strong>purchase cost</strong>, not retail price,
        and are deducted from {{ $partner->name }}'s equity. They are not shop sales and do not
        appear in the profit &amp; loss statement.
    </div>

    @if($ration->notes)
        <div class="doc-notes"><strong>Notes:</strong> {{ $ration->notes }}</div>
    @endif

    <div class="doc-sign">
        <div>
            <div class="doc-sign-line"></div>
            <div class="doc-sign-label">Partner Signature (পার্টনার)</div>
        </div>
        <div>
            <div class="doc-sign-line"></div>
            <div class="doc-sign-label">Store Keeper (স্টোর কিপার)</div>
        </div>
        <div>
            <div class="doc-sign-line"></div>
            <div class="doc-sign-label">Authorized (অনুমোদনকারী)</div>
        </div>
    </div>

    <div class="doc-foot">
        Generated {{ $shop['print_time'] }} · {{ $shop['name_en'] }} · Ration {{ $ration->ration_no }}
    </div>
</div>
</body>
</html>
