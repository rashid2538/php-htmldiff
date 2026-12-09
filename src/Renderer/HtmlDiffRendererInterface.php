<?php

declare(strict_types=1);

namespace Suhlma\HtmlDiff\Renderer;

use Suhlma\HtmlDiff\Operation;

interface HtmlDiffRendererInterface
{
    /**
     * @param list<Operation> $operations
     * @param list<string> $oldWords
     * @param list<string> $newWords
     */
    public function render(array $operations, array $oldWords, array $newWords): string;
}
