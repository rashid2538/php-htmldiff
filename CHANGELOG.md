# Changelog

All notable changes to `rashid2538/php-htmldiff` are documented in this file.

## [2.4.1] - 2026-12-20

### Fixed
- The no-Composer fallback loader in `HtmlDiff.php` did not load `src/Renderer/TableDiffer.php` (added in 2.2.0), so every diff failed with a class-not-found error when the library was used without Composer. A test now checks that every file in `src/` is in that loader.

## [2.4.0] - 2026-12-20

### Added
- `HtmlDiffConfig::$detectMoves` (`withDetectMoves()`, off by default) links content that was deleted in one place and inserted unchanged in another (at least 3 words, compared by letters and digits): both sides keep their normal `<del>`/`<ins>` classes plus `HtmlDiffConfig::$moveClass` (`diffmove`, also settable via `withCssClasses(moveClass: ...)`) and a shared `data-move="N"` id. Works for pure insertions/deletions and for either side of a replacement.
- `Operation::$oldMoveId` / `Operation::$newMoveId` (optional, default `null`).

## [2.3.0] - 2026-12-20

### Added
- Column-aware table diffing: when paired rows have different column counts, columns are aligned once per table (cell similarity summed over all affected rows), so an added or removed column renders as `<td class="diffins">` / `<td class="diffdel">` in every row, while the remaining cells are still diffed cell by cell. Previously such rows fell back to a general diff of the whole row.

## [2.2.0] - 2026-12-20

### Added
- Table-aware diffing: complete `<table>` elements are matched as units and diffed by `TableDiffer`. Rows are aligned by text similarity; added/removed rows render as `<tr class="diffins">` / `<tr class="diffdel">` with their cell text wrapped in `<ins>` / `<del>`, edited rows are diffed cell by cell (recursively, so nested tables work), and wholly added/removed tables get `class="diffins"` / `class="diffdel"`. Rows whose column count changed fall back to the general diff of the row.

### Changed
- `Matcher` breaks ties between equally long matches in favour of the one containing more text, so pure-markup runs like `</li><li>` no longer anchor the diff. Wrapping existing text in a new link now keeps the text matched (Issue #7).
- Pure insertions/deletions slide to a position where their tags balance: deleting a list item renders as `<li class="diffmod"><del>Two</del></li>` instead of being reported as two modified items.
- A changed `<img src>` is now a content change, rendered as `<del><img old></del><ins><img new></ins>`; inserted/deleted images are wrapped in `<ins>`/`<del>` instead of only receiving `class="diffmod"`. Other attribute changes on images stay silent.

### Fixed
- Removing a table row (or any change whose deleted span crosses element boundaries) no longer splices old structure into the output (e.g. a `<tr>` inside a `<td>`); unbalanced deleted tags are dropped and only their text is marked deleted.
- `<ins class="mod">` wrappers no longer misnest with new-side tags (e.g. `<p>` → `<h2>` produced `<ins class="mod"><h2>…</ins></h2>`).
- Deleted runs of consecutive special-case tags (e.g. `</b></p>`) no longer leave orphan closing tags.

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
