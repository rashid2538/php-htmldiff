<?php

declare(strict_types=1);

namespace Suhlma\HtmlDiff\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Suhlma\HtmlDiff\Exception\HtmlDiffException;
use Suhlma\HtmlDiff\Exception\InvalidEncodingException;
use Suhlma\HtmlDiff\HtmlDiffConfig;

final class HtmlDiffConfigTest extends TestCase
{
    public function testFluentWithMethodsReturnNewImmutableInstances(): void
    {
        $base = new HtmlDiffConfig();

        $withEncoding = $base->withEncoding('ISO-8859-1');
        self::assertSame('UTF-8', $base->encoding);
        self::assertSame('ISO-8859-1', $withEncoding->encoding);

        $withBody = $base->withExtractBody(false);
        self::assertTrue($base->extractBody);
        self::assertFalse($withBody->extractBody);

        $withClasses = $base->withCssClasses(insertClass: 'add', deleteClass: 'del');
        self::assertSame('diffins', $base->insertClass);
        self::assertSame('add', $withClasses->insertClass);
        self::assertSame('del', $withClasses->deleteClass);
        self::assertSame('diffmod', $withClasses->modifyClass);
    }

    public function testEmptyEncodingThrowsInvalidEncodingException(): void
    {
        $this->expectException(InvalidEncodingException::class);
        $this->expectException(HtmlDiffException::class);

        new HtmlDiffConfig(encoding: '');
    }

    public function testUnsupportedEncodingThrowsInvalidEncodingException(): void
    {
        $this->expectException(InvalidEncodingException::class);

        new HtmlDiffConfig(encoding: 'NOT-A-REAL-ENCODING-999');
    }

    public function testV21ConfigHelpersReturnNewImmutableInstances(): void
    {
        $base = new HtmlDiffConfig();

        $configured = $base
            ->withIgnoreWhitespaceDifferences()
            ->withRepeatingWordsAccuracy(0.5)
            ->withBlockExpressions(['/\$\d+(?:\.\d{2})?/'])
            ->withMergeThreshold(3)
            ->withNormalizeNbsp();

        self::assertFalse($base->ignoreWhitespaceDifferences);
        self::assertSame(0.0, $base->repeatingWordsAccuracy);
        self::assertSame([], $base->blockExpressions);
        self::assertSame(0, $base->mergeThreshold);
        self::assertFalse($base->normalizeNbsp);

        self::assertTrue($configured->ignoreWhitespaceDifferences);
        self::assertSame(0.5, $configured->repeatingWordsAccuracy);
        self::assertSame(['/\$\d+(?:\.\d{2})?/'], $configured->blockExpressions);
        self::assertSame(3, $configured->mergeThreshold);
        self::assertTrue($configured->normalizeNbsp);
    }

    public function testDetectMovesHelpersReturnNewImmutableInstances(): void
    {
        $base = new HtmlDiffConfig();
        $configured = $base->withDetectMoves()->withCssClasses(moveClass: 'moved');

        self::assertFalse($base->detectMoves);
        self::assertSame('diffmove', $base->moveClass);
        self::assertTrue($configured->detectMoves);
        self::assertSame('moved', $configured->moveClass);
        self::assertFalse($configured->withDetectMoves(false)->detectMoves);
    }

    public function testNegativeRepeatingWordsAccuracyThrowsException(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new HtmlDiffConfig(repeatingWordsAccuracy: -0.1);
    }

    public function testNegativeMergeThresholdThrowsException(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new HtmlDiffConfig(mergeThreshold: -1);
    }
}
