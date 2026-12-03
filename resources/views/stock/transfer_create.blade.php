@extends('tyro-dashboard::layouts.admin')

@section('title', 'New Stock Transfer')

@section('breadcrumb')
<a href="{{ route($dashboardRoute::name('index')) }}">Dashboard</a>
<span class="breadcrumb-separator">/</span>
<a href="{{ route('stock-transfers.index') }}">Stock Transfers</a>
<span class="breadcrumb-separator">/</span>
<span>Create</span>
@endsection

@section('content')
<div class="page-header">
    <div class="page-header-row">
        <div>
            <h1 class="page-title">Dispatch Stock to Another Branch (স্টক পাঠান)</h1>
            <p class="page-description">Stock leaves the current branch immediately and waits for receipt at the destination.</p>
        </div>
        <a href="{{ route('stock-transfers.index') }}" class="btn btn-secondary">← Back</a>
    </div>
</div>

<div class="card" style="max-width: 980px; margin: 0 auto;">
    <div class="card-body">
        <form action="{{ route('stock-transfers.store') }}" method="POST">
            @csrf

            <div style="display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 1rem; margin-bottom: 1rem;">
                <div class="form-group">
                    <label class="form-label">Transfer No <span style="color: var(--danger);">*</span></label>
                    <input type="text" name="transfer_no" class="form-input" value="{{ old('transfer_no', $autoNo) }}" required style="font-family: monospace;">
                </div>
                <div class="form-group">
                    <label class="form-label">Dispatch Date <span style="color: var(--danger);">*</span></label>
                    <input type="date" name="dispatch_date" class="form-input" value="{{ old('dispatch_date', now()->toDateString()) }}" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Destination Branch <span style="color: var(--danger);">*</span></label>
                    <select name="to_branch_id" class="form-select" required>
                        <option value="">Select branch</option>
                        @foreach($branches as $b)
                            @if((int) $b->id !== (int) (session('active_branch_id') ?? $b->id))
                                <option value="{{ $b->id }}" {{ old('to_branch_id') == $b->id ? 'selected' : '' }}>{{ $b->name }} ({{ $b->code }})</option>
                            @endif
                        @endforeach
                    </select>
                </div>
            </div>

            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 0.75rem; margin-bottom: 1rem;">
                <div class="form-group">
                    <label class="form-label">Driver Name</label>
                    <input type="text" name="driver_name" class="form-input" value="{{ old('driver_name') }}">
                </div>
                <div class="form-group">
                    <label class="form-label">Driver Phone</label>
                    <input type="text" name="driver_phone" class="form-input" value="{{ old('driver_phone') }}">
                </div>
                <div class="form-group">
                    <label class="form-label">Vehicle No</label>
                    <input type="text" name="vehicle_no" class="form-input" value="{{ old('vehicle_no') }}">
                </div>
            </div>

            <div style="margin-bottom: 1rem;">
                <label class="form-label">Products <span style="color: var(--danger);">*</span></label>
                <div id="transfer-lines" style="display: flex; flex-direction: column; gap: 0.5rem;"></div>
                <button type="button" onclick="addTransferLine()" class="btn btn-secondary" style="margin-top: 0.5rem;">+ Add Product Line</button>
            </div>

            <div class="form-group" style="margin-bottom: 1rem;">
                <label class="form-label">Notes</label>
                <textarea name="notes" class="form-input" rows="2">{{ old('notes') }}</textarea>
            </div>

            <div style="display: flex; gap: 0.75rem; justify-content: flex-end;">
                <a href="{{ route('stock-transfers.index') }}" class="btn btn-secondary">Cancel</a>
                <button type="submit" class="btn btn-primary">Dispatch Transfer</button>
            </div>
        </form>
    </div>
</div>

@php
    $productOptions = $products->map(fn ($p) => [
        'id' => $p->id,
        'label' => $p->name . ' (' . ($p->unit?->short_code ?? 'pc') . ')',
    ])->values();
@endphp

<script>
    const TRANSFER_PRODUCTS = @json($productOptions);
    let transferLineIndex = 0;

    function transferOptionsHtml() {
        return '<option value="">Select product</option>' + TRANSFER_PRODUCTS.map(p =>
            `<option value="${p.id}">${p.label}</option>`
        ).join('');
    }

    function addTransferLine() {
        const container = document.getElementById('transfer-lines');
        const row = document.createElement('div');
        row.style.cssText = 'display: grid; grid-template-columns: 1fr 140px auto; gap: 0.5rem; align-items: center;';
        row.innerHTML = `
            <select name="items[${transferLineIndex}][product_id]" class="form-select" required>${transferOptionsHtml()}</select>
            <input type="number" step="0.01" min="0.01" name="items[${transferLineIndex}][quantity]" class="form-input" placeholder="Qty" required>
            <button type="button" class="btn btn-danger" style="padding: 4px 10px;" onclick="this.parentElement.remove()">✕</button>
        `;
        container.appendChild(row);
        transferLineIndex++;
    }

    addTransferLine();
</script>
@endsection
