<?php

declare(strict_types=1);

namespace Suhlma\HtmlDiff\Diff;

use Suhlma\HtmlDiff\DiffAction;
use Suhlma\HtmlDiff\MatchBlock;
use Suhlma\HtmlDiff\Operation;
use Suhlma\HtmlDiff\Tokenizer\HtmlTokenizer;

final class OperationBuilder
{
    /**
     * @param list<MatchBlock> $matchingBlocks
     * @param list<string> $newWords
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

        if ($mergeThreshold > 0 && $newWords !== []) {
            return $this->coalesceOperations($operations, $mergeThreshold, $newWords, $tokenizer ?? new HtmlTokenizer());
        }

        return $operations;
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
