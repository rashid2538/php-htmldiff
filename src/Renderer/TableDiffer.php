<?php

declare(strict_types=1);

namespace Suhlma\HtmlDiff\Renderer;

use Closure;
use Suhlma\HtmlDiff\HtmlDiffConfig;
use Suhlma\HtmlDiff\Tokenizer\HtmlTokenizer;

/**
 * Diffs two `<table>` tokens row by row: rows are aligned by text similarity, paired rows are
 * diffed cell by cell, and unpaired rows are marked as whole inserted/deleted rows.
 */
final class TableDiffer
{
    private const SIMILARITY_THRESHOLD = 0.5;
    private const MAX_SIMILARITY_CELLS = 250_000;

    /**
     * @param Closure(string, string): string $diffFragment diffs two HTML fragments (cell contents)
     */
    public function __construct(
        private readonly HtmlTokenizer $tokenizer,
        private readonly HtmlDiffConfig $config,
        private readonly Closure $diffFragment,
    ) {
    }

    public function diff(string $oldTable, string $newTable): string
    {
        $old = $this->parse($oldTable);
        $new = $this->parse($newTable);

        // Ordered alignment: [old, new] pair, [old, null] deleted, [null, new] inserted.
        $sequence = [];
        $positionOfNew = [];
        $i = 0;
        $j = 0;
        foreach ([...$this->alignRows($old['rows'], $new['rows']), [count($old['rows']), count($new['rows'])]] as [$pairOld, $pairNew]) {
            for (; $i < $pairOld; $i++) {
                $sequence[] = [$i, null];
            }
            for (; $j < $pairNew; $j++) {
                $positionOfNew[$j] = count($sequence);
                $sequence[] = [null, $j];
            }
            if ($pairOld < count($old['rows'])) {
                $positionOfNew[$j] = count($sequence);
                $sequence[] = [$i++, $j++];
            }
        }

        $rowStarts = [];
        foreach ($new['rows'] as $index => $row) {
            $rowStarts[$row['start']] = $index;
        }

        $output = $new['open'];
        $cursor = 0;
        $lastRowEnd = null;
        $count = count($new['tokens']);

        for ($t = 0; $t < $count; $t++) {
            if (!isset($rowStarts[$t])) {
                $output .= $new['tokens'][$t];
                continue;
            }
            $index = $rowStarts[$t];
            for (; $cursor <= $positionOfNew[$index]; $cursor++) {
                $output .= $this->renderAligned($old, $new, $sequence[$cursor]);
            }
            $t = $new['rows'][$index]['end'] - 1;
            $lastRowEnd = strlen($output);
        }

        // Deleted rows after the last new row go right after it (inside the same row group).
        $trailing = '';
        for (; $cursor < count($sequence); $cursor++) {
            $trailing .= $this->renderAligned($old, $new, $sequence[$cursor]);
        }
        $output = $lastRowEnd === null
            ? $output . $trailing
            : substr($output, 0, $lastRowEnd) . $trailing . substr($output, $lastRowEnd);

        return $output . $new['close'];
    }

    /**
     * @param array{open: string, close: string, tokens: list<string>, rows: list<array{start: int, end: int, cells: list<array{start: int, end: int}>, words: list<string>}>} $old
     * @param array{open: string, close: string, tokens: list<string>, rows: list<array{start: int, end: int, cells: list<array{start: int, end: int}>, words: list<string>}>} $new
     * @param array{?int, ?int} $entry
     */
    private function renderAligned(array $old, array $new, array $entry): string
    {
        [$oldRow, $newRow] = $entry;

        if ($oldRow !== null && $newRow !== null) {
            return $this->renderPairedRow($old['tokens'], $old['rows'][$oldRow], $new['tokens'], $new['rows'][$newRow]);
        }
        if ($oldRow !== null) {
            return $this->renderWholeRow($old['tokens'], $old['rows'][$oldRow], deleted: true);
        }
        if ($newRow !== null) {
            return $this->renderWholeRow($new['tokens'], $new['rows'][$newRow], deleted: false);
        }

        return '';
    }

    public function renderWhole(string $table, bool $deleted): string
    {
        $parsed = $this->parse($table);
        $rowStarts = [];
        foreach ($parsed['rows'] as $row) {
            $rowStarts[$row['start']] = $row;
        }

        $output = $this->tokenizer->addClassToOpeningTag($parsed['open'], $deleted ? $this->config->deleteClass : $this->config->insertClass);
        $count = count($parsed['tokens']);

        for ($i = 0; $i < $count; $i++) {
            if (isset($rowStarts[$i])) {
                $output .= $this->renderWholeRow($parsed['tokens'], $rowStarts[$i], $deleted);
                $i = $rowStarts[$i]['end'] - 1;
                continue;
            }
            $output .= $parsed['tokens'][$i];
        }

        return $output . $parsed['close'];
    }

    /**
     * @return array{open: string, close: string, tokens: list<string>, rows: list<array{start: int, end: int, cells: list<array{start: int, end: int}>, words: list<string>}>}
     */
    private function parse(string $table): array
    {
        $all = $this->tokenizer->tokenize($table, $this->config->encoding);
        $open = array_shift($all) ?? '';
        $close = array_pop($all) ?? '';
        $tokens = $this->tokenizer->groupTables($all);

        $rows = [];
        $count = count($tokens);
        for ($i = 0; $i < $count; $i++) {
            if (!$this->tokenizer->isTagNamed($tokens[$i], 'tr', opening: true)) {
                continue;
            }
            $end = $this->findEnd($tokens, $i, ['tr'], ['tr', 'tbody', 'thead', 'tfoot']);
            $rows[] = [
                'start' => $i,
                'end' => $end,
                'cells' => $this->findCells($tokens, $i + 1, $end),
                'words' => $this->words(array_slice($tokens, $i, $end - $i)),
            ];
            $i = $end - 1;
        }

        return ['open' => $open, 'close' => $close, 'tokens' => $tokens, 'rows' => $rows];
    }

    /**
     * @param list<string> $tokens
     *
     * @return list<array{start: int, end: int}>
     */
    private function findCells(array $tokens, int $from, int $rowEnd): array
    {
        $cells = [];

        for ($i = $from; $i < $rowEnd; $i++) {
            if ($this->tokenizer->isTagNamed($tokens[$i], 'td', opening: true) || $this->tokenizer->isTagNamed($tokens[$i], 'th', opening: true)) {
                $end = min($rowEnd, $this->findEnd($tokens, $i, ['td', 'th'], ['td', 'th', 'tr', 'tbody', 'thead', 'tfoot']));
                $cells[] = ['start' => $i, 'end' => $end];
                $i = $end - 1;
            }
        }

        return $cells;
    }

    /**
     * End (exclusive) of the element opened at $start: just after its closing tag, or before the
     * next sibling that implicitly closes it (HTML allows omitting `</tr>`, `</td>`).
     *
     * @param list<string> $tokens
     * @param list<string> $closers
     * @param list<string> $implicitEnds
     */
    private function findEnd(array $tokens, int $start, array $closers, array $implicitEnds): int
    {
        $count = count($tokens);

        for ($i = $start + 1; $i < $count; $i++) {
            foreach ($closers as $name) {
                if ($this->tokenizer->isTagNamed($tokens[$i], $name, opening: false)) {
                    return $i + 1;
                }
            }
            foreach ($implicitEnds as $name) {
                if ($this->tokenizer->isTagNamed($tokens[$i], $name, opening: true) || $this->tokenizer->isTagNamed($tokens[$i], $name, opening: false)) {
                    return $i;
                }
            }
        }

        return $count;
    }

    /**
     * @param list<string> $tokens
     *
     * @return list<string>
     */
    private function words(array $tokens): array
    {
        $text = trim(strip_tags(implode(' ', $tokens)));

        return $text === '' ? [] : (preg_split('/\s+/u', $text) ?: []);
    }

    /**
     * Identical leading/trailing rows are paired directly; the rows in between are aligned by a
     * weighted LCS (maximise total similarity of pairs above the threshold), and leftover rows are
     * paired positionally where the gaps between pairs have equal length (edited rows).
     *
     * @param list<array{start: int, end: int, cells: list<array{start: int, end: int}>, words: list<string>}> $oldRows
     * @param list<array{start: int, end: int, cells: list<array{start: int, end: int}>, words: list<string>}> $newRows
     *
     * @return list<array{int, int}>
     */
    private function alignRows(array $oldRows, array $newRows): array
    {
        $n = count($oldRows);
        $m = count($newRows);
        $prefix = 0;
        while ($prefix < $n && $prefix < $m && $oldRows[$prefix]['words'] === $newRows[$prefix]['words']) {
            $prefix++;
        }
        $suffix = 0;
        while ($suffix < $n - $prefix && $suffix < $m - $prefix && $oldRows[$n - 1 - $suffix]['words'] === $newRows[$m - 1 - $suffix]['words']) {
            $suffix++;
        }

        $pairs = [];
        for ($k = 0; $k < $prefix; $k++) {
            $pairs[] = [$k, $k];
        }

        $oldMiddle = array_slice($oldRows, $prefix, $n - $prefix - $suffix);
        $newMiddle = array_slice($newRows, $prefix, $m - $prefix - $suffix);
        foreach ($this->alignBySimilarity($oldMiddle, $newMiddle) as [$i, $j]) {
            $pairs[] = [$i + $prefix, $j + $prefix];
        }

        for ($k = $suffix; $k > 0; $k--) {
            $pairs[] = [$n - $k, $m - $k];
        }

        return $pairs;
    }

    /**
     * ponytail: O(rows_old × rows_new) matrix, capped at MAX_SIMILARITY_CELLS; past that, rows
     * are only paired positionally. Swap in a linear-space alignment if huge rewritten tables matter.
     *
     * @param list<array{start: int, end: int, cells: list<array{start: int, end: int}>, words: list<string>}> $oldRows
     * @param list<array{start: int, end: int, cells: list<array{start: int, end: int}>, words: list<string>}> $newRows
     *
     * @return list<array{int, int}>
     */
    private function alignBySimilarity(array $oldRows, array $newRows): array
    {
        $n = count($oldRows);
        $m = count($newRows);
        $anchors = [];

        if ($n * $m <= self::MAX_SIMILARITY_CELLS) {
            $score = array_fill(0, $n + 1, array_fill(0, $m + 1, 0.0));
            $sim = [];

            for ($i = $n - 1; $i >= 0; $i--) {
                for ($j = $m - 1; $j >= 0; $j--) {
                    $sim[$i][$j] = $this->similarity($oldRows[$i]['words'], $newRows[$j]['words']);
                    $best = max($score[$i + 1][$j], $score[$i][$j + 1]);
                    if ($sim[$i][$j] >= self::SIMILARITY_THRESHOLD) {
                        $best = max($best, $score[$i + 1][$j + 1] + $sim[$i][$j]);
                    }
                    $score[$i][$j] = $best;
                }
            }

            for ($i = 0, $j = 0; $i < $n && $j < $m;) {
                if ($sim[$i][$j] >= self::SIMILARITY_THRESHOLD && $score[$i][$j] === $score[$i + 1][$j + 1] + $sim[$i][$j]) {
                    $anchors[] = [$i++, $j++];
                } elseif ($score[$i + 1][$j] >= $score[$i][$j + 1]) {
                    $i++;
                } else {
                    $j++;
                }
            }
        }

        $pairs = [];
        $prevOld = 0;
        $prevNew = 0;
        foreach ([...$anchors, [$n, $m]] as [$i, $j]) {
            if ($i - $prevOld === $j - $prevNew) {
                for ($k = 0; $k < $i - $prevOld; $k++) {
                    $pairs[] = [$prevOld + $k, $prevNew + $k];
                }
            }
            if ($i < $n) {
                $pairs[] = [$i, $j];
            }
            $prevOld = $i + 1;
            $prevNew = $j + 1;
        }

        return $pairs;
    }

    /**
     * Dice coefficient over the rows' words.
     *
     * @param list<string> $a
     * @param list<string> $b
     */
    private function similarity(array $a, array $b): float
    {
        if ($a === [] || $b === []) {
            return $a === $b ? 1.0 : 0.0;
        }

        $counts = array_count_values($b);
        $common = 0;
        foreach ($a as $word) {
            if (($counts[$word] ?? 0) > 0) {
                $counts[$word]--;
                $common++;
            }
        }

        return 2 * $common / (count($a) + count($b));
    }

    /**
     * @param list<string> $oldTokens
     * @param array{start: int, end: int, cells: list<array{start: int, end: int}>, words: list<string>} $oldRow
     * @param list<string> $newTokens
     * @param array{start: int, end: int, cells: list<array{start: int, end: int}>, words: list<string>} $newRow
     */
    private function renderPairedRow(array $oldTokens, array $oldRow, array $newTokens, array $newRow): string
    {
        $oldHtml = implode('', array_slice($oldTokens, $oldRow['start'], $oldRow['end'] - $oldRow['start']));
        $newHtml = implode('', array_slice($newTokens, $newRow['start'], $newRow['end'] - $newRow['start']));
        if ($oldHtml === $newHtml) {
            return $newHtml;
        }

        if (count($oldRow['cells']) !== count($newRow['cells'])) {
            // ponytail: column added/removed falls back to the general diff of the row contents;
            // align cells by similarity if column changes need cleaner output.
            $close = $this->closingTag($newTokens, $newRow);

            return $newTokens[$newRow['start']]
                . ($this->diffFragment)(
                    $this->inner($oldTokens, $oldRow['start'], $oldRow['end']),
                    $this->inner($newTokens, $newRow['start'], $newRow['end']),
                )
                . $close;
        }

        $output = '';
        $cellIndex = 0;
        for ($i = $newRow['start']; $i < $newRow['end']; $i++) {
            $cell = $newRow['cells'][$cellIndex] ?? null;
            if ($cell === null || $cell['start'] !== $i) {
                $output .= $newTokens[$i];
                continue;
            }
            $oldCell = $oldRow['cells'][$cellIndex];
            $output .= $newTokens[$i]
                . ($this->diffFragment)(
                    $this->inner($oldTokens, $oldCell['start'], $oldCell['end']),
                    $this->inner($newTokens, $cell['start'], $cell['end']),
                )
                . $this->closingTag($newTokens, $cell);
            $i = $cell['end'] - 1;
            $cellIndex++;
        }

        return $output;
    }

    /**
     * @param list<string> $tokens
     * @param array{start: int, end: int, cells: list<array{start: int, end: int}>, words: list<string>} $row
     */
    private function renderWholeRow(array $tokens, array $row, bool $deleted): string
    {
        $class = $deleted ? $this->config->deleteClass : $this->config->insertClass;
        $output = $this->tokenizer->addClassToOpeningTag($tokens[$row['start']], $class);
        $cellIndex = 0;

        for ($i = $row['start'] + 1; $i < $row['end']; $i++) {
            $cell = $row['cells'][$cellIndex] ?? null;
            if ($cell === null || $cell['start'] !== $i) {
                $output .= $tokens[$i];
                continue;
            }
            $content = $this->inner($tokens, $cell['start'], $cell['end']);
            $output .= $tokens[$i]
                . ($deleted ? ($this->diffFragment)($content, '') : ($this->diffFragment)('', $content))
                . $this->closingTag($tokens, $cell);
            $i = $cell['end'] - 1;
            $cellIndex++;
        }

        return $output;
    }

    /**
     * Content between an element's opening tag and its closing tag (if present).
     *
     * @param list<string> $tokens
     */
    private function inner(array $tokens, int $start, int $end): string
    {
        $hasClose = $this->tokenizer->isClosingTag($tokens[$end - 1]) && $end - 1 > $start;

        return implode('', array_slice($tokens, $start + 1, $end - $start - 1 - ($hasClose ? 1 : 0)));
    }

    /**
     * @param list<string> $tokens
     * @param array{start: int, end: int} $element
     */
    private function closingTag(array $tokens, array $element): string
    {
        $last = $tokens[$element['end'] - 1];

        return $element['end'] - 1 > $element['start'] && $this->tokenizer->isClosingTag($last) ? $last : '';
    }
}
