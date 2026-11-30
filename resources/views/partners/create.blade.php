@extends('tyro-dashboard::layouts.admin')

@section('title', 'Add Partner')

@section('breadcrumb')
<a href="{{ route($dashboardRoute::name('index')) }}">Dashboard</a>
<span class="breadcrumb-separator">/</span>
<a href="{{ route('partners.index') }}">Family Ledger</a>
<span class="breadcrumb-separator">/</span>
<span>Create</span>
@endsection

@section('content')
<div class="page-header">
    <div class="page-header-row">
        <div>
            <h1 class="page-title">Add Family Partner (নতুন পার্টনার)</h1>
            <p class="page-description">Register a partner with their capital share and monthly allowance.</p>
        </div>
        <a href="{{ route('partners.index') }}" class="btn btn-secondary">← Back</a>
    </div>
</div>

<div class="card" style="max-width: 760px; margin: 0 auto;">
    <div class="card-body">
        <form action="{{ route('partners.store') }}" method="POST">
            @csrf

            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; margin-bottom: 1rem;">
                <div class="form-group">
                    <label class="form-label" for="name">Partner Name <span style="color: var(--danger, #ef4444);">*</span></label>
                    <input type="text" id="name" name="name" class="form-input" value="{{ old('name') }}" required>
                </div>
                <div class="form-group">
                    <label class="form-label" for="relationship">Relationship <span style="color: var(--danger, #ef4444);">*</span></label>
                    <select id="relationship" name="relationship" class="form-select" required>
                        @foreach(['father' => 'Father (পিতা)', 'uncle' => 'Uncle (চাচা)', 'brother' => 'Brother (ভাই)', 'self' => 'Self (নিজে)', 'other' => 'Other (অন্যান্য)'] as $value => $label)
                            <option value="{{ $value }}" {{ old('relationship') === $value ? 'selected' : '' }}>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; margin-bottom: 1rem;">
                <div class="form-group">
                    <label class="form-label" for="phone">Phone</label>
                    <input type="text" id="phone" name="phone" class="form-input" value="{{ old('phone') }}">
                </div>
                <div class="form-group">
                    <label class="form-label" for="nid_number">NID Number</label>
                    <input type="text" id="nid_number" name="nid_number" class="form-input" value="{{ old('nid_number') }}">
                </div>
            </div>

            <div style="display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 1rem; margin-bottom: 1rem;">
                <div class="form-group">
                    <label class="form-label" for="equity_percent">Equity %</label>
                    <input type="number" step="0.01" min="0" max="100" id="equity_percent" name="equity_percent" class="form-input" value="{{ old('equity_percent', 0) }}">
                </div>
                <div class="form-group">
                    <label class="form-label" for="opening_capital">Opening Capital (৳)</label>
                    <input type="number" step="0.01" min="0" id="opening_capital" name="opening_capital" class="form-input" value="{{ old('opening_capital', 0) }}">
                </div>
                <div class="form-group">
                    <label class="form-label" for="monthly_allowance">Monthly Allowance (৳)</label>
                    <input type="number" step="0.01" min="0" id="monthly_allowance" name="monthly_allowance" class="form-input" value="{{ old('monthly_allowance', 0) }}">
                </div>
            </div>

            <div class="form-group" style="margin-bottom: 1rem;">
                <label class="form-label" for="status">Status <span style="color: var(--danger, #ef4444);">*</span></label>
                <select id="status" name="status" class="form-select" required>
                    <option value="active" {{ old('status', 'active') === 'active' ? 'selected' : '' }}>Active</option>
                    <option value="inactive" {{ old('status') === 'inactive' ? 'selected' : '' }}>Inactive</option>
                </select>
            </div>

            <div class="form-group" style="margin-bottom: 1rem;">
                <label class="form-label" for="notes">Notes</label>
                <textarea id="notes" name="notes" class="form-input" rows="3">{{ old('notes') }}</textarea>
            </div>

            <div style="display: flex; gap: 0.75rem; justify-content: flex-end;">
                <a href="{{ route('partners.index') }}" class="btn btn-secondary">Cancel</a>
                <button type="submit" class="btn btn-primary">Save Partner</button>
            </div>
        </form>
    </div>
</div>
@endsection
