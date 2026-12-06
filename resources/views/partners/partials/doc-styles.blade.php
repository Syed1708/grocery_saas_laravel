<style>
/*
 * Printable document styles for single-record documents (voucher, invoice,
 * statement). These render standalone — no app chrome — so colours are literal
 * and never depend on the theme (dark mode would otherwise print white on
 * white).
 */
@page {
    size: A4 portrait;
    margin: 14mm 14mm 16mm;
}

* {
    box-sizing: border-box;
}

body {
    margin: 0;
    padding: 0;
    background: #ffffff;
    color: #0f172a;
    font-family: 'Hind Siliguri', 'Inter', system-ui, -apple-system, sans-serif;
    font-size: 12px;
    line-height: 1.45;
    -webkit-print-color-adjust: exact;
    print-color-adjust: exact;
}

.doc {
    width: 100%;
    max-width: 190mm;
    margin: 0 auto;
    padding: 0;
}

/* Toolbar — screen only */
.doc-toolbar {
    position: sticky;
    top: 0;
    z-index: 10;
    display: flex;
    gap: 8px;
    justify-content: flex-end;
    padding: 10px 0;
    margin-bottom: 6px;
    background: #f8fafc;
    border-bottom: 1px solid #e2e8f0;
}

.doc-btn {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 7px 14px;
    border-radius: 7px;
    border: 1px solid #cbd5e1;
    background: #ffffff;
    color: #0f172a;
    font-size: 12px;
    font-weight: 600;
    cursor: pointer;
    text-decoration: none;
}

.doc-btn-primary {
    background: #0284c7;
    border-color: #0284c7;
    color: #ffffff;
}

/* Masthead */
.doc-masthead {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 20px;
    padding-bottom: 12px;
    border-bottom: 2.5px solid #0f172a;
}

.doc-shop-name {
    font-size: 19px;
    font-weight: 800;
    letter-spacing: -0.01em;
    margin: 0;
}

.doc-shop-meta {
    font-size: 10.5px;
    color: #475569;
    margin-top: 3px;
}

.doc-title-box {
    text-align: right;
    flex-shrink: 0;
}

.doc-title {
    display: inline-block;
    padding: 7px 16px;
    border: 1.5px solid #0f172a;
    border-radius: 5px;
    font-size: 12.5px;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: 0.05em;
}

.doc-ref {
    margin-top: 6px;
    font-size: 11px;
    font-family: ui-monospace, monospace;
    color: #334155;
}

/* Meta grid */
.doc-meta {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(140px, 1fr));
    gap: 10px 18px;
    margin: 14px 0;
    padding: 11px 14px;
    background: #f1f5f9;
    border: 1px solid #e2e8f0;
    border-radius: 6px;
}

.doc-meta-label {
    font-size: 9.5px;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    color: #64748b;
    font-weight: 700;
}

.doc-meta-value {
    font-size: 12.5px;
    font-weight: 700;
    margin-top: 2px;
}

.doc-meta-value.mono {
    font-family: ui-monospace, monospace;
}

/* Tables */
.doc-table {
    width: 100%;
    border-collapse: collapse;
    margin-top: 10px;
}

.doc-table th,
.doc-table td {
    border: 1px solid #cbd5e1;
    padding: 5px 6px;
    font-size: 10px;
    text-align: left;
    vertical-align: top;
}

/* Dense ledgers: keep every row on one line so 100+ rows stay readable. */
.doc-table-dense th,
.doc-table-dense td {
    padding: 3px 5px;
    font-size: 9.5px;
    white-space: nowrap;
}

.doc-table-dense td:nth-child(5) {
    white-space: normal;
    overflow: hidden;
    text-overflow: ellipsis;
}

.doc-table thead th {
    background: #e8edf3;
    font-weight: 800;
    font-size: 10.5px;
    text-transform: uppercase;
    letter-spacing: 0.03em;
}

.doc-table tfoot td {
    background: #f1f5f9;
    font-weight: 800;
}

.doc-table .num {
    text-align: right;
    font-family: ui-monospace, monospace;
    white-space: nowrap;
}

.doc-table .center {
    text-align: center;
}

thead {
    display: table-header-group;
}

tr {
    page-break-inside: avoid;
}

/* Big amount panel */
.doc-amount {
    margin: 16px 0;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 16px;
    padding: 14px 18px;
    border: 2px solid #0f172a;
    border-radius: 7px;
}

.doc-amount-label {
    font-size: 11px;
    text-transform: uppercase;
    letter-spacing: 0.06em;
    font-weight: 700;
    color: #475569;
}

.doc-amount-value {
    font-size: 22px;
    font-weight: 800;
    font-family: ui-monospace, monospace;
    letter-spacing: -0.02em;
}

.doc-amount-in {
    color: #047857;
}

.doc-amount-out {
    color: #b91c1c;
}

/* Badges */
.doc-badge {
    display: inline-block;
    padding: 2px 9px;
    border-radius: 20px;
    font-size: 9.5px;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: 0.04em;
    border: 1px solid transparent;
}

.doc-badge-in {
    background: #d1fae5;
    color: #065f46;
    border-color: #6ee7b7;
}

.doc-badge-out {
    background: #fee2e2;
    color: #991b1b;
    border-color: #fca5a5;
}

/* Notes */
.doc-notes {
    margin-top: 14px;
    padding: 10px 13px;
    border-left: 3px solid #94a3b8;
    background: #f8fafc;
    font-size: 11px;
    color: #334155;
}

/* Signatures */
.doc-sign {
    display: grid;
    grid-template-columns: 1fr 1fr 1fr;
    gap: 24px;
    margin-top: 44px;
    text-align: center;
    page-break-inside: avoid;
    break-inside: avoid;
}

.doc-sign-line {
    width: 100%;
    border-top: 1.5px solid #475569;
    margin-bottom: 6px;
}

.doc-sign-label {
    font-size: 10px;
    font-weight: 700;
    color: #334155;
}

.doc-foot {
    margin-top: 22px;
    padding-top: 7px;
    border-top: 1px dashed #cbd5e1;
    text-align: center;
    font-size: 9.5px;
    color: #64748b;
}

/* Section heading inside a document */
.doc-section {
    margin-top: 18px;
    padding-bottom: 4px;
    border-bottom: 1.5px solid #0f172a;
    font-size: 11.5px;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: 0.05em;
}

@media print {
    .doc-toolbar {
        display: none !important;
    }

    .doc {
        max-width: none;
    }

    body {
        font-size: 11px;
    }
}
</style>
