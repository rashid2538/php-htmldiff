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
    ) {
    }
}
