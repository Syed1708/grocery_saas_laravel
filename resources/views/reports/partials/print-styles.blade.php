<style>
/*
 * Print stylesheet shared by every printable view.
 *
 * IMPORTANT: do not rely on theme CSS variables here. In dark mode the admin
 * theme sets --foreground to a near-white value, which on paper means
 * white-on-white. Everything that must be visible is forced to real colours.
 */
@media print {
    @page {
        size: A4 portrait;
        margin: 12mm;
    }

    html,
    body {
        background: #ffffff !important;
        color: #000000 !important;
        margin: 0 !important;
        padding: 0 !important;
    }

    /* Hide the app chrome; keep only the printable block. */
    body * {
        visibility: hidden !important;
    }

    .page-header,
    .filter-card,
    .btn,
    .badge,
    .breadcrumb,
    nav,
    aside,
    header,
    .sidebar,
    .topbar,
    .pagination,
    .action-buttons,
    footer:not(.print-only-footer),
    .no-print {
        display: none !important;
    }

    #printable-report,
    #printable-report * {
        visibility: visible !important;
    }

    #printable-report {
        position: absolute !important;
        inset: 0 auto auto 0 !important;
        width: 100% !important;
        margin: 0 !important;
        padding: 0 !important;
        background: #ffffff !important;
        color: #000000 !important;
        font-family: 'Hind Siliguri', 'Inter', system-ui, sans-serif !important;
        font-size: 11px !important;
    }

    /*
     * Force readable ink on every descendant, ignoring theme variables.
     *
     * This must be broad and !important: the app colours text through inline
     * style="color: var(--...)" attributes, which win over inheritance. A
     * stylesheet rule marked !important beats a non-important inline style, so
     * this is the only reliable way to guarantee black-on-white paper.
     */
    #printable-report,
    #printable-report * {
        color: #000000 !important;
    }

    #printable-report .muted,
    #printable-report [style*="muted-foreground"] {
        color: #444444 !important;
    }

    table {
        width: 100% !important;
        border-collapse: collapse !important;
        margin-top: 8px !important;
        page-break-inside: auto !important;
    }

    thead {
        display: table-header-group !important;
    }

    tr {
        page-break-inside: avoid !important;
        page-break-after: auto !important;
    }

    table th,
    table td {
        border: 1px solid #000000 !important;
        padding: 5px 8px !important;
        color: #000000 !important;
        font-size: 10.5px !important;
        background: transparent !important;
    }

    table thead th {
        background-color: #e8edf3 !important;
        font-weight: 700 !important;
        -webkit-print-color-adjust: exact !important;
        print-color-adjust: exact !important;
    }

    table tfoot td {
        font-weight: 700 !important;
    }

    /* Anything that fills a box with a dark colour must be neutralised. */
    #printable-report [style*="background: var(--muted"],
    #printable-report [style*="background: rgba(148"] {
        background: #f1f5f9 !important;
        -webkit-print-color-adjust: exact !important;
        print-color-adjust: exact !important;
    }
}
</style>
