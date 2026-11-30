@extends('tyro-dashboard::layouts.admin')

@section('title', 'Purchase Returns')

@section('breadcrumb')
<a href="{{ route($dashboardRoute::name('index')) }}">Dashboard</a>
<span class="breadcrumb-separator">/</span>
<a href="{{ route('purchases.index') }}">Purchases</a>
<span class="breadcrumb-separator">/</span>
<span>Returns</span>
@endsection

@section('content')
<div class="page-header">
    <div class="page-header-row">
        <div>
            <h1 class="page-title">Purchase Returns (মহাজনকে পণ্য ফেরত)</h1>
            <p class="page-description">Send damaged or wrong stock back to the supplier and settle by due deduction or cash refund.</p>
        </div>
        <a href="{{ route('purchases.returns.create') }}" class="btn btn-primary">+ New Return</a>
    </div>
</div>

<div class="card" style="margin-bottom: 1rem;">
    <div class="card-body" style="padding: 1rem 1.25rem;">
        <div style="font-size: 0.75rem; text-transform: uppercase; color: var(--muted-foreground); font-weight: 600;">Total Returned</div>
        <div style="font-size: 1.5rem; font-weight: 700; margin-top: 0.25rem;">৳{{ number_format($totalReturned, 2) }}</div>
    </div>
</div>

<div class="card">
    @if($returns->count())
    <div class="table-container">
        <table class="table">
            <thead>
                <tr>
                    <th>Return No</th>
                    <th>Date</th>
                    <th>Supplier</th>
                    <th>Settlement</th>
                    <th style="text-align: right;">Total (৳)</th>
                    <th style="text-align: right;">Refund (৳)</th>
                    <th style="text-align: right;">Due Cut (৳)</th>
                    <th style="text-align: right;">Actions</th>
                </tr>
            </thead>
            <tbody>
                @foreach($returns as $r)
                <tr>
                    <td><a href="{{ route('purchases.returns.show', $r) }}" style="font-family: monospace; font-weight: 700; color: var(--primary);">{{ $r->return_no }}</a></td>
                    <td>{{ $r->return_date->format('d M, Y') }}</td>
                    <td>{{ $r->supplier?->name }}</td>
                    <td><span class="badge badge-secondary">{{ str_replace('_', ' ', ucfirst($r->settlement_type)) }}</span></td>
                    <td style="text-align: right; font-family: monospace; font-weight: 700;">৳{{ number_format($r->total_amount, 2) }}</td>
                    <td style="text-align: right; font-family: monospace; color: var(--success, #10b981);">৳{{ number_format($r->refund_amount, 2) }}</td>
                    <td style="text-align: right; font-family: monospace;">৳{{ number_format($r->due_deduction, 2) }}</td>
                    <td style="text-align: right;">
                        <form action="{{ route('purchases.returns.destroy', $r) }}" method="POST" onsubmit="return confirm('ফেরত বাতিল করে স্টক ও বাকি ফিরিয়ে আনবেন?');">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn-danger" style="padding: 2px 8px; font-size: 11px;">Delete</button>
                        </form>
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    @if($returns->hasPages()) <div class="pagination">{{ $returns->links() }}</div> @endif
    @else
    <div class="empty-state">
        <h3 class="empty-state-title">No purchase returns</h3>
        <p class="empty-state-description">Return damaged or incorrect stock to a supplier.</p>
        <a href="{{ route('purchases.returns.create') }}" class="btn btn-primary">New Return</a>
    </div>
    @endif
</div>
@endsection
