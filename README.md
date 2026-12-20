<div align="center">

# `php-htmldiff`

**A modern, zero-dependency PHP 8.2+ library for comparing HTML documents and highlighting differences with semantic markup.**

[![PHP Version](https://img.shields.io/badge/PHP-%5E8.2-777BB4?style=for-the-badge&logo=php&logoColor=white)](https://www.php.net/)
[![License](https://img.shields.io/badge/License-GPL--2.0--or--later-blue?style=for-the-badge)](LICENSE)
[![PHPStan](https://img.shields.io/badge/PHPStan-level%20max-brightgreen?style=for-the-badge)](phpstan.neon.dist)
[![Code Style](https://img.shields.io/badge/Code%20Style-PSR--12-orange?style=for-the-badge)](.php-cs-fixer.dist.php)
[![Dependencies](https://img.shields.io/badge/Dependencies-0-success?style=for-the-badge)](composer.json)

</div>

---

## Overview

`php-htmldiff` compares two HTML documents or snippets at the word and tag level, producing clean, valid semantic HTML (`<ins>`, `<del>`, and `class="diffmod"`) without breaking your DOM structure.

Originally ported from the Ruby [htmldiff](https://github.com/myobie/htmldiff) and C# [htmldiff.net](https://github.com/Rohland/htmldiff.net) implementations, v2.0 brings a modern PSR-4 architecture, strict typing, immutable configuration, and hardened HTML5 tokenization.

### How It Works

```mermaid
flowchart LR
    A["Old & New HTML"] --> B["HtmlTokenizer<br/>(Words, Tags, Entities,<br/>Comments, Script/Style)"]
    B --> C["Matcher<br/>(Iterative LCS +<br/>Binary Search)"]
    C --> D["OperationBuilder<br/>(Equal / Insert /<br/>Delete / Replace)"]
    D --> E["HtmlDiffRenderer<br/>(Balanced ins/del<br/>& diffmod)"]
    E --> F["Semantic Diff HTML<br/>+ DiffStats"]
```

---

## Key Features

| Feature | Description |
| :--- | :--- |
| **Tag- & Word-Aware Diffing** | Compares text content and HTML structure without splitting tags or entities in half. |
| **HTML5 & Raw-Text Safe** | Treats comments (`<!-- ... -->`), `<script>`, `<style>`, `<textarea>`, and void tags (`<br>`, `<img>`, `<hr>`) safely. |
| **Multibyte & UTF-8 Ready** | Full support for accented characters, CJK scripts, emojis, and HTML entities (`&amp;`, `&#169;`). |
| **Zero Runtime Dependencies** | Built exclusively on standard PHP 8.2+ features. |
| **Table-Aware Diffing** | Tables are compared row by row: added/removed rows are marked as whole rows (`<tr class="diffins">` / `<tr class="diffdel">`), edited rows are diffed cell by cell, and added/removed columns are marked in every row (`<td class="diffins">` / `<td class="diffdel">`), including nested tables. |
| **Immutable Configuration** | Customize CSS classes, encoding, and `<body>` extraction via `HtmlDiffConfig`. |
| **Diff Statistics** | Inspect `hasDifferences()` and `getStats()` (`DiffStats`) without parsing the output HTML. |
| **Backward Compatible** | Preserves the legacy global `\HtmlDiff` class and method signatures for seamless upgrades. |

---

## Requirements & Installation

- **PHP:** `8.2` or higher
- **Composer:** `2.x`

```bash
composer require rashid2538/php-htmldiff
```

---

## Quick Start

```php
<?php

declare(strict_types=1);

require 'vendor/autoload.php';

use Suhlma\HtmlDiff\HtmlDiff;

$oldHtml = '<p>Hello world! This is <b>old</b> text.</p>';
$newHtml = '<p>Hello modern PHP! This is <strong>new</strong> text.</p>';

$diff = HtmlDiff::create($oldHtml, $newHtml);
echo $diff->build();
```

### Example Input & Output

| Original HTML | Modified HTML | Generated Diff HTML |
| :--- | :--- | :--- |
| `<p>Hello world</p>` | `<p>Hello PHP</p>` | `<p>Hello <del class="diffmod">world</del><ins class="diffmod">PHP</ins></p>` |
| `<p>Hello world</p>` | `<p>Hello beautiful world</p>` | `<p>Hello <ins class="diffins">beautiful </ins>world</p>` |
| `<p>Hello beautiful world</p>` | `<p>Hello world</p>` | `<p>Hello <del class="diffdel">beautiful </del>world</p>` |
| `<p>Line 1</p>` | `<p>Line 1</p><br/><p>Line 2</p>` | `<p>Line 1</p><br class="diffmod"/><p><ins class="diffins">Line 2</ins></p>` |

---

## API Reference

### `Suhlma\HtmlDiff\HtmlDiff`

Implements `Suhlma\HtmlDiff\HtmlDiffInterface`.

| Method | Return Type | Description |
| :--- | :--- | :--- |
| `__construct(string $oldText, string $newText, string\|HtmlDiffConfig $encodingOrConfig = 'UTF-8')` | — | Creates a new diff instance with optional encoding or config. |
| `HtmlDiff::create(string $oldText, string $newText, string\|HtmlDiffConfig $encodingOrConfig = 'UTF-8')` | `self` | Static factory for fluent usage. |
| `build()` | `string` | Computes, caches, and returns the diff HTML. |
| `getOldHtml()` | `string` | Returns the normalized old HTML (trimmed / body-extracted). |
| `getNewHtml()` | `string` | Returns the normalized new HTML (trimmed / body-extracted). |
| `getDifference()` | `string` | Returns the last computed diff HTML from `build()`. |
| `hasDifferences()` | `bool` | Returns `true` if any insertions, deletions, or replacements occurred. |
| `getStats()` | `DiffStats` | Returns operation counts (`insertions`, `deletions`, `replacements`, `equalBlocks`). |

### Diff Statistics Example

```php
$diff = HtmlDiff::create('<p>Hello world</p>', '<p>Hello modern PHP</p>');
$html = $diff->build();

if ($diff->hasDifferences()) {
    $stats = $diff->getStats();
    // $stats->insertions, $stats->deletions, $stats->replacements, $stats->equalBlocks
}
```

---

## Configuration (`HtmlDiffConfig`)

`HtmlDiffConfig` is a `readonly` value object with fluent `with*()` helpers. Passing an empty or unsupported encoding throws `Suhlma\HtmlDiff\Exception\InvalidEncodingException`.

| Option | Type | Default | Description |
| :--- | :--- | :--- | :--- |
| `encoding` | `string` | `'UTF-8'` | Character encoding used during tokenization. |
| `extractBody` | `bool` | `true` | Extracts inner `<body>...</body>` content when present. |
| `insertClass` | `string` | `'diffins'` | CSS class applied to `<ins>` for inserted content. |
| `deleteClass` | `string` | `'diffdel'` | CSS class applied to `<del>` for deleted content. |
| `modifyClass` | `string` | `'diffmod'` | CSS class applied to `<ins>`/`<del>` and modified tags. |
| `modTagClass` | `string` | `'mod'` | CSS class applied to wrapper `<ins>` around inline formatting changes. |
| `highlightAttributeChanges` | `bool` | `false` | Adds `modifyClass` to matched tags whose attributes changed. |
| `ignoreWhitespaceDifferences` | `bool` | `false` | Treats differing whitespace runs as equal during matching. |
| `repeatingWordsAccuracy` | `float` | `0.0` | Filters tokens occurring more than `count * accuracy` (`0.0` = disabled). |
| `blockExpressions` | `list<string>` | `[]` | PCRE regexes kept as atomic tokens (e.g. prices, dates). |
| `mergeThreshold` | `int` | `0` | Merges nearby changes separated by `<= N` non-tag tokens (`0` = disabled). |
| `normalizeNbsp` | `bool` | `false` | Joins `&nbsp;` / `&#160;` entities with adjacent whitespace. |
| `detectMoves` | `bool` | `false` | Links text deleted in one place and inserted unchanged elsewhere (3+ words): both sides get `moveClass` and a shared `data-move` id. Enable with `withDetectMoves()`. |
| `moveClass` | `string` | `'diffmove'` | CSS class added to both sides of a detected move. |

```php
use Suhlma\HtmlDiff\HtmlDiff;
use Suhlma\HtmlDiff\HtmlDiffConfig;

$config = (new HtmlDiffConfig())
    ->withEncoding('UTF-8')
    ->withExtractBody(false)
    ->withCssClasses(
        insertClass: 'added',
        deleteClass: 'removed',
        modifyClass: 'changed',
    );

echo HtmlDiff::create($oldHtml, $newHtml, $config)->build();
```

---

## Styling the Diff Output

The generated markup uses semantic tags and classes that you can style directly with CSS:

| Selector | Meaning |
| :--- | :--- |
| `ins.diffins` | Newly inserted text |
| `del.diffdel` | Deleted text |
| `del.diffmod` / `ins.diffmod` | Replaced text (old → new) |
| `ins.mod` | Text whose inline formatting tag changed |
| `.diffmod` | HTML element whose structure or surrounding content changed |
| `tr.diffins` / `tr.diffdel`, `td.diffins` / `td.diffdel` | Table row or column added / removed |
| `.diffmove[data-move="N"]` | Both sides of moved content (with `detectMoves`), linked by `N` |

```css
ins.diffins {
    background-color: #dcfce7;
    color: #166534;
    text-decoration: none;
    padding: 1px 2px;
    border-radius: 3px;
}

del.diffdel,
del.diffmod {
    background-color: #fee2e2;
    color: #991b1b;
    text-decoration: line-through;
    padding: 1px 2px;
    border-radius: 3px;
}

ins.diffmod {
    background-color: #fef9c3;
    color: #854d0e;
    text-decoration: none;
    padding: 1px 2px;
    border-radius: 3px;
}

ins.mod {
    text-decoration: none;
    border-bottom: 2px dotted #ca8a04;
}
```

---

## Backward Compatibility

| Legacy (`1.x` — Deprecated) | Modern (`2.0` — Recommended) |
| :--- | :--- |
| `\HtmlDiff` | `Suhlma\HtmlDiff\HtmlDiff` |
| `\HtmlDiff_Match` | `Suhlma\HtmlDiff\MatchBlock` |
| `\HtmlDiff_Operation` | `Suhlma\HtmlDiff\Operation` |

Existing `1.x` code continues to work without changes:

```php
$diff = new \HtmlDiff($oldHtml, $newHtml, 'UTF-8');
echo $diff->build();
```

See [UPGRADING.md](UPGRADING.md) for full migration details and [CHANGELOG.md](CHANGELOG.md) for release notes.

---

## Interactive Demo & CLI Examples

Launch the interactive browser playground:

```bash
php -S localhost:8080 -t demo
```

Or run the CLI example gallery:

```bash
php demo/examples.php
```

---

## Development & Quality Assurance

| Command | Purpose |
| :--- | :--- |
| `composer test` | Run the PHPUnit 11 unit & integration test suite |
| `composer analyse` | Run PHPStan static analysis at level `max` |
| `composer cs-check` | Verify PSR-12 coding style with PHP-CS-Fixer |
| `composer cs-fix` | Automatically fix coding style issues |
| `composer qa` | Run `cs-check`, `analyse`, and `test` together |
| `composer validate --strict` | Strictly validate `composer.json` |

---

## Contributing & License

Contributions are welcome! Please read [AGENTS.md](AGENTS.md) for repository conventions and ensure `composer qa` passes before opening a pull request.

`php-htmldiff` is licensed under the [GNU General Public License v2.0 or later](LICENSE).
