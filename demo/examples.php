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

$examples = [
    '1. Basic HTML Comparison' => [
        '<p>Hello world!</p>',
        '<p>Hello modern PHP!</p>',
    ],
    '2. Added and Removed HTML Elements' => [
        '<ul><li>First item</li><li>Removed item</li><li>Third item</li></ul>',
        '<ul><li>First item</li><li>Third item</li><li>Added item</li></ul>',
    ],
    '3. Modified Text Content' => [
        '<p>The quick brown fox jumps over the lazy dog.</p>',
        '<p>The fast brown fox leaps over the sleepy dog.</p>',
    ],
    '4. Modified HTML Attributes' => [
        '<p>Visit <a href="https://example.com/old">our documentation</a> for details.</p>',
        '<p>Visit <a href="https://example.com/new" title="Updated docs">our documentation</a> for details.</p>',
    ],
    '5. Nested HTML Structures' => [
        '<div class="card"><h3>Summary</h3><ul><li>Status: <span>Draft</span></li></ul></div>',
        '<div class="card"><h3>Summary</h3><ul><li>Status: <span><strong>Published</strong></span></li></ul></div>',
    ],
    '6. Multiple Simultaneous Changes' => [
        '<p><i>This is</i> some sample text to <strong>demonstrate</strong> the capability of the <strong>HTML diff tool</strong>.</p>',
        '<p>This is some sample <strong>text to</strong> demonstrate the awesome capabilities of the <strong>HTML <u>diff</u> tool</strong>.</p>',
    ],
    '7. Real-World HTML Document Comparison' => [
        '<article><h2>v1.0 Release Notes</h2><p>Initial release with basic diff support.</p><ul><li>PHP 5.3 support</li></ul></article>',
        '<article><h2>v2.0 Release Notes</h2><p>Modernised release with PSR-4 architecture and strict typing.</p><ul><li>PHP 8.2+ support</li><li>PHPStan level max verified</li></ul></article>',
    ],
    '8. Edge Cases and Special Characters' => [
        '<p>Café &amp; Bakery — Price: €10 <br/> Status: Open 🚀</p>',
        '<p>Café &amp; Bistro — Price: €12 <br/> Status: Open 🎉</p>',
    ],
    '9. Table Rows (added, removed, edited cells)' => [
        '<table><tr><td>A-100</td><td>Espresso beans</td><td>€12</td></tr><tr><td>A-200</td><td>Milk frother</td><td>€35</td></tr><tr><td>A-300</td><td>Cup set</td><td>€24</td></tr></table>',
        '<table><tr><td>A-100</td><td>Espresso beans</td><td>€14</td></tr><tr><td>A-300</td><td>Cup set</td><td>€24</td></tr><tr><td>A-400</td><td>Pour-over kettle</td><td>€49</td></tr></table>',
    ],
    '10. Changed Image Source' => [
        '<p>Logo: <img src="logo-v1.png" alt="Logo"></p>',
        '<p>Logo: <img src="logo-v2.png" alt="Logo"></p>',
    ],
    '11. Changed Tag Type' => [
        '<p>Quarterly results</p>',
        '<h2>Quarterly results</h2>',
    ],
];

foreach ($examples as $title => [$old, $new]) {
    echo "=== {$title} ===\n";
    echo 'Diff: ' . HtmlDiff::create($old, $new)->build() . "\n\n";
}

echo "=== Custom Configuration Example ===\n";
$config = new HtmlDiffConfig(
    insertClass: 'added',
    deleteClass: 'removed',
    modifyClass: 'changed',
);
echo 'Diff: ' . HtmlDiff::create('<p>Old value</p>', '<p>New value</p>', $config)->build() . "\n";
