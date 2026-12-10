<?php

declare(strict_types=1);

namespace Suhlma\HtmlDiff\Renderer;

use Suhlma\HtmlDiff\DiffAction;
use Suhlma\HtmlDiff\HtmlDiffConfig;
use Suhlma\HtmlDiff\Operation;
use Suhlma\HtmlDiff\Tokenizer\HtmlTokenizer;

final class HtmlDiffRenderer implements HtmlDiffRendererInterface
{
    public function __construct(
        private readonly HtmlTokenizer $tokenizer,
        private readonly HtmlDiffConfig $config,
    ) {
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
        /** @var list<string> $deletedOpenTags */
        $deletedOpenTags = [];

        foreach ($operations as $operation) {
            $output .= match ($operation->action) {
                DiffAction::Equal => $this->renderEqual($operation, $oldWords, $newWords),
                DiffAction::Delete => $this->renderDelete($operation, $oldWords, $this->config->deleteClass, $openModTags, $deletedOpenTags),
                DiffAction::Insert => $this->renderInsert($operation, $newWords, $this->config->insertClass, $openModTags, $deletedOpenTags),
                DiffAction::Replace => $this->renderDelete($operation, $oldWords, $this->config->modifyClass, $openModTags, $deletedOpenTags)
                    . $this->renderInsert($operation, $newWords, $this->config->modifyClass, $openModTags, $deletedOpenTags),
            };
        }

        while ($openModTags > 0) {
            $output .= '</ins>';
            $openModTags--;
        }

        return $output;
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
     * @param list<string> $newWords
     * @param list<string> $deletedOpenTags
     */
    private function renderInsert(
        Operation $operation,
        array $newWords,
        string $cssClass,
        int &$openModTags,
        array &$deletedOpenTags,
    ): string {
        $words = array_slice($newWords, $operation->startInNew, $operation->endInNew - $operation->startInNew);

        return $this->insertTag('ins', $cssClass, $words, $openModTags, $deletedOpenTags);
    }

    /**
     * @param list<string> $oldWords
     * @param list<string> $deletedOpenTags
     */
    private function renderDelete(
        Operation $operation,
        array $oldWords,
        string $cssClass,
        int &$openModTags,
        array &$deletedOpenTags,
    ): string {
        $words = array_slice($oldWords, $operation->startInOld, $operation->endInOld - $operation->startInOld);

        return $this->insertTag('del', $cssClass, $words, $openModTags, $deletedOpenTags);
    }

    /**
     * @param list<string> $words
     * @param list<string> $deletedOpenTags
     */
    private function insertTag(
        string $tag,
        string $cssClass,
        array $words,
        int &$openModTags,
        array &$deletedOpenTags,
    ): string {
        $result = '';

        while ($words !== []) {
            $nonTags = $this->extractConsecutiveWords($words, extractTags: false);
            $specialCaseTagInjection = '';
            $specialCaseTagInjectionIsBefore = false;

            if ($nonTags !== []) {
                $result .= $this->wrapText(implode('', $nonTags), $tag, $cssClass);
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
                $workTags = $this->extractConsecutiveWords($words, extractTags: true);
                if ($tag === 'del') {
                    $workTags = $this->filterDeletedTags($workTags, $deletedOpenTags);
                }
                $result .= $specialCaseTagInjection . implode('', $workTags);
            } else {
                $workTags = $this->extractConsecutiveWords($words, extractTags: true);
                if ($tag === 'del') {
                    $workTags = $this->filterDeletedTags($workTags, $deletedOpenTags);
                }
                if (
                    isset($workTags[0])
                    && $this->tokenizer->isOpeningTag($workTags[0])
                    && !$this->tokenizer->isClosingTag($workTags[0])
                ) {
                    $workTags[0] = $this->tokenizer->addClassToOpeningTag($workTags[0], $this->config->modifyClass);
                }
                $result .= implode('', $workTags) . $specialCaseTagInjection;
            }
        }

        return $result;
    }

    /**
     * @param list<string> $tags
     * @param list<string> $deletedOpenTags
     *
     * @return list<string>
     */
    private function filterDeletedTags(array $tags, array &$deletedOpenTags): array
    {
        $filtered = [];

        foreach ($tags as $token) {
            if ($this->tokenizer->isClosingTag($token)) {
                $name = $this->extractTagName($token);
                $lastIndex = $this->findLastTagIndex($deletedOpenTags, $name);
                if ($lastIndex !== null) {
                    array_splice($deletedOpenTags, $lastIndex, 1);
                    $filtered[] = $token;
                }
                continue;
            }

            if ($this->tokenizer->isOpeningTag($token) && !$this->tokenizer->isVoidTag($token)) {
                $deletedOpenTags[] = $this->extractTagName($token);
            }

            $filtered[] = $token;
        }

        return $filtered;
    }

    private function extractTagName(string $token): string
    {
        $trimmed = trim($token, "<>/ \t\n\r\0\x0B");
        $parts = preg_split('/\s+/', $trimmed, 2);

        return strtolower($parts[0] ?? '');
    }

    /**
     * @param list<string> $stack
     */
    private function findLastTagIndex(array $stack, string $name): ?int
    {
        for ($i = count($stack) - 1; $i >= 0; $i--) {
            if ($stack[$i] === $name) {
                return $i;
            }
        }

        return null;
    }

    /**
     * @param list<string> $words
     *
     * @return list<string>
     */
    private function extractConsecutiveWords(array &$words, bool $extractTags): array
    {
        $splitIndex = null;

        foreach ($words as $index => $word) {
            $isTag = $this->tokenizer->isTag($word);
            if ($extractTags ? !$isTag : $isTag) {
                $splitIndex = $index;
                break;
            }
        }

        if ($splitIndex === null) {
            $items = $words;
            $words = [];

            return $items;
        }

        return array_splice($words, 0, $splitIndex);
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

    private function wrapText(string $text, string $tagName, string $cssClass): string
    {
        if (trim(strip_tags($text)) === '') {
            return $text;
        }

        return sprintf('<%1$s class="%2$s">%3$s</%1$s>', $tagName, $cssClass, $text);
    }
}
