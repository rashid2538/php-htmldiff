<?php

declare(strict_types=1);

namespace Suhlma\HtmlDiff;

final readonly class MatchBlock
{
    public function __construct(
        public int $startInOld,
        public int $startInNew,
        public int $size,
    ) {
    }

    public function endInOld(): int
    {
        return $this->startInOld + $this->size;
    }

    public function endInNew(): int
    {
        return $this->startInNew + $this->size;
    }
}
