<?php

declare(strict_types=1);

namespace Suhlma\HtmlDiff;

interface HtmlDiffInterface
{
    public function build(): string;

    public function getOldHtml(): string;

    public function getNewHtml(): string;

    public function getDifference(): string;
}
