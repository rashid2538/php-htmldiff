<?php

declare(strict_types=1);

$autoload = __DIR__ . '/../vendor/autoload.php';
if (is_file($autoload)) {
    require_once $autoload;
} else {
    require_once __DIR__ . '/../HtmlDiff.php';
}

use Suhlma\HtmlDiff\HtmlDiff;
use Suhlma\HtmlDiff\HtmlDiffConfig;

/** @var array<string, array{label: string, old: string, new: string, detectMoves?: bool}> $presets */
$presets = [
    'showcase' => [
        'label' => 'Multiple Simultaneous Changes (Showcase)',
        'old' => <<<'HTML'
<p><i>This is</i> some sample text to <strong>demonstrate</strong> the capability of the <strong>HTML diff tool</strong>.</p>
<p>It is based on the <b>Ruby</b> implementation found <a href="https://github.com/myobie/htmldiff">here</a>. Note how the link has no tooltip.</p>
<table cellpadding="0" cellspacing="0">
  <tr><td>Some sample text</td><td>Some sample value</td></tr>
  <tr><td>Data 1 (this row will be removed)</td><td>Data 2</td></tr>
</table>
Here is a number 2 32
HTML,
        'new' => <<<'HTML'
<p>This is some sample <strong>text to</strong> demonstrate the awesome capabilities of the <strong>HTML <u>diff</u> tool</strong>.</p><br/><br/>Extra spacing here that was not here before.
<p>It is <i>based</i> on the Ruby implementation found <a title="Cool tooltip" href="https://github.com/myobie/htmldiff">here</a>. Note how the link has a tooltip now and the HTML diff algorithm has preserved formatting.</p>
<table cellpadding="0" cellspacing="0">
  <tr><td>Some sample <strong>bold text</strong></td><td>Some sample value</td></tr>
</table>
Here is a number 2 <sup>32</sup>
HTML,
    ],
    'basic' => [
        'label' => 'Basic HTML Comparison',
        'old' => '<p>Hello world! Welcome to PHP HTML Diff.</p>',
        'new' => '<p>Hello modern PHP! Welcome to PHP HTML Diff.</p>',
    ],
    'elements' => [
        'label' => 'Added & Removed Elements',
        'old' => "<ul>\n  <li>Item One</li>\n  <li>Removed Item</li>\n  <li>Item Three</li>\n</ul>",
        'new' => "<ul>\n  <li>Item One</li>\n  <li>Item Three</li>\n  <li>Added Item</li>\n</ul>",
    ],
    'attributes' => [
        'label' => 'Modified HTML Attributes',
        'old' => '<p>Read our <a href="https://example.com/v1">legacy guide</a>.</p>',
        'new' => '<p>Read our <a href="https://example.com/v2" title="Version 2">legacy guide</a>.</p>',
    ],
    'nested' => [
        'label' => 'Nested HTML Structures',
        'old' => '<div class="card"><h3>Project Status</h3><ul><li>Phase: <span>Alpha</span></li></ul></div>',
        'new' => '<div class="card"><h3>Project Status</h3><ul><li>Phase: <span><strong>Production</strong></span></li></ul></div>',
    ],
    'document' => [
        'label' => 'Real-World Document Comparison',
        'old' => "<article>\n  <h2>Release Notes v1.0</h2>\n  <p>Initial release providing basic HTML comparison.</p>\n  <ul>\n    <li>Supports PHP 5.3+</li>\n  </ul>\n</article>",
        'new' => "<article>\n  <h2>Release Notes v2.0</h2>\n  <p>Modernised release with PSR-4 architecture, strict typing, and bug fixes.</p>\n  <ul>\n    <li>Supports PHP 8.2+</li>\n    <li>Full PHPUnit &amp; PHPStan coverage</li>\n  </ul>\n</article>",
    ],
    'tables' => [
        'label' => 'Table Rows & Cells',
        'old' => <<<'HTML'
<table>
  <thead><tr><th>SKU</th><th>Product</th><th>Price</th></tr></thead>
  <tbody>
    <tr><td>A-100</td><td>Espresso beans</td><td>€12</td></tr>
    <tr><td>A-200</td><td>Milk frother</td><td>€35</td></tr>
    <tr><td>A-300</td><td>Ceramic cup set</td><td>€24</td></tr>
  </tbody>
</table>
HTML,
        'new' => <<<'HTML'
<table>
  <thead><tr><th>SKU</th><th>Product</th><th>Price</th></tr></thead>
  <tbody>
    <tr><td>A-100</td><td>Espresso beans (1 kg)</td><td>€14</td></tr>
    <tr><td>A-300</td><td>Ceramic cup set</td><td>€24</td></tr>
    <tr><td>A-400</td><td>Pour-over kettle</td><td>€49</td></tr>
  </tbody>
</table>
HTML,
    ],
    'images' => [
        'label' => 'Images & Tag Changes',
        'old' => '<p>Team logo: <img src="data:image/svg+xml,%3Csvg xmlns=%22http://www.w3.org/2000/svg%22 width=%2248%22 height=%2248%22%3E%3Crect width=%2248%22 height=%2248%22 rx=%228%22 fill=%22%23ef4444%22/%3E%3C/svg%3E" alt="Logo" width="48" height="48"></p>' . "\n" . '<p>Quarterly results</p>',
        'new' => '<p>Team logo: <img src="data:image/svg+xml,%3Csvg xmlns=%22http://www.w3.org/2000/svg%22 width=%2248%22 height=%2248%22%3E%3Ccircle cx=%2224%22 cy=%2224%22 r=%2224%22 fill=%22%232563eb%22/%3E%3C/svg%3E" alt="New logo" width="48" height="48"></p>' . "\n" . '<h2>Quarterly results</h2>',
    ],
    'moves' => [
        'label' => 'Moved Content',
        'detectMoves' => true,
        'old' => <<<'HTML'
<h3>Meeting agenda</h3>
<p>Review the quarterly budget and approve spending.</p>
<p>Welcome and introductions from the team lead.</p>
<p>Discuss the new office layout proposal.</p>
<p>Any other business and closing remarks.</p>
HTML,
        'new' => <<<'HTML'
<h3>Meeting agenda</h3>
<p>Welcome and introductions from the team lead.</p>
<p>Review the quarterly budget and approve spending.</p>
<p>Discuss the new office layout proposal.</p>
<p>Any other business and closing remarks.</p>
HTML,
    ],
    'edge' => [
        'label' => 'Edge Cases, Entities & Unicode',
        'old' => '<p>Café &amp; Bakery — €10 <br/> Status: Open 🚀</p>',
        'new' => '<p>Café &amp; Bistro — €12 <br/> Status: Open 🎉</p>',
    ],
];

// Set by build-static.php to render the presets as plain HTML pages (e.g. for GitHub Pages).
$staticSite = defined('HTMLDIFF_STATIC_SITE');
$presetUrl = static fn (string $key): string => $staticSite
    ? ($key === 'showcase' ? 'index.html' : $key . '.html')
    : '?preset=' . $key;

$selectedPreset = isset($_GET['preset']) && is_string($_GET['preset']) && isset($presets[$_GET['preset']])
    ? $_GET['preset']
    : 'showcase';

$oldHtml = $presets[$selectedPreset]['old'];
$newHtml = $presets[$selectedPreset]['new'];
$detectMoves = $presets[$selectedPreset]['detectMoves'] ?? false;

if (($_SERVER['REQUEST_METHOD'] ?? 'CLI') === 'POST') {
    $oldHtml = isset($_POST['old_html']) && is_string($_POST['old_html']) ? $_POST['old_html'] : '';
    $newHtml = isset($_POST['new_html']) && is_string($_POST['new_html']) ? $_POST['new_html'] : '';
    $detectMoves = isset($_POST['detect_moves']);
}

$diff = new HtmlDiff($oldHtml, $newHtml, (new HtmlDiffConfig())->withDetectMoves($detectMoves));
$diffResult = $diff->build();

if (PHP_SAPI === 'cli' && !$staticSite) {
    echo "=== Old HTML ===\n{$diff->getOldHtml()}\n\n";
    echo "=== New HTML ===\n{$diff->getNewHtml()}\n\n";
    echo "=== Compared HTML ===\n{$diffResult}\n";
    exit(0);
}

$escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $staticSite ? 'PHP HTML Diff — Examples' : 'PHP HTML Diff — Interactive Playground' ?></title>
    <style>
        :root {
            --bg: #f8fafc;
            --surface: #ffffff;
            --border: #e2e8f0;
            --text: #0f172a;
            --muted: #64748b;
            --accent: #2563eb;
            --accent-hover: #1d4ed8;
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            padding: 2rem 1.5rem;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            background: var(--bg);
            color: var(--text);
            line-height: 1.5;
        }
        .container { max-width: 1200px; margin: 0 auto; }
        header {
            display: flex;
            flex-wrap: wrap;
            justify-content: space-between;
            align-items: center;
            gap: 1rem;
            margin-bottom: 1.5rem;
        }
        h1 { margin: 0; font-size: 1.6rem; }
        .subtitle { color: var(--muted); font-size: 0.95rem; margin: 0.25rem 0 0; }
        .presets {
            display: flex;
            flex-wrap: wrap;
            gap: 0.5rem;
            margin-bottom: 1.25rem;
        }
        .preset-link {
            padding: 0.4rem 0.75rem;
            border-radius: 6px;
            border: 1px solid var(--border);
            background: var(--surface);
            color: var(--text);
            text-decoration: none;
            font-size: 0.85rem;
        }
        .preset-link.active {
            background: var(--accent);
            border-color: var(--accent);
            color: #fff;
        }
        .grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(320px, 1fr));
            gap: 1rem;
            margin-bottom: 1rem;
        }
        .card {
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 10px;
            padding: 1rem;
        }
        .card h2 {
            margin: 0 0 0.75rem;
            font-size: 1rem;
            color: var(--muted);
            text-transform: uppercase;
            letter-spacing: 0.04em;
        }
        textarea {
            width: 100%;
            min-height: 220px;
            padding: 0.75rem;
            border: 1px solid var(--border);
            border-radius: 6px;
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
            font-size: 0.85rem;
            resize: vertical;
        }
        .actions {
            display: flex;
            justify-content: flex-end;
            align-items: center;
            gap: 1rem;
            margin-bottom: 1.5rem;
        }
        button {
            padding: 0.65rem 1.4rem;
            border: none;
            border-radius: 8px;
            background: var(--accent);
            color: #fff;
            font-weight: 600;
            font-size: 0.95rem;
            cursor: pointer;
        }
        button:hover { background: var(--accent-hover); }
        .legend {
            display: flex;
            flex-wrap: wrap;
            gap: 1rem;
            font-size: 0.85rem;
            margin-bottom: 0.75rem;
        }
        .diff-preview {
            padding: 1rem;
            border: 1px dashed var(--border);
            border-radius: 6px;
            overflow-x: auto;
        }
        .raw-output {
            background: #0f172a;
            color: #e2e8f0;
            padding: 1rem;
            border-radius: 6px;
            overflow-x: auto;
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
            font-size: 0.82rem;
            white-space: pre-wrap;
            word-break: break-word;
        }
        /* Diff Highlighting Styles */
        ins.diffins { background-color: #dcfce7; color: #166534; text-decoration: none; padding: 1px 2px; border-radius: 3px; }
        del.diffdel { background-color: #fee2e2; color: #991b1b; text-decoration: line-through; padding: 1px 2px; border-radius: 3px; }
        ins.diffmod { background-color: #fef9c3; color: #854d0e; text-decoration: none; padding: 1px 2px; border-radius: 3px; }
        del.diffmod { background-color: #fee2e2; color: #991b1b; text-decoration: line-through; padding: 1px 2px; border-radius: 3px; }
        ins.mod { text-decoration: none; border-bottom: 2px dotted #ca8a04; }
        .diffmod { outline: 1px dashed #eab308; }
        tr.diffins > td, tr.diffins > th { background-color: #f0fdf4; }
        tr.diffdel > td, tr.diffdel > th { background-color: #fef2f2; }
        table.diffins { outline: 2px solid #86efac; }
        table.diffdel { outline: 2px solid #fca5a5; }
        ins img { outline: 3px solid #22c55e; outline-offset: 2px; }
        del img { outline: 3px solid #ef4444; outline-offset: 2px; opacity: 0.5; }
        .legend-row { padding: 1px 6px; border-radius: 3px; }
        .static-note {
            background: #eff6ff;
            border: 1px solid #bfdbfe;
            border-radius: 8px;
            padding: 0.75rem 1rem;
            font-size: 0.9rem;
            margin: 0 0 1.25rem;
        }
        .static-note code { background: #dbeafe; padding: 1px 4px; border-radius: 4px; }
        .toggle { display: inline-flex; align-items: center; gap: 0.4rem; font-size: 0.9rem; color: var(--muted); cursor: pointer; }
        /* Both halves of a move share data-move="N": tint them purple and show N. */
        .diffmove { background-color: #ede9fe; color: #5b21b6; box-shadow: inset 0 -2px #8b5cf6; }
        .diffmove::after {
            content: attr(data-move);
            font-size: 0.65em;
            font-weight: 700;
            vertical-align: super;
            margin-left: 2px;
            color: #7c3aed;
        }
        .legend-row.diffins { background-color: #f0fdf4; border: 1px solid #86efac; }
        .legend-row.diffdel { background-color: #fef2f2; border: 1px solid #fca5a5; }
        table { border-collapse: collapse; margin: 0.5rem 0; }
        td, th { border: 1px solid var(--border); padding: 0.4rem 0.6rem; }
    </style>
</head>
<body>
<div class="container">
    <header>
        <div>
            <h1><?= $staticSite ? 'PHP HTML Diff Examples' : 'PHP HTML Diff Playground' ?></h1>
            <p class="subtitle">Compare two HTML snippets and inspect both the rendered diff and raw output.</p>
        </div>
    </header>

    <?php if ($staticSite): ?>
        <p class="static-note">
            This is a static preview of the bundled examples, rendered with the latest release of
            <a href="https://github.com/rashid2538/php-htmldiff">rashid2538/php-htmldiff</a>.
            To compare your own HTML, install it with <code>composer require rashid2538/php-htmldiff</code>
            or clone the repository and run <code>php -S localhost:8080 -t demo</code>.
        </p>
    <?php endif; ?>

    <nav class="presets" aria-label="Example Presets">
        <?php foreach ($presets as $key => $preset): ?>
            <a class="preset-link <?= $key === $selectedPreset ? 'active' : '' ?>" href="<?= $escape($presetUrl($key)) ?>">
                <?= $escape($preset['label']) ?>
            </a>
        <?php endforeach; ?>
    </nav>

    <form <?= $staticSite ? '' : 'method="post" action="' . $escape($presetUrl($selectedPreset)) . '"' ?>>
        <div class="grid">
            <div class="card">
                <h2>Original HTML</h2>
                <textarea name="old_html" aria-label="Original HTML" <?= $staticSite ? 'readonly' : '' ?>><?= $escape($oldHtml) ?></textarea>
            </div>
            <div class="card">
                <h2>Modified HTML</h2>
                <textarea name="new_html" aria-label="Modified HTML" <?= $staticSite ? 'readonly' : '' ?>><?= $escape($newHtml) ?></textarea>
            </div>
        </div>
        <div class="actions">
            <label class="toggle">
                <input type="checkbox" name="detect_moves" value="1" <?= $detectMoves ? 'checked' : '' ?> <?= $staticSite ? 'disabled' : '' ?>>
                Detect moved content
            </label>
            <?php if (!$staticSite): ?>
                <button type="submit">Compare HTML</button>
            <?php endif; ?>
        </div>
    </form>

    <div class="grid">
        <div class="card">
            <h2>Rendered Diff Preview</h2>
            <div class="legend">
                <span><ins class="diffins">Added</ins></span>
                <span><del class="diffdel">Deleted</del></span>
                <span><del class="diffmod">Replaced</del> <ins class="diffmod">Updated</ins></span>
                <span class="legend-row diffins">Table row added</span>
                <span class="legend-row diffdel">Table row removed</span>
                <?php if ($detectMoves): ?>
                    <span><del class="diffdel diffmove" data-move="1">Moved from</del> <ins class="diffins diffmove" data-move="1">Moved to</ins></span>
                <?php endif; ?>
            </div>
            <div class="diff-preview">
                <?= $diffResult ?>
            </div>
        </div>
        <div class="card">
            <h2>Generated HTML Output</h2>
            <pre class="raw-output"><code><?= $escape($diffResult) ?></code></pre>
        </div>
    </div>
</div>
</body>
</html>
