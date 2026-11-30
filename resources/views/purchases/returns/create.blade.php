@extends('tyro-dashboard::layouts.admin')

@section('title', 'New Purchase Return')

@section('breadcrumb')
<a href="{{ route($dashboardRoute::name('index')) }}">Dashboard</a>
<span class="breadcrumb-separator">/</span>
<a href="{{ route('purchases.returns.index') }}">Purchase Returns</a>
<span class="breadcrumb-separator">/</span>
<span>Create</span>
@endsection

@section('content')
<div class="page-header">
    <div class="page-header-row">
        <div>
            <h1 class="page-title">Return Stock to Supplier (মহাজনকে ফেরত)</h1>
            <p class="page-description">Stock is removed from the active branch. Settle by due deduction, cash refund, or both.</p>
        </div>
        <a href="{{ route('purchases.returns.index') }}" class="btn btn-secondary">← Back</a>
    </div>
</div>

<div class="card" style="max-width: 980px; margin: 0 auto;">
    <div class="card-body">
        <form action="{{ route('purchases.returns.store') }}" method="POST">
            @csrf

            <div style="display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 1rem; margin-bottom: 1rem;">
                <div class="form-group">
                    <label class="form-label">Return No <span style="color: var(--danger);">*</span></label>
                    <input type="text" name="return_no" class="form-input" value="{{ old('return_no', $autoNo) }}" required style="font-family: monospace;">
                </div>
                <div class="form-group">
                    <label class="form-label">Return Date <span style="color: var(--danger);">*</span></label>
                    <input type="date" name="return_date" class="form-input" value="{{ old('return_date', now()->toDateString()) }}" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Supplier <span style="color: var(--danger);">*</span></label>
                    <select name="supplier_id" class="form-select" required>
                        <option value="">Select supplier</option>
                        @foreach($suppliers as $s)
                            <option value="{{ $s->id }}" {{ old('supplier_id', $purchase?->supplier_id) == $s->id ? 'selected' : '' }}>{{ $s->name }} (বাকি: ৳{{ number_format($s->current_due, 2) }})</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div style="display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 1rem; margin-bottom: 1rem;">
                <div class="form-group">
                    <label class="form-label">Settlement Type <span style="color: var(--danger);">*</span></label>
                    <select name="settlement_type" class="form-select" required>
                        <option value="due_deduction">Due Deduction (বাকি থেকে কাটা)</option>
                        <option value="cash_refund">Cash Refund (নগদ ফেরত)</option>
                        <option value="partial">Partial (আংশিক)</option>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">Refund Method</label>
                    <select name="payment_method" class="form-select">
                        @foreach(\App\Helpers\PaymentMethods::options() as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">Cash Refund Amount (৳)</label>
                    <input type="number" step="0.01" min="0" name="refund_amount" class="form-input" value="{{ old('refund_amount', 0) }}">
                </div>
            </div>

            @if($purchase)
                <input type="hidden" name="purchase_id" value="{{ $purchase->id }}">
                <div class="card" style="margin-bottom: 1rem; background: var(--muted, rgba(148,163,184,0.06));">
                    <div class="card-body" style="padding: 0.75rem 1rem; font-size: 12px;">
                        Linked purchase: <strong>{{ $purchase->chalan_no }}</strong> — {{ $purchase->supplier?->name }}
                    </div>
                </div>
            @endif

            <div style="margin-bottom: 1rem;">
                <label class="form-label">Returned Products <span style="color: var(--danger);">*</span></label>
                <div id="return-lines" style="display: flex; flex-direction: column; gap: 0.5rem;"></div>
                <button type="button" onclick="addReturnLine()" class="btn btn-secondary" style="margin-top: 0.5rem;">+ Add Product Line</button>
            </div>

            <div class="form-group" style="margin-bottom: 1rem;">
                <label class="form-label">Notes</label>
                <textarea name="notes" class="form-input" rows="2">{{ old('notes') }}</textarea>
            </div>

            <div style="display: flex; gap: 0.75rem; justify-content: flex-end;">
                <a href="{{ route('purchases.returns.index') }}" class="btn btn-secondary">Cancel</a>
                <button type="submit" class="btn btn-primary">Save Return</button>
            </div>
        </form>
    </div>
</div>

@php
    $productOptions = $products->map(fn ($p) => [
        'id' => $p->id,
        'label' => $p->name . ' (' . ($p->unit?->short_code ?? 'pc') . ')',
        'cost' => (float) $p->purchase_price,
    ])->values();
@endphp

<script>
    const RETURN_PRODUCTS = @json($productOptions);
    let returnLineIndex = 0;

    function returnOptionsHtml() {
        return '<option value="">Select product</option>' + RETURN_PRODUCTS.map(p =>
            `<option value="${p.id}" data-cost="${p.cost}">${p.label}</option>`
        ).join('');
    }

    function addReturnLine() {
        const container = document.getElementById('return-lines');
        const row = document.createElement('div');
        row.style.cssText = 'display: grid; grid-template-columns: 1fr 130px 130px 1fr auto; gap: 0.5rem; align-items: center;';
        row.innerHTML = `
            <select name="items[${returnLineIndex}][product_id]" class="form-select" required>${returnOptionsHtml()}</select>
            <input type="number" step="0.01" min="0.01" name="items[${returnLineIndex}][quantity]" class="form-input" placeholder="Qty" required>
            <input type="number" step="0.01" min="0" name="items[${returnLineIndex}][unit_cost]" class="form-input" placeholder="Unit cost" required>
            <input type="text" name="items[${returnLineIndex}][reason]" class="form-input" placeholder="Reason (expired, damaged…)">
            <button type="button" class="btn btn-danger" style="padding: 4px 10px;" onclick="this.parentElement.remove()">✕</button>
        `;

        const select = row.querySelector('select');
        select.addEventListener('change', () => {
            const cost = select.selectedOptions[0]?.dataset.cost ?? '';
            row.querySelector('input[name$="[unit_cost]"]').value = cost;
        });

        container.appendChild(row);
        returnLineIndex++;
    }

    addReturnLine();
</script>
@endsection
