<?php

declare(strict_types=1);

namespace Suhlma\HtmlDiff;

final readonly class DiffStats
{
    public function __construct(
        public int $insertions = 0,
        public int $deletions = 0,
        public int $replacements = 0,
        public int $equalBlocks = 0,
    ) {
    }

    public function hasDifferences(): bool
    {
        return $this->insertions > 0 || $this->deletions > 0 || $this->replacements > 0;
    }
}
