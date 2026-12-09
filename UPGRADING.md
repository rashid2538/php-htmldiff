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
