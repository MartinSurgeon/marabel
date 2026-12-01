<?php
/**
 * Test-only static check of the templates. Prints one line per problem, nothing if clean.
 *
 * A helper declared inside `if (!function_exists('x')) { function x() … }` only exists
 * once PHP reaches that line. Used higher up in the same template, the page crashes
 * half-way ("Call to undefined function getOrdinal()" broke the parent portal).
 */
$root = dirname(__DIR__, 2) . '/templates';
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
foreach ($it as $file) {
    if (!str_ends_with((string)$file, '.php')) continue;
    $lines = file((string)$file);
    foreach ($lines as $i => $line) {
        if (!preg_match("/if \\(!function_exists\\('([A-Za-z_][A-Za-z0-9_]*)'\\)\\)/", $line, $m)) continue;
        $fn = $m[1];
        foreach ($lines as $j => $use) {
            if ($j >= $i) break;
            if (preg_match('#^\s*(\*|//|/\*|\#)#', $use)) continue;          // comments only mention it
            if (preg_match('/\b' . preg_quote($fn, '/') . '\s*\(/', $use) && !preg_match('/function\s+' . preg_quote($fn, '/') . '\b/', $use)) {
                $rel = str_replace('\\', '/', substr((string)$file, strlen($root) + 1));
                echo "templates/{$rel}: {$fn}() is used on line " . ($j + 1) . " but declared on line " . ($i + 1) . "\n";
                break;
            }
        }
    }
}
