# Changelog

All notable changes to `rashid2538/php-htmldiff` are documented in this file.

## [2.1.0] - 2026-12-10

### Added
- `HtmlDiffConfig::$ignoreWhitespaceDifferences` (`withIgnoreWhitespaceDifferences()`) to normalize whitespace differences during matching.
- `HtmlDiffConfig::$repeatingWordsAccuracy` (`withRepeatingWordsAccuracy()`) to filter ultra-high-frequency tokens in `Matcher` for large documents.
- `HtmlDiffConfig::$blockExpressions` (`withBlockExpressions()`) to tokenize regex-matched spans (dates, prices, SKUs) atomically.
- `HtmlDiffConfig::$mergeThreshold` (`withMergeThreshold()`) to coalesce nearby diff operations separated by small non-tag gaps.
- `HtmlDiffConfig::$normalizeNbsp` (`withNormalizeNbsp()`) to join `&nbsp;` / `&#160;` entities with adjacent whitespace.

## [2.0.1] - 2026-12-10

### Added
- `HtmlDiffConfig::$highlightAttributeChanges` (`withHighlightAttributeChanges()`) to optionally mark tags with changed attributes using `diffmod`.

### Fixed
- Fixed single-whitespace-only anchors fragmenting unrelated word replacements (Issue #15).
- Fixed orphan/premature deleted closing tags when text moves across tag boundaries (Issue #4).

## [2.0.0] - 2026-12-09

### Added
- PSR-4 architecture under `Suhlma\HtmlDiff\` (`src/`) requiring PHP 8.2+.
- `HtmlDiffInterface`, `HtmlDiff::create()`, `HtmlDiff::hasDifferences()`, `HtmlDiff::getStats()`, and `DiffStats`.
- Immutable `HtmlDiffConfig` with `withEncoding()`, `withExtractBody()`, and `withCssClasses()` helpers.
- `HtmlDiffException` and `InvalidEncodingException` for explicit encoding validation.
- `HtmlDiffRendererInterface` for extensible diff rendering.
- Iterative stack-based `Matcher` with binary-search position lookup for large documents.
- Atomic tokenization for HTML comments (`<!-- ... -->`), `<script>`, `<style>`, `<textarea>`, and HTML entities.
- PHPUnit 11 unit/integration test suite, PHPStan level `max`, PHP-CS-Fixer (PSR-12), and GitHub Actions CI.
- Modernised interactive browser playground (`demo/index.php`) and CLI examples (`demo/examples.php`).

### Fixed
- Fixed self-closing tag class injection (`<br/ class="diffmod">` -> `<br class="diffmod"/>`).
- Fixed dropped-word bug in `InsertTag` caused by `unset($words[0])` without re-indexing.
- Fixed empty-string token matching bug when comparing against empty inputs.
- Fixed unbalanced `<ins class="mod">` wrapper tags across operations.
- Fixed special-case `<b...>` pattern falsely matching `<br>` or `<blockquote>`.

### Deprecated
- Global `\HtmlDiff`, `\HtmlDiff_Match`, and `\HtmlDiff_Operation` classes in root `HtmlDiff.php` (preserved for backward compatibility).
