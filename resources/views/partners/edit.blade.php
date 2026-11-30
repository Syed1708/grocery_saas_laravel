@extends('tyro-dashboard::layouts.admin')

@section('title', 'Edit Partner')

@section('breadcrumb')
<a href="{{ route($dashboardRoute::name('index')) }}">Dashboard</a>
<span class="breadcrumb-separator">/</span>
<a href="{{ route('partners.index') }}">Family Ledger</a>
<span class="breadcrumb-separator">/</span>
<span>Edit</span>
@endsection

@section('content')
<div class="page-header">
    <div class="page-header-row">
        <div>
            <h1 class="page-title">Edit Partner (পার্টনার তথ্য সংশোধন)</h1>
            <p class="page-description">{{ $partner->name }}</p>
        </div>
        <a href="{{ route('partners.index') }}" class="btn btn-secondary">← Back</a>
    </div>
</div>

<div class="card" style="max-width: 760px; margin: 0 auto;">
    <div class="card-body">
        <form action="{{ route('partners.update', $partner) }}" method="POST">
            @csrf
            @method('PUT')
            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; margin-bottom: 1rem;">
                <div class="form-group">
                    <label class="form-label" for="name">Partner Name <span style="color: var(--danger, #ef4444);">*</span></label>
                    <input type="text" id="name" name="name" class="form-input" value="{{ old('name', $partner->name) }}" required>
                </div>
                <div class="form-group">
                    <label class="form-label" for="relationship">Relationship <span style="color: var(--danger, #ef4444);">*</span></label>
                    <select id="relationship" name="relationship" class="form-select" required>
                        @foreach(['father' => 'Father (পিতা)', 'uncle' => 'Uncle (চাচা)', 'brother' => 'Brother (ভাই)', 'self' => 'Self (নিজে)', 'other' => 'Other (অন্যান্য)'] as $value => $label)
                            <option value="{{ $value }}" {{ old('relationship', $partner->relationship) === $value ? 'selected' : '' }}>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; margin-bottom: 1rem;">
                <div class="form-group">
                    <label class="form-label" for="phone">Phone</label>
                    <input type="text" id="phone" name="phone" class="form-input" value="{{ old('phone', $partner->phone) }}">
                </div>
                <div class="form-group">
                    <label class="form-label" for="nid_number">NID Number</label>
                    <input type="text" id="nid_number" name="nid_number" class="form-input" value="{{ old('nid_number', $partner->nid_number) }}">
                </div>
            </div>

            <div style="display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 1rem; margin-bottom: 1rem;">
                <div class="form-group">
                    <label class="form-label" for="equity_percent">Equity %</label>
                    <input type="number" step="0.01" min="0" max="100" id="equity_percent" name="equity_percent" class="form-input" value="{{ old('equity_percent', $partner->equity_percent) }}">
                </div>
                <div class="form-group">
                    <label class="form-label" for="opening_capital">Opening Capital (৳)</label>
                    <input type="number" step="0.01" min="0" id="opening_capital" name="opening_capital" class="form-input" value="{{ old('opening_capital', $partner->opening_capital) }}">
                </div>
                <div class="form-group">
                    <label class="form-label" for="monthly_allowance">Monthly Allowance (৳)</label>
                    <input type="number" step="0.01" min="0" id="monthly_allowance" name="monthly_allowance" class="form-input" value="{{ old('monthly_allowance', $partner->monthly_allowance) }}">
                </div>
            </div>

            <div class="form-group" style="margin-bottom: 1rem;">
                <label class="form-label" for="status">Status <span style="color: var(--danger, #ef4444);">*</span></label>
                <select id="status" name="status" class="form-select" required>
                    <option value="active" {{ old('status', $partner->status) === 'active' ? 'selected' : '' }}>Active</option>
                    <option value="inactive" {{ old('status', $partner->status) === 'inactive' ? 'selected' : '' }}>Inactive</option>
                </select>
            </div>

            <div class="form-group" style="margin-bottom: 1rem;">
                <label class="form-label" for="notes">Notes</label>
                <textarea id="notes" name="notes" class="form-input" rows="3">{{ old('notes', $partner->notes) }}</textarea>
            </div>

            <div style="display: flex; gap: 0.75rem; justify-content: flex-end;">
                <a href="{{ route('partners.index') }}" class="btn btn-secondary">Cancel</a>
                <button type="submit" class="btn btn-primary">Update Partner</button>
            </div>
        </form>

        <form action="{{ route('partners.destroy', $partner) }}" method="POST" style="margin-top: 1rem; padding-top: 1rem; border-top: 1px solid var(--border, #e2e8f0);" onsubmit="return confirm('পার্টনার মুছে ফেলবেন?');">
            @csrf
            @method('DELETE')
            <button type="submit" class="btn btn-danger">Delete Partner</button>
        </form>
    </div>
</div>
@endsection
