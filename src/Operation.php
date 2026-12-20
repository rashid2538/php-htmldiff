<?php

declare(strict_types=1);

namespace Suhlma\HtmlDiff;

final readonly class Operation
{
    public function __construct(
        public DiffAction $action,
        public int $startInOld,
        public int $endInOld,
        public int $startInNew,
        public int $endInNew,
        /** With move detection on: id linking this operation's old side to a matching new side elsewhere. */
        public ?int $oldMoveId = null,
        /** With move detection on: id linking this operation's new side to a matching old side elsewhere. */
        public ?int $newMoveId = null,
    ) {
    }
}
