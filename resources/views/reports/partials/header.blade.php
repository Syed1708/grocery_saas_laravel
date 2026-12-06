<div class="report-header-banner" style="text-align: center; border-bottom: 2px solid #334155; padding-bottom: 12px; margin-bottom: 16px;">
    <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; margin-bottom: 10px;">
        <div style="text-align: left;">
            <h1 style="font-size: 1.4rem; font-weight: 800; margin: 0; color: #0f172a; letter-spacing: -0.01em;">{{ $shop['name'] }}</h1>
            <div style="font-size: 0.82rem; font-weight: 600; color: #475569;">{{ $shop['name_en'] }}</div>
            <div style="font-size: 0.72rem; color: #64748b; margin-top: 2px;">{{ $shop['address'] }} · {{ $shop['phone'] }}</div>
        </div>
        <div style="text-align: right; flex-shrink: 0;">
            <div style="font-size: 0.68rem; text-transform: uppercase; letter-spacing: 0.04em; color: #64748b;">Print Date &amp; Time</div>
            <div style="font-size: 0.8rem; font-weight: 700; font-family: ui-monospace, monospace; color: #0f172a;">{{ $shop['print_time'] }}</div>
        </div>
    </div>
    <div style="background: #f1f5f9; padding: 7px 16px; border-radius: 6px; display: inline-block; border: 1px solid #cbd5e1;">
        <strong style="font-size: 0.9rem; color: #0f172a; text-transform: uppercase; letter-spacing: 0.03em;">{{ $reportTitle }}</strong>
        @if(isset($fromDate) && isset($toDate))
            <span style="font-size: 0.78rem; font-weight: 600; color: #475569; margin-left: 8px;">
                ({{ date('d M, Y', strtotime($fromDate)) }} — {{ date('d M, Y', strtotime($toDate)) }})
            </span>
        @endif
    </div>
</div>
