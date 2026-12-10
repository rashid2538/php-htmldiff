<?php

declare(strict_types=1);

namespace Suhlma\HtmlDiff\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Suhlma\HtmlDiff\Tokenizer\HtmlTokenizer;

final class HtmlTokenizerTest extends TestCase
{
    private HtmlTokenizer $tokenizer;

    protected function setUp(): void
    {
        $this->tokenizer = new HtmlTokenizer();
    }

    public function testTokenizeEmptyStringReturnsEmptyArray(): void
    {
        self::assertSame([], $this->tokenizer->tokenize(''));
    }

    public function testTokenizePlainTextAndWhitespace(): void
    {
        $tokens = $this->tokenizer->tokenize('Hello   world!');

        self::assertSame(['Hello', '   ', 'world', '!'], $tokens);
    }

    public function testTokenizeHtmlTagsAndText(): void
    {
        $tokens = $this->tokenizer->tokenize('<p class="intro">Hello <strong>world</strong></p>');

        self::assertSame(
            ['<p class="intro">', 'Hello', ' ', '<strong>', 'world', '</strong>', '</p>'],
            $tokens,
        );
    }

    public function testTokenizeTagWithGreaterThanInsideQuotedAttribute(): void
    {
        $tokens = $this->tokenizer->tokenize('<a title="1 > 0" href="#">click</a>');

        self::assertSame(['<a title="1 > 0" href="#">', 'click', '</a>'], $tokens);
    }

    public function testTokenizePreservesHtmlEntitiesAsSingleTokens(): void
    {
        $tokens = $this->tokenizer->tokenize('A &amp; B &#169; C');

        self::assertSame(['A', ' ', '&amp;', ' ', 'B', ' ', '&#169;', ' ', 'C'], $tokens);
    }

    public function testTokenizeUnicodeAndEmojis(): void
    {
        $tokens = $this->tokenizer->tokenize('Café naïve 日本語 🚀');

        self::assertSame(['Café', ' ', 'naïve', ' ', '日本語', ' ', '🚀'], $tokens);
    }

    public function testTagClassificationHelpers(): void
    {
        self::assertTrue($this->tokenizer->isTag('<p>'));
        self::assertTrue($this->tokenizer->isTag('</p>'));
        self::assertFalse($this->tokenizer->isTag('hello'));

        self::assertTrue($this->tokenizer->isOpeningTag('<p class="a">'));
        self::assertFalse($this->tokenizer->isOpeningTag('</p>'));

        self::assertTrue($this->tokenizer->isClosingTag('</p>'));
        self::assertFalse($this->tokenizer->isClosingTag('<p>'));

        self::assertTrue($this->tokenizer->isSelfClosingTag('<br/>'));
        self::assertTrue($this->tokenizer->isSelfClosingTag('<img src="a.png" />'));
        self::assertFalse($this->tokenizer->isSelfClosingTag('<p>'));
    }

    public function testStripTagAttributesNormalizesTagName(): void
    {
        self::assertSame('<a>', $this->tokenizer->stripTagAttributes('<A href="https://example.com" title="x">'));
        self::assertSame('<br>', $this->tokenizer->stripTagAttributes('<br/>'));
        self::assertSame('<p>', $this->tokenizer->stripTagAttributes("<p\nclass=\"foo\">"));
    }

    public function testAddClassToOpeningTagHandlesAllCases(): void
    {
        self::assertSame('<p class="diffmod">', $this->tokenizer->addClassToOpeningTag('<p>', 'diffmod'));
        self::assertSame('<p class="diffmod lead">', $this->tokenizer->addClassToOpeningTag('<p class="lead">', 'diffmod'));
        self::assertSame("<p class='diffmod lead'>", $this->tokenizer->addClassToOpeningTag("<p class='lead'>", 'diffmod'));
        self::assertSame('<br class="diffmod"/>', $this->tokenizer->addClassToOpeningTag('<br/>', 'diffmod'));
        self::assertSame('<img src="a.png" class="diffmod"/>', $this->tokenizer->addClassToOpeningTag('<img src="a.png" />', 'diffmod'));
    }

    public function testTokenizePreservesHtmlCommentsAsAtomicTokens(): void
    {
        $tokens = $this->tokenizer->tokenize('<p>Hi</p><!-- keep <b>me</b> intact --><p>Bye</p>');

        self::assertSame(['<p>', 'Hi', '</p>', '<!-- keep <b>me</b> intact -->', '<p>', 'Bye', '</p>'], $tokens);
    }

    public function testTokenizePreservesScriptAndStyleAsAtomicTokens(): void
    {
        $tokens = $this->tokenizer->tokenize('<style>div > p { color: red; }</style><p>Text</p><script>if (a < b) { alert(1); }</script>');

        self::assertSame([
            '<style>div > p { color: red; }</style>',
            '<p>',
            'Text',
            '</p>',
            '<script>if (a < b) { alert(1); }</script>',
        ], $tokens);
    }

    public function testIsVoidTagDetectsHtml5VoidAndSelfClosingElements(): void
    {
        self::assertTrue($this->tokenizer->isVoidTag('<br>'));
        self::assertTrue($this->tokenizer->isVoidTag('<br/>'));
        self::assertTrue($this->tokenizer->isVoidTag('<img src="a.png">'));
        self::assertTrue($this->tokenizer->isVoidTag('<hr class="sep">'));
        self::assertFalse($this->tokenizer->isVoidTag('<p>'));
        self::assertFalse($this->tokenizer->isVoidTag('</p>'));
    }

    public function testTokenizeWithBlockExpressionsKeepsMatchesAtomic(): void
    {
        $tokens = $this->tokenizer->tokenize(
            'Date: 2026-12-10, Price: $19.99',
            'UTF-8',
            ['/\d{4}-\d{2}-\d{2}/', '/\$\d+(?:\.\d{2})?/'],
        );

        self::assertSame(['Date', ':', ' ', '2026-12-10', ',', ' ', 'Price', ':', ' ', '$19.99'], $tokens);
    }

    public function testTokenizeWithNormalizeNbspMergesAdjacentWhitespace(): void
    {
        $tokens = $this->tokenizer->tokenize('Hello &nbsp; world', 'UTF-8', [], true);

        self::assertSame(['Hello', ' &nbsp; ', 'world'], $tokens);
    }
}
