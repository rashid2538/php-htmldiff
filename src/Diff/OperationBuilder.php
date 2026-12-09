<?php

declare(strict_types=1);

namespace Suhlma\HtmlDiff\Diff;

use Suhlma\HtmlDiff\DiffAction;
use Suhlma\HtmlDiff\MatchBlock;
use Suhlma\HtmlDiff\Operation;

final class OperationBuilder
{
    /**
     * @param list<MatchBlock> $matchingBlocks
     *
     * @return list<Operation>
     */
    public function build(array $matchingBlocks, int $oldCount, int $newCount): array
    {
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

        return $operations;
    }
}
