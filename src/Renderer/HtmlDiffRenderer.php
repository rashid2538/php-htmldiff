<?php

declare(strict_types=1);

namespace Suhlma\HtmlDiff\Renderer;

use Suhlma\HtmlDiff\DiffAction;
use Suhlma\HtmlDiff\HtmlDiff;
use Suhlma\HtmlDiff\HtmlDiffConfig;
use Suhlma\HtmlDiff\Operation;
use Suhlma\HtmlDiff\Tokenizer\HtmlTokenizer;

final class HtmlDiffRenderer implements HtmlDiffRendererInterface
{
    private readonly TableDiffer $tableDiffer;

    public function __construct(
        private readonly HtmlTokenizer $tokenizer,
        private readonly HtmlDiffConfig $config,
        ?TableDiffer $tableDiffer = null,
    ) {
        $this->tableDiffer = $tableDiffer ?? new TableDiffer(
            $tokenizer,
            $config,
            static fn (string $old, string $new): string => (new HtmlDiff($old, $new, $config))->build(),
        );
    }

    /**
     * @param list<Operation> $operations
     * @param list<string> $oldWords
     * @param list<string> $newWords
     */
    public function render(array $operations, array $oldWords, array $newWords): string
    {
        $output = '';
        $openModTags = 0;

        foreach ($operations as $operation) {
            $output .= match ($operation->action) {
                DiffAction::Equal => $this->renderEqual($operation, $oldWords, $newWords),
                DiffAction::Delete => $this->renderDelete($operation, $oldWords, $this->config->deleteClass, $openModTags),
                DiffAction::Insert => $this->renderInsert($operation, $newWords, $this->config->insertClass, $openModTags),
                DiffAction::Replace => $this->renderReplace($operation, $oldWords, $newWords, $openModTags),
            };
        }

        while ($openModTags > 0) {
            $output .= '</ins>';
            $openModTags--;
        }

        return $this->fixWrapperNesting($output);
    }

    /**
     * @param list<string> $oldWords
     * @param list<string> $newWords
     */
    private function renderEqual(Operation $operation, array $oldWords, array $newWords): string
    {
        $output = '';
        $length = $operation->endInNew - $operation->startInNew;

        for ($offset = 0; $offset < $length; $offset++) {
            $newWord = $newWords[$operation->startInNew + $offset];
            if ($this->config->highlightAttributeChanges) {
                $oldWord = $oldWords[$operation->startInOld + $offset];
                if ($oldWord !== $newWord && $this->tokenizer->isOpeningTag($newWord)) {
                    $newWord = $this->tokenizer->addClassToOpeningTag($newWord, $this->config->modifyClass);
                }
            }
            $output .= $newWord;
        }

        return $output;
    }

    /**
     * Tables on both sides of a replacement are paired in order and diffed row by row;
     * the stretches between them are rendered as ordinary replacements.
     *
     * @param list<string> $oldWords
     * @param list<string> $newWords
     */
    private function renderReplace(Operation $operation, array $oldWords, array $newWords, int &$openModTags): string
    {
        $oldTables = $this->tableIndexes($oldWords, $operation->startInOld, $operation->endInOld);
        $newTables = $this->tableIndexes($newWords, $operation->startInNew, $operation->endInNew);
        $pairs = [];
        for ($k = 0; $k < min(count($oldTables), count($newTables)); $k++) {
            $pairs[] = [$oldTables[$k], $newTables[$k]];
        }

        $output = '';
        $oldPos = $operation->startInOld;
        $newPos = $operation->startInNew;

        foreach ([...$pairs, [$operation->endInOld, $operation->endInNew]] as [$oldTable, $newTable]) {
            $gap = $pairs === []
                ? $operation
                : new Operation(DiffAction::Replace, $oldPos, $oldTable, $newPos, $newTable);
            if ($oldTable > $oldPos) {
                $output .= $this->renderDelete($gap, $oldWords, $newTable > $newPos ? $this->config->modifyClass : $this->config->deleteClass, $openModTags);
            }
            if ($newTable > $newPos) {
                $output .= $this->renderInsert($gap, $newWords, $oldTable > $oldPos ? $this->config->modifyClass : $this->config->insertClass, $openModTags);
            }
            if ($oldTable < $operation->endInOld) {
                $output .= $this->tableDiffer->diff($oldWords[$oldTable], $newWords[$newTable]);
            }
            $oldPos = $oldTable + 1;
            $newPos = $newTable + 1;
        }

        return $output;
    }

    /**
     * @param list<string> $words
     *
     * @return list<int>
     */
    private function tableIndexes(array $words, int $start, int $end): array
    {
        $indexes = [];
        for ($i = $start; $i < $end; $i++) {
            if ($this->tokenizer->isTableToken($words[$i])) {
                $indexes[] = $i;
            }
        }

        return $indexes;
    }

    /**
     * @param list<string> $newWords
     */
    private function renderInsert(
        Operation $operation,
        array $newWords,
        string $cssClass,
        int &$openModTags,
    ): string {
        $words = array_slice($newWords, $operation->startInNew, $operation->endInNew - $operation->startInNew);

        ['cssClass' => $cssClass, 'attributes' => $attributes] = $this->moveMarkup($operation->newMoveId, $cssClass);

        return $this->insertTag('ins', $cssClass, $words, $openModTags, $attributes);
    }

    /**
     * @param list<string> $oldWords
     */
    private function renderDelete(
        Operation $operation,
        array $oldWords,
        string $cssClass,
        int &$openModTags,
    ): string {
        $words = array_slice($oldWords, $operation->startInOld, $operation->endInOld - $operation->startInOld);

        ['cssClass' => $cssClass, 'attributes' => $attributes] = $this->moveMarkup($operation->oldMoveId, $cssClass);

        return $this->insertTag('del', $cssClass, $this->stripUnbalancedStructuralTags($words), $openModTags, $attributes);
    }

    /**
     * @return array{cssClass: string, attributes: string}
     */
    private function moveMarkup(?int $moveId, string $cssClass): array
    {
        if ($moveId === null) {
            return ['cssClass' => $cssClass, 'attributes' => ''];
        }

        return [
            'cssClass' => $cssClass . ' ' . $this->config->moveClass,
            'attributes' => ' data-move="' . $moveId . '"',
        ];
    }

    /**
     * @param list<string> $words
     */
    private function insertTag(
        string $tag,
        string $cssClass,
        array $words,
        int &$openModTags,
        string $attributes = '',
    ): string {
        $result = '';

        while ($words !== []) {
            if ($this->tokenizer->isTableToken($words[0])) {
                $result .= $this->tableDiffer->renderWhole($words[0], deleted: $tag === 'del');
                array_shift($words);
                continue;
            }

            $nonTags = $this->extractText($words);
            $specialCaseTagInjection = '';
            $specialCaseTagInjectionIsBefore = false;

            if ($nonTags !== []) {
                $result .= $this->wrapText(implode('', $nonTags), $tag, $cssClass, $attributes);
                continue;
            }

            $firstWord = $words[0];

            if ($this->matchesSpecialCaseOpeningTag($firstWord)) {
                $specialCaseTagInjection = '<ins class="' . $this->config->modTagClass . '">';
                $openModTags++;
                if ($tag === 'del') {
                    array_shift($words);
                }
            } elseif (in_array($firstWord, $this->config->specialCaseClosingTags, true)) {
                if ($openModTags > 0) {
                    $specialCaseTagInjection = '</ins>';
                    $specialCaseTagInjectionIsBefore = true;
                    $openModTags--;
                }
                if ($tag === 'del') {
                    array_shift($words);
                }
            }

            if ($words === [] && $specialCaseTagInjection === '') {
                break;
            }

            if ($specialCaseTagInjectionIsBefore) {
                $workTags = $this->extractTagRun($words, $tag === 'del');
                $result .= $specialCaseTagInjection . implode('', $workTags);
            } else {
                $workTags = $this->extractTagRun($words, $tag === 'del');
                if (
                    isset($workTags[0])
                    && $this->tokenizer->isOpeningTag($workTags[0])
                    && !$this->isImage($workTags[0])
                ) {
                    $workTags[0] = $this->tokenizer->addClassToOpeningTag($workTags[0], $this->config->modifyClass);
                }
                foreach ($workTags as $index => $workTag) {
                    // Images are content: show them as inserted/deleted like text.
                    if ($this->isImage($workTag)) {
                        $workTags[$index] = sprintf('<%1$s class="%2$s"%4$s>%3$s</%1$s>', $tag, $cssClass, $workTag, $attributes);
                    }
                }
                $result .= implode('', $workTags) . $specialCaseTagInjection;
            }
        }

        return $result;
    }

    /**
     * Old-side tags in a deleted run are only safe to emit when the run is self-contained.
     * Otherwise they would splice old structure (e.g. a removed `<tr>`) into the new document,
     * so its tags are replaced by a single space and only the text is shown as deleted.
     *
     * @param list<string> $words
     *
     * @return list<string>
     */
    private function stripUnbalancedStructuralTags(array $words): array
    {
        if ($this->tokenizer->isBalanced($words)) {
            return $words;
        }

        $result = [];
        $pendingSpace = false;

        foreach ($words as $word) {
            if ($this->isStructuralTag($word)) {
                $pendingSpace = true;
                continue;
            }
            if ($pendingSpace && $result !== []) {
                $result[] = ' ';
            }
            $pendingSpace = false;
            $result[] = $word;
        }

        return $result;
    }

    private function isStructuralTag(string $word): bool
    {
        return $this->tokenizer->isTag($word) && !$this->tokenizer->isVoidTag($word);
    }

    /**
     * Keeps `<ins>`/`<del>` wrappers properly nested around new-side tags: a wrapper close that
     * arrives while an inner element is open is deferred until that element closes, a wrapper
     * still open when its parent closes is closed first, and orphan wrapper closes are dropped.
     */
    private function fixWrapperNesting(string $html): string
    {
        $output = '';
        /** @var list<string> $names */
        $names = [];
        /** @var list<bool> $deferred */
        $deferred = [];

        foreach ($this->tokenizer->tokenize($html, $this->config->encoding) as $token) {
            if (!$this->tokenizer->isTag($token) || $this->tokenizer->isVoidTag($token)) {
                $output .= $token;
                continue;
            }

            $name = $this->extractTagName($token);

            if ($this->tokenizer->isOpeningTag($token)) {
                $names[] = $name;
                $deferred[] = false;
                $output .= $token;
                continue;
            }

            $index = null;
            for ($i = count($names) - 1; $i >= 0; $i--) {
                if ($names[$i] === $name && !$deferred[$i]) {
                    $index = $i;
                    break;
                }
            }

            if ($index === null) {
                if ($name !== 'ins' && $name !== 'del') {
                    $output .= $token;
                }
                continue;
            }

            if ($index !== count($names) - 1 && ($name === 'ins' || $name === 'del')) {
                $deferred[$index] = true;
                continue;
            }

            // Anything still open above the match is implicitly closed (browser semantics);
            // ins/del wrappers among them get an explicit close so nesting stays valid.
            for ($i = count($names) - 1; $i > $index; $i--) {
                if ($deferred[$i] || $names[$i] === 'ins' || $names[$i] === 'del') {
                    $output .= '</' . $names[$i] . '>';
                }
            }
            $names = array_slice($names, 0, $index);
            $deferred = array_slice($deferred, 0, $index);
            $output .= $token;

            while ($deferred !== [] && $deferred[count($deferred) - 1]) {
                array_pop($deferred);
                $output .= '</' . array_pop($names) . '>';
            }
        }

        for ($i = count($names) - 1; $i >= 0; $i--) {
            if ($deferred[$i]) {
                $output .= '</' . $names[$i] . '>';
            }
        }

        return $output;
    }

    private function isImage(string $token): bool
    {
        return preg_match('/^<img(?:\s|\/|>)/i', $token) === 1;
    }

    private function extractTagName(string $token): string
    {
        $trimmed = trim($token, "<>/ \t\n\r\0\x0B");
        $parts = preg_split('/\s+/', $trimmed, 2);

        return strtolower($parts[0] ?? '');
    }

    /**
     * @param list<string> $words
     *
     * @return list<string>
     */
    /**
     * Extracts consecutive tags. For `del` the run stops at the next special-case tag, so every
     * deleted special tag is consumed by its own `<ins class="mod">` handling instead of being
     * emitted raw (which left orphan closers such as the `</p>` in `</b></p>`).
     *
     * @param list<string> $words
     *
     * @return list<string>
     */
    private function extractTagRun(array &$words, bool $stopAtSpecial): array
    {
        $length = 0;

        foreach ($words as $word) {
            if (!$this->tokenizer->isTag($word)) {
                break;
            }
            if (
                $stopAtSpecial
                && ($this->matchesSpecialCaseOpeningTag($word) || in_array($word, $this->config->specialCaseClosingTags, true))
            ) {
                break;
            }
            $length++;
        }

        return array_splice($words, 0, $length);
    }

    /**
     * @param list<string> $words
     *
     * @return list<string>
     */
    private function extractText(array &$words): array
    {
        $length = 0;
        while (
            isset($words[$length])
            && !$this->tokenizer->isTag($words[$length])
            && !$this->tokenizer->isTableToken($words[$length])
        ) {
            $length++;
        }

        return array_splice($words, 0, $length);
    }

    private function matchesSpecialCaseOpeningTag(string $token): bool
    {
        foreach ($this->config->specialCaseOpeningTagPatterns as $pattern) {
            if (preg_match($pattern, $token) === 1) {
                return true;
            }
        }

        return false;
    }

    private function wrapText(string $text, string $tagName, string $cssClass, string $attributes = ''): string
    {
        if (trim(strip_tags($text)) === '') {
            return $text;
        }

        return sprintf('<%1$s class="%2$s"%4$s>%3$s</%1$s>', $tagName, $cssClass, $text, $attributes);
    }
}
