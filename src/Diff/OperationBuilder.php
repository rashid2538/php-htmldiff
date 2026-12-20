<?php

declare(strict_types=1);

namespace Suhlma\HtmlDiff\Diff;

use Suhlma\HtmlDiff\DiffAction;
use Suhlma\HtmlDiff\MatchBlock;
use Suhlma\HtmlDiff\Operation;
use Suhlma\HtmlDiff\Tokenizer\HtmlTokenizer;

final class OperationBuilder
{
    private const MIN_MOVE_WORDS = 3;

    /**
     * Pairs the old side of a Delete/Replace with the new side of an Insert/Replace elsewhere
     * whose text is the same (letters and digits only, at least MIN_MOVE_WORDS words), and gives
     * both the same move id.
     *
     * ponytail: exact text match only; a moved paragraph that was also edited stays a
     * delete + insert, and blocks that cross each other may already have been aligned as an
     * edit of each other by the matcher. A move-aware matcher is the upgrade path if that matters.
     *
     * @param list<Operation> $operations
     * @param list<string> $oldWords
     * @param list<string> $newWords
     *
     * @return list<Operation>
     */
    public function markMoves(array $operations, array $oldWords, array $newWords): array
    {
        $oldSidesByText = [];
        foreach ($operations as $index => $op) {
            if ($op->action === DiffAction::Delete || $op->action === DiffAction::Replace) {
                $text = $this->moveKey(array_slice($oldWords, $op->startInOld, $op->endInOld - $op->startInOld));
                if ($text !== null) {
                    $oldSidesByText[$text][] = $index;
                }
            }
        }

        /** @var array<int, int> $oldMoveIds */
        $oldMoveIds = [];
        /** @var array<int, int> $newMoveIds */
        $newMoveIds = [];
        $moveId = 0;
        foreach ($operations as $index => $op) {
            if ($op->action !== DiffAction::Insert && $op->action !== DiffAction::Replace) {
                continue;
            }
            $text = $this->moveKey(array_slice($newWords, $op->startInNew, $op->endInNew - $op->startInNew));
            $oldIndex = $text !== null && isset($oldSidesByText[$text]) ? array_shift($oldSidesByText[$text]) : null;
            if ($oldIndex !== null) {
                $oldMoveIds[$oldIndex] = $newMoveIds[$index] = ++$moveId;
            }
        }

        $result = [];
        foreach ($operations as $index => $op) {
            $result[] = isset($oldMoveIds[$index]) || isset($newMoveIds[$index])
                ? new Operation($op->action, $op->startInOld, $op->endInOld, $op->startInNew, $op->endInNew, $oldMoveIds[$index] ?? null, $newMoveIds[$index] ?? null)
                : $op;
        }

        return $result;
    }

    /**
     * @param list<string> $words
     */
    private function moveKey(array $words): ?string
    {
        preg_match_all('/[\p{L}\p{N}]+/u', strip_tags(implode(' ', $words)), $matches);

        return count($matches[0]) >= self::MIN_MOVE_WORDS ? implode(' ', $matches[0]) : null;
    }

    /**
     * @param list<MatchBlock> $matchingBlocks
     * @param list<string> $newWords
     * @param list<string> $oldWords
     *
     * @return list<Operation>
     */
    public function build(
        array $matchingBlocks,
        int $oldCount,
        int $newCount,
        int $mergeThreshold = 0,
        array $newWords = [],
        ?HtmlTokenizer $tokenizer = null,
        array $oldWords = [],
    ): array {
        $positionInOld = 0;
        $positionInNew = 0;
        $operations = [];

        $blocks = $matchingBlocks;
        $blocks[] = new MatchBlock($oldCount, $newCount, 0);

        foreach ($blocks as $block) {
            $startsAtOld = $positionInOld === $block->startInOld;
            $startsAtNew = $positionInNew === $block->startInNew;

            $action = match (true) {
                !$startsAtOld && !$startsAtNew => DiffAction::Replace,
                !$startsAtNew => DiffAction::Insert,
                !$startsAtOld => DiffAction::Delete,
                default => null,
            };

            if ($action !== null) {
                $operations[] = new Operation(
                    $action,
                    $positionInOld,
                    $block->startInOld,
                    $positionInNew,
                    $block->startInNew,
                );
            }

            if ($block->size > 0) {
                $operations[] = new Operation(
                    DiffAction::Equal,
                    $block->startInOld,
                    $block->endInOld(),
                    $block->startInNew,
                    $block->endInNew(),
                );
            }

            $positionInOld = $block->endInOld();
            $positionInNew = $block->endInNew();
        }

        if ($oldWords !== [] && $newWords !== []) {
            $operations = $this->slideToBalancedTags($operations, $oldWords, $newWords, $tokenizer ?? new HtmlTokenizer());
        }

        if ($mergeThreshold > 0 && $newWords !== []) {
            return $this->coalesceOperations($operations, $mergeThreshold, $newWords, $tokenizer ?? new HtmlTokenizer());
        }

        return $operations;
    }

    /**
     * A pure insert/delete between two equal runs can slide along identical neighbouring tokens
     * without changing the diff. Slide it to the nearest position where its tags balance, so
     * deleting a list item yields `<li>Two</li>` instead of `Two</li><li>`.
     *
     * @param list<Operation> $operations
     * @param list<string> $oldWords
     * @param list<string> $newWords
     *
     * @return list<Operation>
     */
    private function slideToBalancedTags(array $operations, array $oldWords, array $newWords, HtmlTokenizer $tokenizer): array
    {
        $count = count($operations);

        for ($i = 1; $i < $count - 1; $i++) {
            $op = $operations[$i];
            $prev = $operations[$i - 1];
            $next = $operations[$i + 1];
            if (
                ($op->action !== DiffAction::Delete && $op->action !== DiffAction::Insert)
                || $prev->action !== DiffAction::Equal
                || $next->action !== DiffAction::Equal
            ) {
                continue;
            }

            $isDelete = $op->action === DiffAction::Delete;
            $words = $isDelete ? $oldWords : $newWords;
            $start = $isDelete ? $op->startInOld : $op->startInNew;
            $end = $isDelete ? $op->endInOld : $op->endInNew;
            $length = $end - $start;

            if ($tokenizer->isBalanced(array_slice($words, $start, $length))) {
                continue;
            }

            $shift = $this->findBalancedShift($words, $start, $end, $prev->endInNew - $prev->startInNew, $next->endInNew - $next->startInNew, $tokenizer);
            if ($shift === 0) {
                continue;
            }

            $operations[$i - 1] = new Operation(DiffAction::Equal, $prev->startInOld, $prev->endInOld + $shift, $prev->startInNew, $prev->endInNew + $shift);
            $operations[$i] = new Operation($op->action, $op->startInOld + $shift, $op->endInOld + $shift, $op->startInNew + $shift, $op->endInNew + $shift);
            $operations[$i + 1] = new Operation(DiffAction::Equal, $next->startInOld + $shift, $next->endInOld, $next->startInNew + $shift, $next->endInNew);
        }

        return array_values(array_filter(
            $operations,
            static fn (Operation $op): bool => $op->endInOld > $op->startInOld || $op->endInNew > $op->startInNew,
        ));
    }

    /**
     * @param list<string> $words
     */
    private function findBalancedShift(array $words, int $start, int $end, int $maxLeft, int $maxRight, HtmlTokenizer $tokenizer): int
    {
        $length = $end - $start;

        for ($k = 1; $k <= $maxLeft && $words[$start - $k] === $words[$end - $k]; $k++) {
            if ($tokenizer->isBalanced(array_slice($words, $start - $k, $length))) {
                return -$k;
            }
        }

        for ($k = 1; $k <= $maxRight && $words[$start + $k - 1] === $words[$end + $k - 1]; $k++) {
            if ($tokenizer->isBalanced(array_slice($words, $start + $k, $length))) {
                return $k;
            }
        }

        return 0;
    }

    /**
     * @param list<Operation> $operations
     * @param list<string> $newWords
     *
     * @return list<Operation>
     */
    private function coalesceOperations(
        array $operations,
        int $mergeThreshold,
        array $newWords,
        HtmlTokenizer $tokenizer,
    ): array {
        $result = [];
        $count = count($operations);

        for ($i = 0; $i < $count; $i++) {
            $current = $operations[$i];

            if ($current->action === DiffAction::Equal) {
                $result[] = $current;
                continue;
            }

            while (
                $i + 2 < $count
                && $operations[$i + 1]->action === DiffAction::Equal
                && $operations[$i + 2]->action !== DiffAction::Equal
                && $this->canMergeAcrossEqual($operations[$i + 1], $mergeThreshold, $newWords, $tokenizer)
            ) {
                $nextChange = $operations[$i + 2];
                $startInOld = $current->startInOld;
                $endInOld = $nextChange->endInOld;
                $startInNew = $current->startInNew;
                $endInNew = $nextChange->endInNew;

                $mergedAction = match (true) {
                    $endInOld > $startInOld && $endInNew > $startInNew => DiffAction::Replace,
                    $endInOld > $startInOld => DiffAction::Delete,
                    default => DiffAction::Insert,
                };

                $current = new Operation($mergedAction, $startInOld, $endInOld, $startInNew, $endInNew);
                $i += 2;
            }

            $result[] = $current;
        }

        return $result;
    }

    /**
     * @param list<string> $newWords
     */
    private function canMergeAcrossEqual(
        Operation $equalOperation,
        int $mergeThreshold,
        array $newWords,
        HtmlTokenizer $tokenizer,
    ): bool {
        $tokenCount = $equalOperation->endInNew - $equalOperation->startInNew;
        if ($tokenCount > $mergeThreshold) {
            return false;
        }

        for ($idx = $equalOperation->startInNew; $idx < $equalOperation->endInNew; $idx++) {
            if ($tokenizer->isTag($newWords[$idx])) {
                return false;
            }
        }

        return true;
    }
}
