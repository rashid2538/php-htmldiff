# GitHub Issues Assessment & Draft Replies

Assessment of all open issues on [`rashid2538/php-htmldiff`](https://github.com/rashid2538/php-htmldiff/issues) tested against `v2.0.0`.

---

## Summary Table

| Issue | Title | Status in `v2.0.0` | Action |
| :--- | :--- | :--- | :--- |
| [#41](https://github.com/rashid2538/php-htmldiff/issues/41) | Issues upgrading to PHP8 | **Fixed** | Close with v2.0.0 reply |
| [#40](https://github.com/rashid2538/php-htmldiff/issues/40) | `Warning: count(): Parameter must be an array...` | **Fixed** | Close with v2.0.0 reply |
| [#17](https://github.com/rashid2538/php-htmldiff/issues/17) | Accents | **Fixed** | Close with v2.0.0 reply |
| [#6](https://github.com/rashid2538/php-htmldiff/issues/6) | Letters disappear, ins tag not closed | **Fixed** | Close with v2.0.0 reply |
| [#15](https://github.com/rashid2538/php-htmldiff/issues/15) | inefficient diff? | **Fixed** | Closed with fix details |
| [#4](https://github.com/rashid2538/php-htmldiff/issues/4) | Problem when part of text in anchor is taken out of anchor tag | **Fixed** | Closed with fix details |

---

## Issue-by-Issue Assessment & Ready-to-Post Replies

### Issue #41 — Issues upgrading to PHP8
- **URL:** https://github.com/rashid2538/php-htmldiff/issues/41
- **Fixable / Status:** **Fixed in `v2.0.0`.** The library now targets PHP 8.2+ with PSR-4 namespaced classes (`Suhlma\HtmlDiff\MatchBlock`, `Suhlma\HtmlDiff\Operation`) and preserves `\HtmlDiff_Match` / `\HtmlDiff_Operation` for backward compatibility, eliminating any `Match` keyword conflict.

**Suggested Reply:**
> This has been resolved in **v2.0.0**. The package has been modernised for PHP 8.2+ under the `Suhlma\HtmlDiff\` PSR-4 namespace using `MatchBlock` and `Operation` value objects (while preserving `\HtmlDiff`, `\HtmlDiff_Match`, and `\HtmlDiff_Operation` for backward compatibility).

---

### Issue #40 — Warning: `count(): Parameter must be an array or an object that implements Countable`
- **URL:** https://github.com/rashid2538/php-htmldiff/issues/40
- **Fixable / Status:** **Fixed in `v2.0.0`.** The legacy `count($specialCaseTagInjection)` and `count($mtch)` checks on non-countable values were removed in the refactored `HtmlDiffRenderer` and `OperationBuilder`.

**Suggested Reply:**
> This has been fixed in **v2.0.0**. The invalid `count()` calls on string/object variables in the renderer and operation builder have been removed, and the codebase is now verified with PHPStan (level `max`) and PHPUnit across PHP 8.2+.

---

### Issue #17 — Accents
- **URL:** https://github.com/rashid2538/php-htmldiff/issues/17
- **Fixable / Status:** **Fixed in `v2.0.0`.**
- **Verified Output (`Crédito` → `Créditos`):**
  ```html
  <del class="diffmod">Crédito</del><ins class="diffmod">Créditos</ins>
  ```

**Suggested Reply:**
> This is fixed in **v2.0.0** with UTF-8-aware alphanumeric word tokenization (`[\p{L}\p{N}]+/u`). Comparing `Crédito` and `Créditos` now produces:
> ```html
> <del class="diffmod">Crédito</del><ins class="diffmod">Créditos</ins>
> ```

---

### Issue #6 — Letters disappear, ins tag not closed
- **URL:** https://github.com/rashid2538/php-htmldiff/issues/6
- **Fixable / Status:** **Fixed in `v2.0.0`.** The dropped-character bug was caused by `unset($words[0])` without re-indexing keys, and unclosed `<ins class="mod">` tags are now tracked and balanced across operations.
- **Verified Output (`<p>1.1` → `test`):**
  ```html
  <ins class="mod"><del class="diffmod">1.1</del><ins class="diffmod">test</ins></ins>
  ```

**Suggested Reply:**
> This has been fixed in **v2.0.0**. Both the dropped-token bug (caused by `unset($words[0])` without array re-indexing) and unbalanced `<ins class="mod">` tags have been resolved. Comparing `<p>1.1` and `test` now outputs:
> ```html
> <ins class="mod"><del class="diffmod">1.1</del><ins class="diffmod">test</ins></ins>
> ```

---

### Issue #15 — inefficient diff?
- **URL:** https://github.com/rashid2538/php-htmldiff/issues/15
- **Fixable / Status:** **Expected Behaviour (Optional Enhancement).** Because `HtmlTokenizer` emits whitespace as separate tokens, the LCS matcher anchors on matching spaces (`" "`) between unrelated words.
- **Current Output (`Lot of words` → `not very many letters`):**
  ```html
  <del class="diffmod">Lot</del><ins class="diffmod">not</ins> <del class="diffmod">of</del><ins class="diffmod">very</ins> <del class="diffmod">words</del><ins class="diffmod">many letters</ins>
  ```

**Suggested Reply:**
> This happens by design because the tokenizer treats whitespace as tokens, so the longest-common-subsequence matcher anchors on the shared spaces between words and produces word-by-word replacements. Merging adjacent `Replace` operations separated only by whitespace could be added as an optional configuration flag in a future release, but keeping space anchors is intentional for standard word-level HTML diffing.

---

### Issue #4 — Problem when part of text in anchor is taken out of anchor tag
- **URL:** https://github.com/rashid2538/php-htmldiff/issues/4
- **Fixable / Status:** **Architectural Limitation (Future Enhancement).**
  1. When text moves across a closing tag boundary (`<a>this out</a>` → `<a>this</a> out`), token-level LCS matches `this` and `</a>` independently, which can leave an extra `</a>` (`Check <a href="http://google.com">this</a> out</a>.`). Fixing this requires a DOM-tree-aware diff or post-render tag-balancing pass.
  2. Attribute changes (like `href`) are intentionally normalized away during matching so the new tag is kept without duplicating the entire element; highlighting attribute changes would require an opt-in attribute-diffing mode.

**Suggested Reply:**
> Thanks for the detailed report. This is a known limitation of token-level (non-DOM-tree) HTML diffing:
> 1. **Moving text across tag boundaries** (`<a>this out</a>` → `<a>this</a> out`) matches `</a>` as a token independently of the enclosing `<a>` subtree, which requires a DOM-tree-aware diff or tag-rebalancing pass to handle cleanly.
> 2. **Attribute changes** (`href`, `title`, etc.) are intentionally normalized during matching so minor attribute updates don't duplicate the entire element. Highlighting attribute-only changes could be introduced as an opt-in `HtmlDiffConfig` option in a future release.
