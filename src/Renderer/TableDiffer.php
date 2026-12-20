<?php

declare(strict_types=1);

namespace Suhlma\HtmlDiff\Renderer;

use Closure;
use Suhlma\HtmlDiff\HtmlDiffConfig;
use Suhlma\HtmlDiff\Tokenizer\HtmlTokenizer;

/**
 * Diffs two `<table>` tokens row by row: rows are aligned by text similarity, paired rows are
 * diffed cell by cell, and unpaired rows are marked as whole inserted/deleted rows. When paired
 * rows have different column counts, columns are aligned once per table so added/removed
 * columns show up consistently in every row.
 *
 * @phpstan-type Cell array{start: int, end: int, words: list<string>}
 * @phpstan-type Row array{start: int, end: int, cells: list<Cell>, words: list<string>}
 * @phpstan-type Table array{open: string, close: string, tokens: list<string>, rows: list<Row>}
 * @phpstan-type Entry array{?int, ?int}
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
        $sequence = $this->toSequence($this->alignRows($old['rows'], $new['rows']), count($old['rows']), count($new['rows']));
        $columnMaps = $this->alignColumns($old['rows'], $new['rows'], $sequence);

        $positionOfNew = [];
        foreach ($sequence as $position => [, $newRow]) {
            if ($newRow !== null) {
                $positionOfNew[$newRow] = $position;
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
                $output .= $this->renderAligned($old, $new, $sequence[$cursor], $columnMaps);
            }
            $t = $new['rows'][$index]['end'] - 1;
            $lastRowEnd = strlen($output);
        }

        // Deleted rows after the last new row go right after it (inside the same row group).
        $trailing = '';
        for (; $cursor < count($sequence); $cursor++) {
            $trailing .= $this->renderAligned($old, $new, $sequence[$cursor], $columnMaps);
        }
        $output = $lastRowEnd === null
            ? $output . $trailing
            : substr($output, 0, $lastRowEnd) . $trailing . substr($output, $lastRowEnd);

        return $output . $new['close'];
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
     * Turns ordered pairs into a full ordered sequence: [old, new] pair, [old, null] deleted,
     * [null, new] inserted. Unpaired old items come before unpaired new items in each gap.
     *
     * @param list<array{int, int}> $pairs
     *
     * @return list<Entry>
     */
    private function toSequence(array $pairs, int $oldCount, int $newCount): array
    {
        $sequence = [];
        $i = 0;
        $j = 0;

        foreach ([...$pairs, [$oldCount, $newCount]] as [$pairOld, $pairNew]) {
            for (; $i < $pairOld; $i++) {
                $sequence[] = [$i, null];
            }
            for (; $j < $pairNew; $j++) {
                $sequence[] = [null, $j];
            }
            if ($pairOld < $oldCount) {
                $sequence[] = [$i++, $j++];
            }
        }

        return $sequence;
    }

    /**
     * For every (old column count, new column count) combination among paired rows, aligns the
     * columns once using the cell similarity summed over all those rows.
     *
     * ponytail: cells are counted, colspan/rowspan are ignored; tables using spans fall back to
     * per-count alignment, which can misplace cells in spanned rows.
     *
     * @param list<Row> $oldRows
     * @param list<Row> $newRows
     * @param list<Entry> $sequence
     *
     * @return array<string, list<Entry>>
     */
    private function alignColumns(array $oldRows, array $newRows, array $sequence): array
    {
        $groups = [];
        foreach ($sequence as [$oldRow, $newRow]) {
            if ($oldRow === null || $newRow === null) {
                continue;
            }
            $oldCount = count($oldRows[$oldRow]['cells']);
            $newCount = count($newRows[$newRow]['cells']);
            if ($oldCount !== $newCount) {
                $groups[$oldCount . ':' . $newCount][] = [$oldRows[$oldRow]['cells'], $newRows[$newRow]['cells']];
            }
        }

        $maps = [];
        foreach ($groups as $key => $rowPairs) {
            $oldCount = count($rowPairs[0][0]);
            $newCount = count($rowPairs[0][1]);
            $similarity = function (int $i, int $j) use ($rowPairs): float {
                $sum = 0.0;
                foreach ($rowPairs as [$oldCells, $newCells]) {
                    $sum += $this->similarity($oldCells[$i]['words'], $newCells[$j]['words']);
                }

                return $sum / count($rowPairs);
            };
            $shapeSimilarity = function (int $i, int $j) use ($rowPairs): float {
                $sum = 0.0;
                foreach ($rowPairs as [$oldCells, $newCells]) {
                    $sum += $this->shape($oldCells[$i]['words']) === $this->shape($newCells[$j]['words']) ? 1.0 : 0.0;
                }

                return $sum / count($rowPairs);
            };

            $maps[$key] = $this->toSequence(
                $this->alignBySimilarity($oldCount, $newCount, $similarity, $shapeSimilarity),
                $oldCount,
                $newCount,
            );
        }

        return $maps;
    }

    /**
     * Coarse cell type used to place edited cells when columns were added or removed.
     *
     * @param list<string> $words
     */
    private function shape(array $words): string
    {
        if ($words === []) {
            return 'empty';
        }

        return preg_match('/^[\d\s.,:%+\-\/€$£¥]+$/u', implode(' ', $words)) === 1 ? 'number' : 'text';
    }

    /**
     * @param Table $old
     * @param Table $new
     * @param Entry $entry
     * @param array<string, list<Entry>> $columnMaps
     */
    private function renderAligned(array $old, array $new, array $entry, array $columnMaps): string
    {
        [$oldRow, $newRow] = $entry;

        if ($oldRow !== null && $newRow !== null) {
            return $this->renderPairedRow($old['tokens'], $old['rows'][$oldRow], $new['tokens'], $new['rows'][$newRow], $columnMaps);
        }
        if ($oldRow !== null) {
            return $this->renderWholeRow($old['tokens'], $old['rows'][$oldRow], deleted: true);
        }
        if ($newRow !== null) {
            return $this->renderWholeRow($new['tokens'], $new['rows'][$newRow], deleted: false);
        }

        return '';
    }

    /**
     * @return Table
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
     * @return list<Cell>
     */
    private function findCells(array $tokens, int $from, int $rowEnd): array
    {
        $cells = [];

        for ($i = $from; $i < $rowEnd; $i++) {
            if ($this->tokenizer->isTagNamed($tokens[$i], 'td', opening: true) || $this->tokenizer->isTagNamed($tokens[$i], 'th', opening: true)) {
                $end = min($rowEnd, $this->findEnd($tokens, $i, ['td', 'th'], ['td', 'th', 'tr', 'tbody', 'thead', 'tfoot']));
                $cells[] = ['start' => $i, 'end' => $end, 'words' => $this->words(array_slice($tokens, $i, $end - $i))];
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
     * Identical leading/trailing rows are paired directly; the rows in between are aligned by
     * similarity (see alignBySimilarity()).
     *
     * @param list<Row> $oldRows
     * @param list<Row> $newRows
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
        $similarity = fn (int $i, int $j): float => $this->similarity($oldMiddle[$i]['words'], $newMiddle[$j]['words']);
        foreach ($this->alignBySimilarity(count($oldMiddle), count($newMiddle), $similarity) as [$i, $j]) {
            $pairs[] = [$i + $prefix, $j + $prefix];
        }

        for ($k = $suffix; $k > 0; $k--) {
            $pairs[] = [$n - $k, $m - $k];
        }

        return $pairs;
    }

    /**
     * Weighted LCS: maximise the total similarity of pairs above the threshold. Leftover items in
     * each gap between pairs are then paired positionally when the gap has equal length (edits).
     * With $gapScore, unequal gaps are paired too, at the offset with the highest total score.
     *
     * ponytail: O(n × m) matrix, capped at MAX_SIMILARITY_CELLS; past that, items are only paired
     * positionally. Swap in a linear-space alignment if huge rewritten tables matter.
     *
     * @param Closure(int, int): float $similarity
     * @param (Closure(int, int): float)|null $gapScore
     *
     * @return list<array{int, int}>
     */
    private function alignBySimilarity(int $n, int $m, Closure $similarity, ?Closure $gapScore = null): array
    {
        $anchors = [];

        if ($n * $m <= self::MAX_SIMILARITY_CELLS) {
            $score = array_fill(0, $n + 1, array_fill(0, $m + 1, 0.0));
            $sim = [];

            for ($i = $n - 1; $i >= 0; $i--) {
                for ($j = $m - 1; $j >= 0; $j--) {
                    $sim[$i][$j] = $similarity($i, $j);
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
            $oldGap = $i - $prevOld;
            $newGap = $j - $prevNew;
            if ($oldGap === $newGap || ($gapScore !== null && $oldGap > 0 && $newGap > 0)) {
                array_push($pairs, ...$this->pairGap($prevOld, $oldGap, $prevNew, $newGap, $gapScore));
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
     * Pairs the shorter side of a gap with a contiguous run of the longer side, at the offset
     * with the highest total $gapScore (the first offset on ties, or always offset 0 without one).
     *
     * @param (Closure(int, int): float)|null $gapScore
     *
     * @return list<array{int, int}>
     */
    private function pairGap(int $oldStart, int $oldGap, int $newStart, int $newGap, ?Closure $gapScore): array
    {
        $length = min($oldGap, $newGap);
        $bestOffset = 0;
        $bestScore = -1.0;

        for ($offset = 0; $gapScore !== null && $offset <= abs($oldGap - $newGap); $offset++) {
            $total = 0.0;
            for ($k = 0; $k < $length; $k++) {
                $total += $oldGap < $newGap
                    ? $gapScore($oldStart + $k, $newStart + $offset + $k)
                    : $gapScore($oldStart + $offset + $k, $newStart + $k);
            }
            if ($total > $bestScore) {
                $bestScore = $total;
                $bestOffset = $offset;
            }
        }

        $pairs = [];
        for ($k = 0; $k < $length; $k++) {
            $pairs[] = $oldGap < $newGap
                ? [$oldStart + $k, $newStart + $bestOffset + $k]
                : [$oldStart + $bestOffset + $k, $newStart + $k];
        }

        return $pairs;
    }

    /**
     * Dice coefficient over two word lists.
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
     * @param Row $oldRow
     * @param list<string> $newTokens
     * @param Row $newRow
     * @param array<string, list<Entry>> $columnMaps
     */
    private function renderPairedRow(array $oldTokens, array $oldRow, array $newTokens, array $newRow, array $columnMaps): string
    {
        $oldHtml = implode('', array_slice($oldTokens, $oldRow['start'], $oldRow['end'] - $oldRow['start']));
        $newHtml = implode('', array_slice($newTokens, $newRow['start'], $newRow['end'] - $newRow['start']));
        if ($oldHtml === $newHtml) {
            return $newHtml;
        }

        $columns = $columnMaps[count($oldRow['cells']) . ':' . count($newRow['cells'])] ?? null;
        if ($columns !== null) {
            $output = $newTokens[$newRow['start']];
            foreach ($columns as [$oldCell, $newCell]) {
                if ($oldCell !== null && $newCell !== null) {
                    $output .= $this->renderPairedCell($oldTokens, $oldRow['cells'][$oldCell], $newTokens, $newRow['cells'][$newCell]);
                } elseif ($oldCell !== null) {
                    $output .= $this->renderWholeCell($oldTokens, $oldRow['cells'][$oldCell], deleted: true, markCell: true);
                } elseif ($newCell !== null) {
                    $output .= $this->renderWholeCell($newTokens, $newRow['cells'][$newCell], deleted: false, markCell: true);
                }
            }

            return $output . $this->closingTag($newTokens, $newRow);
        }

        // Same column count: keep the new row's tokens (including whitespace between cells).
        $output = '';
        $cellIndex = 0;
        for ($i = $newRow['start']; $i < $newRow['end']; $i++) {
            $cell = $newRow['cells'][$cellIndex] ?? null;
            if ($cell === null || $cell['start'] !== $i) {
                $output .= $newTokens[$i];
                continue;
            }
            $output .= $this->renderPairedCell($oldTokens, $oldRow['cells'][$cellIndex], $newTokens, $cell);
            $i = $cell['end'] - 1;
            $cellIndex++;
        }

        return $output;
    }

    /**
     * @param list<string> $tokens
     * @param Row $row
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
            $output .= $this->renderWholeCell($tokens, $cell, $deleted, markCell: false);
            $i = $cell['end'] - 1;
            $cellIndex++;
        }

        return $output;
    }

    /**
     * @param list<string> $oldTokens
     * @param Cell $oldCell
     * @param list<string> $newTokens
     * @param Cell $newCell
     */
    private function renderPairedCell(array $oldTokens, array $oldCell, array $newTokens, array $newCell): string
    {
        return $newTokens[$newCell['start']]
            . ($this->diffFragment)(
                $this->inner($oldTokens, $oldCell['start'], $oldCell['end']),
                $this->inner($newTokens, $newCell['start'], $newCell['end']),
            )
            . $this->closingTag($newTokens, $newCell);
    }

    /**
     * @param list<string> $tokens
     * @param Cell $cell
     */
    private function renderWholeCell(array $tokens, array $cell, bool $deleted, bool $markCell): string
    {
        $open = $tokens[$cell['start']];
        if ($markCell) {
            $open = $this->tokenizer->addClassToOpeningTag($open, $deleted ? $this->config->deleteClass : $this->config->insertClass);
        }
        $content = $this->inner($tokens, $cell['start'], $cell['end']);

        return $open
            . ($deleted ? ($this->diffFragment)($content, '') : ($this->diffFragment)('', $content))
            . $this->closingTag($tokens, $cell);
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
