<?php

declare(strict_types=1);

namespace Suhlma\HtmlDiff\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Suhlma\HtmlDiff\Diff\Matcher;
use Suhlma\HtmlDiff\Diff\OperationBuilder;
use Suhlma\HtmlDiff\DiffAction;
use Suhlma\HtmlDiff\Tokenizer\HtmlTokenizer;

final class MatcherAndOperationBuilderTest extends TestCase
{
    private Matcher $matcher;
    private OperationBuilder $operationBuilder;

    protected function setUp(): void
    {
        $this->matcher = new Matcher(new HtmlTokenizer());
        $this->operationBuilder = new OperationBuilder();
    }

    public function testIdenticalTokensProduceSingleEqualOperation(): void
    {
        $tokens = ['<p>', 'Hello', ' ', 'world', '</p>'];
        $blocks = $this->matcher->findMatchingBlocks($tokens, $tokens);
        $operations = $this->operationBuilder->build($blocks, count($tokens), count($tokens));

        self::assertCount(1, $blocks);
        self::assertCount(1, $operations);
        self::assertSame(DiffAction::Equal, $operations[0]->action);
        self::assertSame(0, $operations[0]->startInOld);
        self::assertSame(5, $operations[0]->endInOld);
    }

    public function testReplaceOperationBetweenMatchingAnchors(): void
    {
        $old = ['<p>', 'Hello', ' ', 'world', '</p>'];
        $new = ['<p>', 'Hello', ' ', 'PHP', '</p>'];

        $blocks = $this->matcher->findMatchingBlocks($old, $new);
        $operations = $this->operationBuilder->build($blocks, count($old), count($new));

        self::assertCount(3, $operations);
        self::assertSame(DiffAction::Equal, $operations[0]->action);
        self::assertSame(DiffAction::Replace, $operations[1]->action);
        self::assertSame(DiffAction::Equal, $operations[2]->action);
    }

    public function testTagAttributeChangesStillMatchTags(): void
    {
        $old = ['<a href="1">', 'link', '</a>'];
        $new = ['<a href="2" title="tip">', 'link', '</a>'];

        $blocks = $this->matcher->findMatchingBlocks($old, $new);

        self::assertCount(1, $blocks);
        self::assertSame(3, $blocks[0]->size);
    }
}
