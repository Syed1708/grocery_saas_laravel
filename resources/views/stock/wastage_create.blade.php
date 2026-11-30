@extends('tyro-dashboard::layouts.admin')

@section('title', 'Record Wastage')

@section('breadcrumb')
<a href="{{ route($dashboardRoute::name('index')) }}">Dashboard</a>
<span class="breadcrumb-separator">/</span>
<a href="{{ route('wastages.index') }}">Stock Wastage</a>
<span class="breadcrumb-separator">/</span>
<span>Create</span>
@endsection

@section('content')
<div class="page-header">
    <div class="page-header-row">
        <div>
            <h1 class="page-title">Record Stock Wastage (নষ্ট পণ্য এন্ট্রি)</h1>
            <p class="page-description">Loss is valued at the product purchase cost and deducted from branch stock.</p>
        </div>
        <a href="{{ route('wastages.index') }}" class="btn btn-secondary">← Back</a>
    </div>
</div>

<div class="card" style="max-width: 900px; margin: 0 auto;">
    <div class="card-body">
        <form action="{{ route('wastages.store') }}" method="POST">
            @csrf

            <div style="display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 1rem; margin-bottom: 1rem;">
                <div class="form-group">
                    <label class="form-label">Wastage No <span style="color: var(--danger);">*</span></label>
                    <input type="text" name="wastage_no" class="form-input" value="{{ old('wastage_no', $autoNo) }}" required style="font-family: monospace;">
                </div>
                <div class="form-group">
                    <label class="form-label">Date <span style="color: var(--danger);">*</span></label>
                    <input type="date" name="date" class="form-input" value="{{ old('date', now()->toDateString()) }}" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Reason <span style="color: var(--danger);">*</span></label>
                    <select name="reason" class="form-select" required>
                        @foreach(\App\Models\StockWastage::reasonOptions() as $value => $label)
                            <option value="{{ $value }}" {{ old('reason') === $value ? 'selected' : '' }}>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div style="margin-bottom: 1rem;">
                <label class="form-label">Wasted Products <span style="color: var(--danger);">*</span></label>
                <div id="wastage-lines" style="display: flex; flex-direction: column; gap: 0.5rem;"></div>
                <button type="button" onclick="addWastageLine()" class="btn btn-secondary" style="margin-top: 0.5rem;">+ Add Product Line</button>
            </div>

            <div class="form-group" style="margin-bottom: 1rem;">
                <label class="form-label">Notes</label>
                <textarea name="notes" class="form-input" rows="2">{{ old('notes') }}</textarea>
            </div>

            <div style="display: flex; gap: 0.75rem; justify-content: flex-end;">
                <a href="{{ route('wastages.index') }}" class="btn btn-secondary">Cancel</a>
                <button type="submit" class="btn btn-primary">Save Wastage</button>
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
    const PRODUCTS = @json($productOptions);
    let wastageLineIndex = 0;

    function productOptionsHtml() {
        return '<option value="">Select product</option>' + PRODUCTS.map(p =>
            `<option value="${p.id}">${p.label}</option>`
        ).join('');
    }

    function addWastageLine() {
        const container = document.getElementById('wastage-lines');
        const row = document.createElement('div');
        row.style.cssText = 'display: grid; grid-template-columns: 1fr 140px auto; gap: 0.5rem; align-items: center;';
        row.innerHTML = `
            <select name="items[${wastageLineIndex}][product_id]" class="form-select" required>${productOptionsHtml()}</select>
            <input type="number" step="0.01" min="0.01" name="items[${wastageLineIndex}][quantity]" class="form-input" placeholder="Qty" required>
            <button type="button" class="btn btn-danger" style="padding: 4px 10px;" onclick="this.parentElement.remove()">✕</button>
        `;
        container.appendChild(row);
        wastageLineIndex++;
    }

    addWastageLine();
</script>
@endsection
