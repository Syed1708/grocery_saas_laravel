<?php

/**
 * Static guard for printable documents.
 *
 * Three rules keep printed output legible and complete:
 *
 * 1. A view that extends the admin layout and offers a Print button must also
 *    include the shared print stylesheet, or the browser prints the sidebar,
 *    breadcrumbs and buttons along with the document.
 * 2. Inside that printable block, text colour must not depend on a theme
 *    variable. In dark mode --foreground resolves to near-white, which prints
 *    white-on-white. The shared stylesheet overrides these, but a new view
 *    must not reintroduce them.
 * 3. Standalone documents (thermal receipts, payslips, barcode sheets) render
 *    their own bare HTML. They must declare @page and use literal colours.
 */

/**
 * Blade views that render a Print action, excluding the vendor package.
 *
 * @return array<int, array{0: string, 1: string}>
 */
function printingViews(): array
{
    $dir = resource_path('views');
    $hits = [];

    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)
    );

    foreach ($iterator as $file) {
        if (! str_ends_with($file->getFilename(), '.blade.php')) {
            continue;
        }

        $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($dir) + 1));

        if (str_starts_with($relative, 'vendor/')) {
            continue;
        }

        $source = file_get_contents($file->getPathname());

        if (preg_match('/window\.print\s*\(/', $source)) {
            $hits[] = [$relative, $source];
        }
    }

    return $hits;
}

/**
 * Standalone documents are bare HTML: no admin layout, so the whole body is
 * the document and there is nothing to hide.
 */
function isStandaloneDocument(string $source): bool
{
    return ! str_contains($source, '@extends(');
}

test('the scanner finds the printing views', function () {
    $views = printingViews();

    expect(count($views))->toBeGreaterThan(10, 'Printer-view scanner found too few views — it is probably broken.');

    $names = array_column($views, 0);

    expect($names)->toContain('purchases/show.blade.php')
        ->and($names)->toContain('quotations/show.blade.php')
        ->and($names)->toContain('reports/customer_ledger.blade.php');
});

test('every printing view either uses the shared stylesheet or is a standalone document', function () {
    $missing = [];

    foreach (printingViews() as [$relative, $source]) {
        if (str_contains($source, 'reports.partials.print-styles')) {
            continue;
        }

        if (isStandaloneDocument($source)) {
            continue;
        }

        $missing[] = $relative;
    }

    expect($missing)->toBe([], 'These views print without a print stylesheet: '.implode(', ', $missing));
});

test('every printing view exposes a printable block or is standalone', function () {
    $missing = [];

    foreach (printingViews() as [$relative, $source]) {
        if (isStandaloneDocument($source)) {
            continue;
        }

        if (! str_contains($source, 'id="printable-report"')) {
            $missing[] = $relative;
        }
    }

    expect($missing)->toBe([], 'These views print the whole page because no #printable-report block exists: '.implode(', ', $missing));
});

test('standalone documents never use theme variables for colour', function () {
    $offenders = [];

    foreach (printingViews() as [$relative, $source]) {
        if (! isStandaloneDocument($source)) {
            continue;
        }

        // A bare document has no theme loaded, so var(--x) resolves to nothing.
        if (preg_match('/(?:color|background|border-color)\s*:\s*var\(--/', $source)) {
            $offenders[] = $relative;
        }
    }

    expect($offenders)->toBe([], 'These standalone documents use undefined theme variables: '.implode(', ', $offenders));
});

test('the shared print stylesheet neutralises theme colours inside the printable block', function () {
    $css = file_get_contents(resource_path('views/reports/partials/print-styles.blade.php'));

    expect($css)->toContain('@media print')
        ->and($css)->toContain('#printable-report')
        // Broad descendant override is what beats inline style="color: var(--x)".
        ->and($css)->toContain('#printable-report *')
        ->and($css)->toContain('color: #000000 !important');
});

test('the shared header and footer use literal colours, not theme fallbacks', function () {
    foreach (['reports/partials/header.blade.php', 'reports/partials/footer.blade.php'] as $partial) {
        $source = file_get_contents(resource_path('views/'.$partial));

        expect($source)->not->toContain('var(--foreground')
            ->and($source)->not->toContain('var(--muted-foreground');
    }
});
