# AGENTS.md

Guidance for AI coding agents working in `rashid2538/php-htmldiff`.

## Project Overview

`php-htmldiff` is a lightweight PHP 8.2+ Composer library (zero runtime dependencies) for comparing two HTML documents or snippets and highlighting differences with semantic HTML (`<ins>`, `<del>`, and `class="diffmod"`).

## Repository Layout

- `src/` — PSR-4 library source (`Suhlma\HtmlDiff\`):
  - `HtmlDiff.php` — Main entry point (`HtmlDiffInterface`, `HtmlDiff::create()`).
  - `HtmlDiffConfig.php` — Readonly configuration value object (encoding, `extractBody`, CSS classes, special-case tag patterns).
  - `HtmlDiffInterface.php` — Public library interface.
  - `DiffAction.php` — `enum` (`Equal`, `Delete`, `Insert`, `Replace`).
  - `MatchBlock.php`, `Operation.php` — Immutable `readonly` value objects.
  - `Tokenizer/HtmlTokenizer.php` — UTF-8-safe word, entity, whitespace, and tag tokenizer + tag helpers.
  - `Diff/Matcher.php` — Longest-matching-block finder (normalizes tag attributes during matching).
  - `Diff/OperationBuilder.php` — Converts `MatchBlock[]` into `Operation[]`.
  - `Renderer/HtmlDiffRenderer.php` — Renders operations into diff HTML with balanced `<ins class="mod">` tags and valid self-closing tag class injection.
- `HtmlDiff.php` — Legacy global-namespace wrapper (`\HtmlDiff`, `\HtmlDiff_Match`, `\HtmlDiff_Operation`) for backward compatibility.
- `tests/` — PHPUnit 11 test suite (`tests/Unit/`, `tests/Integration/`).
- `demo/` — Interactive browser playground (`demo/index.php`) and CLI examples (`demo/examples.php`).

## Backward Compatibility Rules

1. **Preserve global `\HtmlDiff`** in root `HtmlDiff.php` (including `getOldHtml()`, `getNewHtml()`, `getDifference()`, `build()`, and the constructor signature `($oldText, $newText, $encoding = 'UTF-8')`).
2. **Preserve `Suhlma\HtmlDiff\HtmlDiffInterface`** method signatures and expected diff markup semantics.
3. Keep `HtmlDiffConfig` defaults aligned with the original diff classes (`diffins`, `diffdel`, `diffmod`, `mod`, `extractBody: true`).
4. Do not add runtime dependencies to `composer.json` unless strictly necessary.

## Coding Standards

- PHP **8.2+** with `declare(strict_types=1);` in every PHP file.
- **PSR-4** autoloading (`Suhlma\HtmlDiff\` → `src/`, `Suhlma\HtmlDiff\Tests\` → `tests/`).
- **PSR-12** formatting enforced via `.php-cs-fixer.dist.php`.
- **PHPStan level `max`** enforced via `phpstan.neon.dist` across `src/` and `tests/`.
- Keep functions focused, avoid dead code, and add regression tests for any bug fixes or edge cases.

## Verification Commands

Run these checks before finishing any change:

```bash
composer validate --strict
composer cs-check
composer analyse
composer test
```

> Note: In sandboxed environments where PHPStan parallel TCP workers are blocked, run `vendor/bin/phpstan analyse --debug` instead of `composer analyse`.

To test the demos:

```bash
php demo/examples.php
php -S localhost:8080 -t demo
```
