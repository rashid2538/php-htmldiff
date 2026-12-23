<?php

declare(strict_types=1);

/**
 * Renders every playground preset to a static HTML page, e.g. for GitHub Pages:
 *
 *     php demo/build-static.php /path/to/output
 *
 * The showcase preset becomes index.html; every other preset becomes <key>.html.
 */

if (!isset($argv[1])) {
    fwrite(STDERR, "Usage: php demo/build-static.php <output-dir>\n");
    exit(1);
}

$outputDir = rtrim($argv[1], '/');
if (!is_dir($outputDir) && !mkdir($outputDir, 0777, true)) {
    fwrite(STDERR, "Cannot create {$outputDir}\n");
    exit(1);
}

define('HTMLDIFF_STATIC_SITE', true);
$_SERVER['REQUEST_METHOD'] = 'GET';

/**
 * @return array{string, list<string>} the page HTML and all preset keys
 */
function renderPreset(string $preset): array
{
    $_GET = ['preset' => $preset];
    ob_start();
    include __DIR__ . '/index.php';

    return [(string) ob_get_clean(), array_keys($presets)];
}

[, $keys] = renderPreset('showcase');
foreach ($keys as $key) {
    [$html] = renderPreset($key);
    $file = $outputDir . '/' . ($key === 'showcase' ? 'index.html' : $key . '.html');
    file_put_contents($file, $html);
    echo "Wrote {$file}\n";
}
