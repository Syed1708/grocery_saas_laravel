@extends('tyro-dashboard::layouts.admin')

@section('title', 'New Purchase Order')

@section('breadcrumb')
<a href="{{ route($dashboardRoute::name('index')) }}">Dashboard</a>
<span class="breadcrumb-separator">/</span>
<a href="{{ route('purchases.orders.index') }}">Purchase Orders</a>
<span class="breadcrumb-separator">/</span>
<span>Create</span>
@endsection

@section('content')
<div class="page-header">
    <div class="page-header-row">
        <div>
            <h1 class="page-title">New Purchase Order (নতুন ক্রয় অর্ডার)</h1>
            <p class="page-description">No stock moves yet — this is a demand sheet for the supplier's SR.</p>
        </div>
        <a href="{{ route('purchases.orders.index') }}" class="btn btn-secondary">← Back</a>
    </div>
</div>

<div class="card" style="max-width: 980px; margin: 0 auto;">
    <div class="card-body">
        <form action="{{ route('purchases.orders.store') }}" method="POST">
            @csrf

            <div style="display: grid; grid-template-columns: 1fr 1fr 1fr 1fr; gap: 1rem; margin-bottom: 1rem;">
                <div class="form-group">
                    <label class="form-label">Order No <span style="color: var(--danger);">*</span></label>
                    <input type="text" name="order_no" class="form-input" value="{{ old('order_no', $autoNo) }}" required style="font-family: monospace;">
                </div>
                <div class="form-group">
                    <label class="form-label">Order Date <span style="color: var(--danger);">*</span></label>
                    <input type="date" name="order_date" class="form-input" value="{{ old('order_date', now()->toDateString()) }}" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Supplier <span style="color: var(--danger);">*</span></label>
                    <select name="supplier_id" class="form-select" required>
                        <option value="">Select supplier</option>
                        @foreach($suppliers as $s)
                            <option value="{{ $s->id }}" {{ old('supplier_id') == $s->id ? 'selected' : '' }}>{{ $s->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">Status <span style="color: var(--danger);">*</span></label>
                    <select name="status" class="form-select" required>
                        <option value="draft" {{ old('status') === 'draft' ? 'selected' : '' }}>Draft</option>
                        <option value="sent_to_sr" {{ old('status') === 'sent_to_sr' ? 'selected' : '' }}>Sent to SR</option>
                    </select>
                </div>
            </div>

            <div style="margin-bottom: 1rem;">
                <label class="form-label">Products <span style="color: var(--danger);">*</span></label>
                <div id="order-lines" style="display: flex; flex-direction: column; gap: 0.5rem;"></div>
                <button type="button" onclick="addOrderLine()" class="btn btn-secondary" style="margin-top: 0.5rem;">+ Add Product Line</button>
            </div>

            <div class="form-group" style="margin-bottom: 1rem;">
                <label class="form-label">Notes</label>
                <textarea name="notes" class="form-input" rows="2">{{ old('notes') }}</textarea>
            </div>

            <div style="display: flex; gap: 0.75rem; justify-content: flex-end;">
                <a href="{{ route('purchases.orders.index') }}" class="btn btn-secondary">Cancel</a>
                <button type="submit" class="btn btn-primary">Save Order</button>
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
    const ORDER_PRODUCTS = @json($productOptions);
    let orderLineIndex = 0;

    function orderOptionsHtml() {
        return '<option value="">Select product</option>' + ORDER_PRODUCTS.map(p =>
            `<option value="${p.id}" data-cost="${p.cost}">${p.label}</option>`
        ).join('');
    }

    function addOrderLine() {
        const container = document.getElementById('order-lines');
        const row = document.createElement('div');
        row.style.cssText = 'display: grid; grid-template-columns: 1fr 130px 130px auto; gap: 0.5rem; align-items: center;';
        row.innerHTML = `
            <select name="items[${orderLineIndex}][product_id]" class="form-select" required>${orderOptionsHtml()}</select>
            <input type="number" step="0.01" min="0.01" name="items[${orderLineIndex}][quantity]" class="form-input" placeholder="Qty" required>
            <input type="number" step="0.01" min="0" name="items[${orderLineIndex}][unit_cost]" class="form-input" placeholder="Unit cost" required>
            <button type="button" class="btn btn-danger" style="padding: 4px 10px;" onclick="this.parentElement.remove()">✕</button>
        `;

        const select = row.querySelector('select');
        select.addEventListener('change', () => {
            const cost = select.selectedOptions[0]?.dataset.cost ?? '';
            row.querySelector('input[name$="[unit_cost]"]').value = cost;
        });

        container.appendChild(row);
        orderLineIndex++;
    }

    addOrderLine();
</script>
@endsection
