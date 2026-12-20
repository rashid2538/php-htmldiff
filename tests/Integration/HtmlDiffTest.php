<?php

declare(strict_types=1);

namespace Suhlma\HtmlDiff\Tests\Integration;

use PHPUnit\Framework\TestCase;
use Suhlma\HtmlDiff\HtmlDiff;
use Suhlma\HtmlDiff\HtmlDiffConfig;

final class HtmlDiffTest extends TestCase
{
    public function testIdenticalHtmlReturnsUnchangedOutput(): void
    {
        $html = '<p>Hello <strong>world</strong>!</p>';
        $diff = new HtmlDiff($html, $html);

        self::assertSame($html, $diff->build());
        self::assertSame($html, $diff->getDifference());
    }

    public function testEmptyInputs(): void
    {
        $diff = new HtmlDiff('', '');
        self::assertSame('', $diff->build());

        $oldEmpty = new HtmlDiff('', '<p>New text</p>');
        self::assertSame('<p class="diffmod"><ins class="mod"><ins class="diffins">New text</ins></ins></p>', $oldEmpty->build());

        $newEmpty = new HtmlDiff('<p>Old text</p>', '');
        self::assertSame('<ins class="mod"><del class="diffdel">Old text</del></ins>', $newEmpty->build());
    }

    public function testWordInsertDeleteAndReplace(): void
    {
        $insert = HtmlDiff::create('<p>Hello world</p>', '<p>Hello beautiful world</p>')->build();
        self::assertSame('<p>Hello <ins class="diffins">beautiful </ins>world</p>', $insert);

        $delete = HtmlDiff::create('<p>Hello beautiful world</p>', '<p>Hello world</p>')->build();
        self::assertSame('<p>Hello <del class="diffdel">beautiful </del>world</p>', $delete);

        $replace = HtmlDiff::create('<p>Hello world</p>', '<p>Hello PHP</p>')->build();
        self::assertSame('<p>Hello <del class="diffmod">world</del><ins class="diffmod">PHP</ins></p>', $replace);
    }

    public function testAddedAndRemovedElements(): void
    {
        $added = HtmlDiff::create('<p>Line 1</p>', '<p>Line 1</p><br/><p>Line 2</p>')->build();
        self::assertSame('<p>Line 1</p><br class="diffmod"/><p><ins class="diffins">Line 2</ins></p>', $added);

        $removed = HtmlDiff::create('<ul><li>One</li><li>Two</li></ul>', '<ul><li>One</li></ul>')->build();
        self::assertSame('<ul><li>One</li><li class="diffmod"><del class="diffdel">Two</del></li></ul>', $removed);
    }

    public function testAttributeChangesKeepNewTag(): void
    {
        $old = '<a href="https://old.example.com">Visit</a>';
        $new = '<a href="https://new.example.com" title="Updated">Visit</a>';

        self::assertSame($new, HtmlDiff::create($old, $new)->build());
    }

    public function testNestedStructures(): void
    {
        $old = '<div><ul><li>One</li><li>Two</li></ul></div>';
        $new = '<div><ul><li>One</li><li>Three</li></ul></div>';

        self::assertSame(
            '<div><ul><li>One</li><li><del class="diffmod">Two</del><ins class="diffmod">Three</ins></li></ul></div>',
            HtmlDiff::create($old, $new)->build(),
        );
    }

    public function testUnicodeAndHtmlEntities(): void
    {
        $old = '<p>Héllo wörld &amp; café 🚀</p>';
        $new = '<p>Héllo 世界 &lt; café 🚀</p>';

        $result = HtmlDiff::create($old, $new)->build();

        self::assertSame(
            '<p>Héllo <del class="diffmod">wörld &amp;</del><ins class="diffmod">世界 &lt;</ins> café 🚀</p>',
            $result,
        );
    }

    public function testWhitespaceOnlyChangeDoesNotWrapEmptyIns(): void
    {
        $old = '<p>Hello world</p>';
        $new = '<p>Hello   world</p>';

        $result = HtmlDiff::create($old, $new)->build();
        self::assertStringNotContainsString('<ins', $result);
        self::assertStringNotContainsString('<del', $result);
    }

    public function testMalformedHtmlDoesNotCrash(): void
    {
        $old = '<p>Unclosed <b>bold text';
        $new = '<p>Unclosed <b>italic text';

        $result = HtmlDiff::create($old, $new)->build();
        self::assertSame('<p>Unclosed <b><del class="diffmod">bold</del><ins class="diffmod">italic</ins> text', $result);
    }

    public function testBodyExtractionAndDisableOption(): void
    {
        $old = '<html><head><title>Old</title></head><body><p>Old</p></body></html>';
        $new = '<html><head><title>New</title></head><body><p>New</p></body></html>';

        $defaultDiff = new HtmlDiff($old, $new);
        self::assertSame('<p>Old</p>', $defaultDiff->getOldHtml());
        self::assertSame('<p>New</p>', $defaultDiff->getNewHtml());
        self::assertSame('<p><del class="diffmod">Old</del><ins class="diffmod">New</ins></p>', $defaultDiff->build());

        $noBodyExtract = new HtmlDiff($old, $new, new HtmlDiffConfig(extractBody: false));
        self::assertStringContainsString('<title><del class="diffmod">Old</del><ins class="diffmod">New</ins></title>', $noBodyExtract->build());
    }

    public function testCustomCssClassesViaConfig(): void
    {
        $config = new HtmlDiffConfig(
            insertClass: 'added',
            deleteClass: 'removed',
            modifyClass: 'changed',
        );

        $result = HtmlDiff::create('<p>Hello world</p>', '<p>Hello PHP</p>', $config)->build();

        self::assertSame('<p>Hello <del class="changed">world</del><ins class="changed">PHP</ins></p>', $result);
    }

    public function testLargeDocumentPerformanceAndCorrectness(): void
    {
        $paragraphsOld = [];
        $paragraphsNew = [];

        for ($i = 1; $i <= 200; $i++) {
            $paragraphsOld[] = "<p>Paragraph {$i} with some sample content for testing.</p>";
            $paragraphsNew[] = $i === 100
                ? "<p>Paragraph {$i} with updated sample content for testing.</p>"
                : "<p>Paragraph {$i} with some sample content for testing.</p>";
        }

        $result = HtmlDiff::create(implode("\n", $paragraphsOld), implode("\n", $paragraphsNew))->build();

        self::assertStringContainsString('<del class="diffmod">some</del><ins class="diffmod">updated</ins>', $result);
        self::assertSame(1, substr_count($result, '<del '));
        self::assertSame(1, substr_count($result, '<ins '));
    }

    public function testLegacyGlobalHtmlDiffBackwardCompatibility(): void
    {
        require_once __DIR__ . '/../../HtmlDiff.php';

        $diff = new \HtmlDiff('  <p>Hello world</p>  ', '  <p>Hello PHP</p>  ', 'UTF-8');
        self::assertSame('<p>Hello world</p>', $diff->getOldHtml());
        self::assertSame('<p>Hello PHP</p>', $diff->getNewHtml());
        self::assertSame('', $diff->getDifference());

        $result = $diff->build();
        self::assertSame('<p>Hello <del class="diffmod">world</del><ins class="diffmod">PHP</ins></p>', $result);
        self::assertSame($result, $diff->getDifference());

        $match = new \HtmlDiff_Match(1, 2, 3);
        self::assertSame(4, $match->EndInOld());
        self::assertSame(5, $match->EndInNew());

        $op = new \HtmlDiff_Operation('replace', 0, 1, 0, 2);
        self::assertSame('replace', $op->Action);
    }

    public function testScriptAndStyleBlocksDoNotGetInternalDiffTags(): void
    {
        $old = '<style>div > p { color: red; }</style><p>Hello world</p><script>if (a < b) { x = 1; }</script>';
        $new = '<style>div > p { color: blue; }</style><p>Hello PHP</p><script>if (a < b) { x = 2; }</script>';

        $result = HtmlDiff::create($old, $new)->build();

        self::assertStringContainsString('<del class="diffmod"><style>div > p { color: red; }</style></del>', $result);
        self::assertStringContainsString('<ins class="diffmod"><style>div > p { color: blue; }</style></ins>', $result);
        self::assertStringContainsString('<del class="diffmod"><script>if (a < b) { x = 1; }</script></del>', $result);
        self::assertStringContainsString('<ins class="diffmod"><script>if (a < b) { x = 2; }</script></ins>', $result);
    }

    public function testHasDifferencesAndDiffStats(): void
    {
        $same = HtmlDiff::create('<p>Same</p>', '<p>Same</p>');
        self::assertFalse($same->hasDifferences());
        self::assertSame(0, $same->getStats()->insertions);
        self::assertSame(0, $same->getStats()->deletions);
        self::assertSame(0, $same->getStats()->replacements);
        self::assertSame(1, $same->getStats()->equalBlocks);

        $changed = HtmlDiff::create('<p>Hello world</p>', '<p>Hello modern PHP!</p>');
        self::assertTrue($changed->hasDifferences());
        self::assertGreaterThan(0, $changed->getStats()->replacements);
    }

    public function testDiffOutputParsesCleanlyWithDomDocument(): void
    {
        $old = '<p><i>This is</i> some sample text to <strong>demonstrate</strong>.</p><p>Line 2</p>';
        $new = '<p>This is some sample <strong>text to</strong> demonstrate.</p><br/><p>Line 2 updated</p>';

        $result = HtmlDiff::create($old, $new)->build();

        $dom = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $loaded = $dom->loadHTML('<!DOCTYPE html><html><body>' . $result . '</body></html>');
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        self::assertTrue($loaded);
        self::assertGreaterThan(0, $dom->getElementsByTagName('ins')->length);
    }

    public function testTenThousandTokenDocumentCompletesWithIterativeMatcher(): void
    {
        $oldChunks = [];
        $newChunks = [];

        for ($i = 1; $i <= 1000; $i++) {
            $oldChunks[] = "<p>Item {$i} alpha beta gamma delta epsilon.</p>";
            $newChunks[] = $i === 500
                ? "<p>Item {$i} alpha beta CHANGED delta epsilon.</p>"
                : "<p>Item {$i} alpha beta gamma delta epsilon.</p>";
        }

        $diff = HtmlDiff::create(implode("\n", $oldChunks), implode("\n", $newChunks));
        $result = $diff->build();

        self::assertTrue($diff->hasDifferences());
        self::assertStringContainsString('<del class="diffmod">gamma</del><ins class="diffmod">CHANGED</ins>', $result);
    }

    public function testMalformedAndFuzzHtmlInputsNeverFail(): void
    {
        $samples = [
            ['<<<>>>', '<<p>>hello'],
            ['<!-- unclosed comment', '<!-- closed --> text'],
            ['<a title="1 > 2 > 3">link</a>', '<a title="1 < 2">link updated</a>'],
            ['<script>var x = 1;', '<script>var x = 2;</script>'],
        ];

        foreach ($samples as [$old, $new]) {
            $result = HtmlDiff::create($old, $new)->build();
            self::assertNotSame('', $result);
        }
    }

    public function testDoesNotAnchorOnSingleWhitespaceTokens(): void
    {
        $result = HtmlDiff::create('Lot of words', 'not very many letters')->build();

        self::assertSame('<del class="diffmod">Lot of words</del><ins class="diffmod">not very many letters</ins>', $result);
    }

    public function testMovingTextAcrossAnchorBoundaryProducesBalancedTags(): void
    {
        $movedOut = HtmlDiff::create(
            'Check <a href="http://google.com">this out</a>.',
            'Check <a href="http://google.com">this</a> out.',
        )->build();
        self::assertSame('Check <a href="http://google.com">this</a> out.', $movedOut);

        $movedIn = HtmlDiff::create(
            'Check <a href="http://google.com">this</a> out.',
            'Check <a href="http://google.com">this out</a>.',
        )->build();
        self::assertSame('Check <a href="http://google.com">this out</a>.', $movedIn);
    }

    public function testHighlightAttributeChangesOption(): void
    {
        $config = (new HtmlDiffConfig())->withHighlightAttributeChanges();
        $result = HtmlDiff::create('<a href="http://a.com">link</a>', '<a href="http://b.com">link</a>', $config)->build();

        self::assertSame('<a href="http://b.com" class="diffmod">link</a>', $result);
    }

    public function testBlockExpressionsKeepAtomicTokensIntact(): void
    {
        $config = (new HtmlDiffConfig())->withBlockExpressions(['/\$\d+(?:\.\d{2})?/']);
        $result = HtmlDiff::create('<p>Price: $19.99</p>', '<p>Price: $25.50</p>', $config)->build();

        self::assertSame('<p>Price: <del class="diffmod">$19.99</del><ins class="diffmod">$25.50</ins></p>', $result);
    }

    public function testIgnoreWhitespaceDifferencesAndNormalizeNbsp(): void
    {
        $config = (new HtmlDiffConfig())
            ->withIgnoreWhitespaceDifferences()
            ->withNormalizeNbsp();

        $diff = HtmlDiff::create('<p>Hello   world</p>', '<p>Hello&nbsp;world</p>', $config);
        $result = $diff->build();

        self::assertFalse($diff->hasDifferences());
        self::assertSame('<p>Hello&nbsp;world</p>', $result);
    }

    public function testMergeThresholdCoalescesNearbyChanges(): void
    {
        $config = (new HtmlDiffConfig())->withMergeThreshold(3);
        $result = HtmlDiff::create(
            '<p>The quick brown fox</p>',
            '<p>The fast brown wolf</p>',
            $config,
        )->build();

        self::assertSame('<p>The <del class="diffmod">quick brown fox</del><ins class="diffmod">fast brown wolf</ins></p>', $result);
    }

    public function testRepeatingWordsAccuracyFiltersFrequentTokens(): void
    {
        $config = (new HtmlDiffConfig())->withRepeatingWordsAccuracy(0.2);
        $result = HtmlDiff::create(
            '<p>a a a a a a b</p>',
            '<p>a a a a a a c</p>',
            $config,
        )->build();

        self::assertStringContainsString('<del class="diffmod">', $result);
        self::assertStringContainsString('<ins class="diffmod">', $result);
    }

    public function testRemovingTableRowKeepsTableStructureValid(): void
    {
        $result = HtmlDiff::create(
            '<table><tr><td>A</td><td>B</td></tr><tr><td>C</td><td>D</td></tr></table>',
            '<table><tr><td>A</td><td>X</td></tr></table>',
        )->build();

        self::assertSame(
            '<table><tr><td>A</td><td><del class="diffmod">B</del><ins class="diffmod">X</ins></td></tr>'
            . '<tr class="diffdel"><td><del class="diffdel">C</del></td><td><del class="diffdel">D</del></td></tr></table>',
            $result,
        );
    }

    public function testChangingTagTypeKeepsWrapperProperlyNested(): void
    {
        $result = HtmlDiff::create('<p>Hello world</p>', '<h2>Hello world</h2>')->build();

        self::assertSame('<h2 class="diffmod">Hello world</h2>', $result);
    }

    public function testStructuralChangesAlwaysProduceWellNestedTags(): void
    {
        $cases = [
            ['<table><tr><td>A</td><td>B</td></tr><tr><td>C</td><td>D</td></tr></table>', '<table><tr><td>A</td><td>X</td></tr></table>'],
            ['<table><tr><td>A</td><td>X</td></tr></table>', '<table><tr><td>A</td><td>B</td></tr><tr><td>C</td><td>D</td></tr></table>'],
            ['<p>Hello world</p>', '<h2>Hello world</h2>'],
            ['<p>Hello <strong>big</strong> world</p>', '<div>Hello big <em>world</em></div>'],
            ['<p>One</p><p>Two</p>', '<p>One Two</p>'],
            ['<p>One Two</p>', '<p>One</p><p>Two</p>'],
            ['<ul><li>One</li><li>Two</li><li>Three</li></ul>', '<ol><li>One</li><li>Three</li><li>Four</li></ol>'],
            ['<div><p>a <b>b</b></p><table><tr><td>x</td></tr></table></div>', '<div><table><tr><td>x y</td></tr></table><p>a</p></div>'],
        ];

        foreach ($cases as [$old, $new]) {
            $result = HtmlDiff::create($old, $new)->build();
            self::assertTrue(self::isWellNested($result), "Misnested output for {$old} -> {$new}: {$result}");
        }
    }

    public function testTableColumnInsertedOrRemovedIsAlignedAcrossRows(): void
    {
        $old = '<table><tr><th>Name</th><th>Price</th></tr><tr><td>Apple</td><td>1</td></tr><tr><td>Pear</td><td>2</td></tr></table>';
        $new = '<table><tr><th>Name</th><th>Colour</th><th>Price</th></tr><tr><td>Apple</td><td>Red</td><td>1</td></tr><tr><td>Pear</td><td>Green</td><td>2</td></tr></table>';

        self::assertSame(
            '<table><tr><th>Name</th><th class="diffins"><ins class="diffins">Colour</ins></th><th>Price</th></tr>'
            . '<tr><td>Apple</td><td class="diffins"><ins class="diffins">Red</ins></td><td>1</td></tr>'
            . '<tr><td>Pear</td><td class="diffins"><ins class="diffins">Green</ins></td><td>2</td></tr></table>',
            HtmlDiff::create($old, $new)->build(),
        );

        self::assertSame(
            '<table><tr><th>Name</th><th class="diffdel"><del class="diffdel">Colour</del></th><th>Price</th></tr>'
            . '<tr><td>Apple</td><td class="diffdel"><del class="diffdel">Red</del></td><td>1</td></tr>'
            . '<tr><td>Pear</td><td class="diffdel"><del class="diffdel">Green</del></td><td>2</td></tr></table>',
            HtmlDiff::create($new, $old)->build(),
        );
    }

    public function testTableColumnChangeCombinedWithCellEdit(): void
    {
        $result = HtmlDiff::create(
            '<table><tr><td>Apple</td><td>1</td></tr></table>',
            '<table><tr><td>Apple</td><td>Red</td><td>3</td></tr></table>',
        )->build();

        self::assertSame(
            '<table><tr><td>Apple</td><td class="diffins"><ins class="diffins">Red</ins></td><td><del class="diffmod">1</del><ins class="diffmod">3</ins></td></tr></table>',
            $result,
        );
    }

    public function testDetectMovesLinksDeletedAndInsertedCopies(): void
    {
        $old = 'One two three four. Five six seven eight.';
        $new = 'Five six seven eight. One two three four.';
        $config = (new HtmlDiffConfig())->withDetectMoves();

        self::assertSame(
            '<ins class="diffins diffmove" data-move="1">Five six seven eight. </ins>One two three four.'
            . '<del class="diffdel diffmove" data-move="1"> Five six seven eight.</del>',
            HtmlDiff::create($old, $new, $config)->build(),
        );

        // Off by default, and short fragments are never treated as moves.
        self::assertStringNotContainsString('diffmove', HtmlDiff::create($old, $new)->build());
        self::assertStringNotContainsString('diffmove', HtmlDiff::create('<p>x</p><p>the end</p>', '<p>the end</p><p>x</p>', $config)->build());
    }

    public function testDetectMovesPairsEachCopyOnceWithItsOwnId(): void
    {
        $config = (new HtmlDiffConfig())->withDetectMoves()->withCssClasses(moveClass: 'moved');
        $result = HtmlDiff::create(
            '<p>Apples are crisp and red.</p><p>This long first section stays exactly where it is.</p>'
            . '<p>Oranges taste sweet today.</p><p>This long second section also stays where it is.</p>',
            '<p>This long first section stays exactly where it is.</p><p>Apples are crisp and red.</p>'
            . '<p>This long second section also stays where it is.</p><p>Oranges taste sweet today.</p>',
            $config,
        )->build();

        self::assertSame(2, substr_count($result, 'data-move="1"'));
        self::assertSame(2, substr_count($result, 'data-move="2"'));
        self::assertStringContainsString('class="diffdel moved"', $result);
        self::assertStringContainsString('class="diffins moved"', $result);
        self::assertTrue(self::isWellNested($result), $result);
    }

    public function testLegacyFallbackLoaderRequiresEverySourceFile(): void
    {
        $root = dirname(__DIR__, 2);
        $loader = (string) file_get_contents($root . '/HtmlDiff.php');
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . '/src', \FilesystemIterator::SKIP_DOTS));

        foreach ($files as $file) {
            self::assertInstanceOf(\SplFileInfo::class, $file);
            $relative = substr($file->getPathname(), strlen($root));
            self::assertStringContainsString("__DIR__ . '{$relative}'", $loader, "{$relative} is missing from the no-Composer loader in HtmlDiff.php");
        }
    }

    public function testRandomStructuralDiffsAreWellNestedAndKeepNewText(): void
    {
        mt_srand(20261220);
        $detectMoves = (new HtmlDiffConfig())->withDetectMoves();

        for ($i = 0; $i < 300; $i++) {
            $old = self::randomHtml();
            $new = mt_rand(0, 1) === 1 ? self::randomHtml() : self::mutate($old);
            $result = HtmlDiff::create($old, $new, $i % 2 === 0 ? 'UTF-8' : $detectMoves)->build();

            self::assertTrue(self::isWellNested($result), "Misnested output for {$old} -> {$new}: {$result}");

            // Dropping every <del> must leave exactly the new document's text.
            $withoutDeleted = (string) preg_replace('/<del\b[^>]*>.*?<\/del>/s', '', $result);
            self::assertSame(self::text($new), self::text($withoutDeleted), "Text mismatch for {$old} -> {$new}: {$result}");
        }
    }

    private static function randomHtml(int $depth = 0): string
    {
        $words = ['alpha', 'beta', 'gamma', 'delta', 'x', 'y'];
        $tags = ['p', 'div', 'strong', 'em', 'b', 'h2', 'a', 'ul', 'table'];
        $html = '';

        for ($n = mt_rand(1, 3); $n > 0; $n--) {
            if ($depth >= 3 || mt_rand(0, 2) !== 0) {
                $html .= $words[array_rand($words)] . ' ';
                continue;
            }
            $tag = $tags[array_rand($tags)];
            $html .= match ($tag) {
                'table' => '<table>' . implode('', array_map(
                    static fn (): string => '<tr><td>' . self::randomHtml($depth + 2) . '</td><td>' . $words[array_rand($words)] . '</td></tr>',
                    range(1, mt_rand(1, 3)),
                )) . '</table>',
                'ul' => '<ul>' . implode('', array_map(
                    static fn (): string => '<li>' . self::randomHtml($depth + 2) . '</li>',
                    range(1, mt_rand(1, 3)),
                )) . '</ul>',
                default => "<{$tag}>" . self::randomHtml($depth + 1) . "</{$tag}>",
            };
        }

        return $html;
    }

    private static function mutate(string $html): string
    {
        return match (mt_rand(0, 4)) {
            0 => (string) preg_replace('/\bbeta\b/', 'zeta', $html, 1),
            4 => (string) preg_replace('/<tr><td>/', '<tr><td>new cell</td><td>', $html),
            1 => (string) preg_replace('/<tr>.*?<\/tr>/', '', $html, 1),
            2 => (string) preg_replace('/<\/li>/', '</li><li>new item</li>', $html, 1),
            default => (string) preg_replace('/<(\/?)p>/', '<$1h2>', $html),
        };
    }

    private static function text(string $html): string
    {
        return trim((string) preg_replace('/\s+/', ' ', strip_tags((string) preg_replace('/<[^>]+>/', ' $0 ', $html))));
    }

    private static function isWellNested(string $html): bool
    {
        preg_match_all('/<(\/?)([a-z][a-z0-9]*)[^>]*?(\/?)>/i', $html, $matches, PREG_SET_ORDER);
        $void = ['br', 'hr', 'img', 'input', 'meta', 'link', 'col', 'area', 'base', 'embed', 'source', 'track', 'wbr'];
        $stack = [];

        foreach ($matches as [, $closing, $name, $selfClosing]) {
            $name = strtolower($name);
            if ($selfClosing === '/' || in_array($name, $void, true)) {
                continue;
            }
            if ($closing === '') {
                $stack[] = $name;
            } elseif (array_pop($stack) !== $name) {
                return false;
            }
        }

        return $stack === [];
    }

    public function testRemovingListItemKeepsItemStructure(): void
    {
        $result = HtmlDiff::create(
            '<ul><li>One</li><li>Two</li><li>Three</li></ul>',
            '<ul><li>One</li><li>Three</li><li>Four</li></ul>',
        )->build();

        self::assertSame(
            '<ul><li>One</li><li class="diffmod"><del class="diffdel">Two</del></li><li>Three</li><li class="diffmod"><ins class="diffins">Four</ins></li></ul>',
            $result,
        );
    }

    public function testChangedImageSourceIsShownAsDeleteAndInsert(): void
    {
        $changed = HtmlDiff::create('<p>Logo <img src="a.png"> here</p>', '<p>Logo <img src="b.png"> here</p>')->build();
        self::assertSame(
            '<p>Logo <del class="diffmod"><img src="a.png"></del><ins class="diffmod"><img src="b.png"></ins> here</p>',
            $changed,
        );

        $added = HtmlDiff::create('<p>x</p>', '<p>x <img src="b.png"></p>')->build();
        self::assertSame('<p>x <ins class="diffins"><img src="b.png"></ins></p>', $added);

        $sameSource = '<p>x <img alt="b" src="a.png"></p>';
        self::assertSame($sameSource, HtmlDiff::create('<p>x <img src="a.png" alt="a"></p>', $sameSource)->build());
    }

    public function testNewLinkAroundExistingWordIsMarked(): void
    {
        $result = HtmlDiff::create('Some text without link', "Some text with <a href='test.php'>link</a>")->build();

        self::assertSame(
            'Some text <del class="diffmod">without </del><ins class="diffmod">with </ins><a href=\'test.php\' class="diffmod">link</a>',
            $result,
        );
    }

    public function testTableRowInsertedInMiddleIsMarkedAsRow(): void
    {
        $result = HtmlDiff::create(
            '<table><tbody><tr><td>1</td><td>Apple</td></tr><tr><td>3</td><td>Cherry</td></tr></tbody></table>',
            '<table><tbody><tr><td>1</td><td>Apple</td></tr><tr><td>2</td><td>Banana</td></tr><tr><td>3</td><td>Cherry</td></tr></tbody></table>',
        )->build();

        self::assertSame(
            '<table><tbody><tr><td>1</td><td>Apple</td></tr>'
            . '<tr class="diffins"><td><ins class="diffins">2</ins></td><td><ins class="diffins">Banana</ins></td></tr>'
            . '<tr><td>3</td><td>Cherry</td></tr></tbody></table>',
            $result,
        );
    }

    public function testWholeTableAddedOrRemovedIsMarkedPerRow(): void
    {
        $table = '<table><tr><td>a</td></tr></table>';

        self::assertSame(
            '<p>x</p><table class="diffins"><tr class="diffins"><td><ins class="diffins">a</ins></td></tr></table>',
            HtmlDiff::create('<p>x</p>', '<p>x</p>' . $table)->build(),
        );
        self::assertSame(
            '<p>x</p><table class="diffdel"><tr class="diffdel"><td><del class="diffdel">a</del></td></tr></table>',
            HtmlDiff::create('<p>x</p>' . $table, '<p>x</p>')->build(),
        );
    }

    public function testTableCellChangesAreDiffedPerCellIncludingNestedTables(): void
    {
        $old = '<table><tr><td>Name</td><td><table><tr><td>old value</td></tr></table></td></tr></table>';
        $new = '<table><tr><td>Name</td><td><table><tr><td>new value</td></tr></table></td></tr></table>';

        self::assertSame(
            '<table><tr><td>Name</td><td><table><tr><td><del class="diffmod">old</del><ins class="diffmod">new</ins> value</td></tr></table></td></tr></table>',
            HtmlDiff::create($old, $new)->build(),
        );
        self::assertSame($new, HtmlDiff::create($new, $new)->build());
    }

    public function testTableColumnChangeStaysWellNested(): void
    {
        $result = HtmlDiff::create(
            '<table><tr><td>a</td><td>b</td></tr><tr><td>c</td><td>d</td></tr></table>',
            '<table><tr><td>a</td><td>b</td><td>e</td></tr><tr><td>c</td><td>d</td><td>f</td></tr></table>',
        )->build();

        self::assertTrue(self::isWellNested($result), $result);
        self::assertStringContainsString('<ins class="diffins">e</ins>', $result);
        self::assertStringContainsString('<ins class="diffins">f</ins>', $result);
    }
}
