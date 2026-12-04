<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

uses(RefreshDatabase::class);

/**
 * Guards against the "loan_no" class of bug: a controller writing a column,
 * enum value or route name that does not exist. Those fail only at runtime,
 * when a user happens to click that button.
 *
 * RefreshDatabase is REQUIRED: without it the in-memory SQLite database has no
 * tables, Schema::hasTable() returns false for everything, and every check
 * below would pass vacuously. Each test asserts it actually scanned real tables.
 *
 * Verified against a planted-bug fixture (see the last test) so a green run
 * is meaningful rather than a parser that silently matches nothing.
 */

/** @return array<string, array<int, string>> "table.column" => allowed values */
function enumColumns(string $root): array
{
    $enumCols = [];

    foreach (glob("$root/database/migrations/*.php") as $file) {
        $src = file_get_contents($file);
        $current = null;

        preg_match_all(
            "/Schema::(?:create|table)\('([a-z_]+)'|\\\$table->enum\('([a-z_]+)',\s*\[([^\]]+)\]/s",
            $src,
            $m,
            PREG_SET_ORDER
        );

        foreach ($m as $hit) {
            if (! empty($hit[1])) {
                $current = $hit[1];
            } elseif (! empty($hit[2]) && $current) {
                preg_match_all("/'([a-z_]+)'/", $hit[3], $vals);
                $enumCols["$current.{$hit[2]}"] = $vals[1];
            }
        }
    }

    return $enumCols;
}

/** @return array<string, string> model class => table */
function modelTables(string $root): array
{
    $out = [];

    foreach (glob("$root/app/Models/*.php") as $file) {
        if (! preg_match('/class\s+(\w+)\s+extends/', file_get_contents($file), $cm)) {
            continue;
        }

        $full = 'App\\Models\\'.$cm[1];

        if (! class_exists($full)) {
            continue;
        }

        try {
            $out[$cm[1]] = (new $full)->getTable();
        } catch (Throwable $e) {
            // models without a resolvable connection are skipped
        }
    }

    return $out;
}

/**
 * Scan a PHP source string for phantom columns and invalid enum values.
 *
 * Catches three shapes, because controllers use all of them:
 *   1. Model::create([ 'col' => ... ])            — inline array
 *   2. $payload['col'] = ...  /  $validated['col'] = ...
 *      where $payload is later passed to Model::create()
 *   3. 'col' => 'value' written where `col` is an enum column
 *
 * @return array<int, string>
 */
function phantomColumnProblems(string $source, array $modelTables, array $enumCols): array
{
    $problems = [];

    // ---- shape 1: inline Model::create([...]) ----
    preg_match_all(
        '/([A-Z]\w+)::(create|firstOrCreate|updateOrCreate)\(\s*\[/',
        $source,
        $hits,
        PREG_SET_ORDER | PREG_OFFSET_CAPTURE
    );

    foreach ($hits as $hit) {
        [$class, $table, $chunk] = modelCallChunk($source, $hit, $modelTables);

        if ($table === null) {
            continue;
        }

        $problems = array_merge($problems, inspectKeys($chunk, $class, $table, $enumCols));
    }

    // ---- shape 2: $var['col'] = ... feeding Model::create($var) ----
    //
    // Regex cannot attribute a `$validated[...]` assignment to a model call when
    // a file reuses the variable name for different payloads (PartnerLedgerController
    // uses $validated for Partner in store() and for part of a
    // PartnerTransaction payload in storeTransaction()).
    //
    // To stay free of false positives we only run this check when a file has
    // EXACTLY ONE variable-fed create() call and no inline-array create() of a
    // different model that could share the same variable. Ambiguous files are
    // covered by feature tests instead.
    preg_match_all('/([A-Z]\w+)::(create|firstOrCreate|updateOrCreate)\(\s*(\$(\w+)|\[)/', $source, $calls, PREG_SET_ORDER);

    $varFed = [];
    $inlineModels = [];

    foreach ($calls as $c) {
        if (! empty($c[4])) {
            $varFed[$c[4]][] = $c[1];
        } else {
            $inlineModels[$c[1]] = true;
        }
    }

    foreach ($varFed as $var => $classes) {
        $unique = array_unique($classes);

        // Only proceed when there is exactly one variable-fed model in the file.
        if (count($varFed) !== 1 || count($unique) !== 1) {
            continue;
        }

        $class = $unique[0];

        // If the file also builds other models inline, the same variable may
        // carry a different shape. Skip rather than guess.
        if (count($inlineModels) > 0) {
            continue;
        }

        if (! isset($modelTables[$class])) {
            continue;
        }

        $table = $modelTables[$class];

        if (! Schema::hasTable($table)) {
            continue;
        }

        $pattern = '/\$'.preg_quote($var, '/')."\\['([a-z_]+)'\\]\\s*=/";

        if (! preg_match_all($pattern, $source, $am)) {
            continue;
        }

        $cols = Schema::getColumnListing($table);

        foreach (array_unique($am[1]) as $key) {
            if (! in_array($key, $cols, true)) {
                $problems[] = "{$class}::\${$var}['{$key}'] has no column on `{$table}`";
            }
        }
    }

    return $problems;
}

/**
 * Resolve a model call to [class, table, balanced chunk]; table null when unscannable.
 *
 * @return array{0: string, 1: ?string, 2: string}
 */
function modelCallChunk(string $source, array $hit, array $modelTables): array
{
    $class = $hit[1][0];

    if (! isset($modelTables[$class])) {
        return [$class, null, ''];
    }

    $table = $modelTables[$class];

    if (! Schema::hasTable($table)) {
        return [$class, null, ''];
    }

    // Cut at the balanced closing paren so multi-argument calls such as
    // firstOrCreate([...], [...]) do not bleed into surrounding code.
    // The slice begins at `Model`, so skip to its first `[` and start there:
    // that bracket is then depth 0(outer)=1 and payload keys are at depth 1.
    $raw = substr($source, $hit[0][1], 4000);
    $start = strpos($raw, '[');

    if ($start === false) {
        return [$class, $table, ''];
    }

    $chunk = substr($raw, $start);
    $depth = 0;
    $cut = strlen($chunk);

    for ($i = 0; $i < strlen($chunk); $i++) {
        $c = $chunk[$i];
        if ($c === '(' || $c === '[') {
            $depth++;
        } elseif ($c === ')' || $c === ']') {
            $depth--;
            if ($depth <= 0) {
                $cut = $i;
                break;
            }
        }
    }

    return [$class, $table, substr($chunk, 0, $cut + 1)];
}

/**
 * Inspect an inline `Model::create([...])` payload slice.
 *
 * Only TOP-LEVEL keys count. A nested array (e.g. a JSON payload written into a
 * `notes` column) has its own keys, and those are not columns — so depth is
 * tracked and `['cash' => 100]` inside json_encode([...]) is not reported as
 * `Sale::cash`.
 *
 * @return array<int, string>
 */
function inspectKeys(string $chunk, string $class, string $table, array $enumCols): array
{
    $problems = [];
    $cols = Schema::getColumnListing($table);

    // The slice starts after `Model::create(` — so its opening `[` is the first
    // bracket, and payload keys sit at depth 1. Prime depth at 0 and count from
    // the slice, which begins at the `[` (see modelCallChunk).
    $depth = 0;
    $length = strlen($chunk);

    for ($i = 0; $i < $length; $i++) {
        $c = $chunk[$i];

        if ($c === '[' || $c === '(') {
            $depth++;

            continue;
        }

        if ($c === ']' || $c === ')') {
            $depth--;

            continue;
        }

        // A key is a quoted identifier followed by => at depth 1.
        if ($depth === 1 && $c === "'" && preg_match("/^'([a-z_]+)'\\s*=>/", substr($chunk, $i), $m)) {
            $key = $m[1];

            if (! in_array($key, $cols, true)) {
                $problems[] = "{$class}::{$key} has no column on `{$table}`";
            } else {
                $enumKey = "{$table}.{$key}";

                if (isset($enumCols[$enumKey])
                    && preg_match("/'{$key}'\\s*=>\\s*'([a-z_]+)'/", $chunk, $vm)
                    && ! in_array($vm[1], $enumCols[$enumKey], true)) {
                    $problems[] = "{$table}.{$key}='{$vm[1]}' is not in the enum";
                }
            }

            $i += strlen($m[0]) - 1;
        }
    }

    return array_values(array_unique($problems));
}

test('no controller writes a column that does not exist', function () {
    $root = base_path();
    $modelTables = modelTables($root);
    $enumCols = enumColumns($root);

    expect($modelTables)->not->toBeEmpty();

    // Prove the scan is real, not vacuous: the tables it depends on must exist
    // and the enum parser must have found the columns it checks against.
    expect(Schema::hasTable('loans'))->toBeTrue();
    expect(Schema::hasTable('account_transactions'))->toBeTrue();
    expect($enumCols)->not->toBeEmpty();
    expect($enumCols)->toHaveKey('account_transactions.type');

    $problems = [];

    foreach (glob("$root/app/Http/Controllers/*.php") as $file) {
        $problems = array_merge(
            $problems,
            phantomColumnProblems(file_get_contents($file), $modelTables, $enumCols)
        );
    }

    expect(array_values(array_unique($problems)))->toBe([], 'Phantom columns or invalid enum values found');
});

test('no view or controller references a route name that does not exist', function () {
    $names = collect(Route::getRoutes())
        ->map(fn ($r) => $r->getName())
        ->filter()
        ->unique()
        ->values()
        ->all();

    expect($names)->not->toBeEmpty();

    $files = glob(base_path('app/Http/Controllers/*.php'));
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(base_path('resources/views')));
    foreach ($it as $f) {
        if ($f->isFile() && str_ends_with($f->getFilename(), '.blade.php')) {
            $files[] = $f->getPathname();
        }
    }

    $missing = [];

    foreach ($files as $file) {
        if (preg_match_all("/route\(\s*'([a-z0-9._\-]+)'/", file_get_contents($file), $rm)) {
            foreach (array_unique($rm[1]) as $name) {
                if (! in_array($name, $names, true)) {
                    $missing[] = basename($file)." -> route('{$name}')";
                }
            }
        }
    }

    expect(array_values(array_unique($missing)))->toBe([], 'Undefined route names found');
});

test('the sweep detects planted phantom columns and invalid enum values', function () {
    $root = base_path();
    $modelTables = modelTables($root);
    $enumCols = enumColumns($root);

    expect(modelTables($root))->not->toBeEmpty();
    expect(Schema::hasTable('loans'))->toBeTrue();

    // Shape 1: inline array payload.
    $inline = <<<'PHP'
    <?php
    Loan::create([
        'loan_no'   => 'LN-1',
        'bogus_col' => 'x',
        'trx_code'  => 'Y',
    ]);
    PHP;

    $inlineProblems = phantomColumnProblems($inline, $modelTables, $enumCols);

    expect($inlineProblems)->toContain('Loan::bogus_col has no column on `loans`');
    expect($inlineProblems)->toContain('Loan::trx_code has no column on `loans`');

    // Shape 2: variable assignment — how the real loan bug was written.
    // The checker only runs this when the snippet has a single variable-fed
    // create() and no inline-array creates (see the comment in the checker).
    $assigned = <<<'PHP'
    <?php
    $validated['bogus_col'] = 'x';
    $validated['another_bogus'] = 'y';
    $loan = Loan::create($validated);
    PHP;

    $assignedProblems = phantomColumnProblems($assigned, $modelTables, $enumCols);

    expect($assignedProblems)->toContain("Loan::\$validated['bogus_col'] has no column on `loans`");
    expect($assignedProblems)->toContain("Loan::\$validated['another_bogus'] has no column on `loans`");

    // Shape 3: an enum value the column does not allow.
    $badEnum = <<<'PHP'
    <?php
    AccountTransaction::create([
        'type' => 'loan',
    ]);
    PHP;

    expect(phantomColumnProblems($badEnum, $modelTables, $enumCols))
        ->toContain("account_transactions.type='loan' is not in the enum");
});
