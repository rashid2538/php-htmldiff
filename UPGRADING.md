# Upgrading to 2.4

No breaking changes. Move detection is opt-in via `HtmlDiffConfig::withDetectMoves()`; output is unchanged unless you enable it. If you construct `HtmlDiffConfig` positionally, the new `detectMoves` and `moveClass` parameters come last.

# Upgrading to 2.3

No API changes. When a table's column count changes, added/removed columns are now marked per cell (`<td class="diffins">` / `<td class="diffdel">`) instead of the row being diffed as a whole.

# Upgrading to 2.2

2.2 has no API changes, but the diff **markup** changes in some cases. Update any assertions or CSS that depend on the exact output:

- **Tables** are diffed row by row: added/removed rows are `<tr class="diffins">` / `<tr class="diffdel">`, and wholly added/removed tables get `class="diffins"` / `class="diffdel"` on the `<table>`.
- **Images:** a changed `src` renders as `<del><img old></del><ins><img new></ins>`; inserted/deleted images are wrapped in `<ins>` / `<del>` instead of only getting `class="diffmod"`.
- **Tag-type changes** (e.g. `<p>` → `<h2>`) render as the new tag with `class="diffmod"`, without an `<ins class="mod">` wrapper.
- **Deleted text across element boundaries** is shown as plain deleted text (tags dropped, joined with spaces) so the output always stays well-nested.

# Upgrading to 2.0

## Minimum PHP Version

`rashid2538/php-htmldiff` 2.0 requires **PHP 8.2 or higher** (previously PHP 5.3+).

## Namespace Migration

The library now uses PSR-4 autoloading under `Suhlma\HtmlDiff\`.

### Before (1.x)

```php
$diff = new \HtmlDiff($oldHtml, $newHtml, 'UTF-8');
echo $diff->build();
```

### After (2.0 — Recommended)

```php
use Suhlma\HtmlDiff\HtmlDiff;

$diff = new HtmlDiff($oldHtml, $newHtml);
echo $diff->build();
```

Or with configuration:

```php
use Suhlma\HtmlDiff\HtmlDiff;
use Suhlma\HtmlDiff\HtmlDiffConfig;

$config = (new HtmlDiffConfig())
    ->withExtractBody(false)
    ->withCssClasses(insertClass: 'added', deleteClass: 'removed');

echo HtmlDiff::create($oldHtml, $newHtml, $config)->build();
```

## Backward Compatibility

The global `\HtmlDiff`, `\HtmlDiff_Match`, and `\HtmlDiff_Operation` classes remain available in `HtmlDiff.php` (deprecated) so existing `1.x` integrations continue working without immediate code changes.
