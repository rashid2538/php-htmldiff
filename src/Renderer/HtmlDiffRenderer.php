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

        foreach ($operations as $operation) {
            $output .= match ($operation->action) {
                DiffAction::Equal => $this->renderEqual($operation, $newWords),
                DiffAction::Delete => $this->renderDelete($operation, $oldWords, $this->config->deleteClass, $openModTags),
                DiffAction::Insert => $this->renderInsert($operation, $newWords, $this->config->insertClass, $openModTags),
                DiffAction::Replace => $this->renderDelete($operation, $oldWords, $this->config->modifyClass, $openModTags)
                    . $this->renderInsert($operation, $newWords, $this->config->modifyClass, $openModTags),
            };
        }

        while ($openModTags > 0) {
            $output .= '</ins>';
            $openModTags--;
        }

        return $output;
    }

    /**
     * @param list<string> $newWords
     */
    private function renderEqual(Operation $operation, array $newWords): string
    {
        $output = '';
        for ($i = $operation->startInNew; $i < $operation->endInNew; $i++) {
            $output .= $newWords[$i];
        }

        return $output;
    }

    /**
     * @param list<string> $newWords
     */
    private function renderInsert(Operation $operation, array $newWords, string $cssClass, int &$openModTags): string
    {
        $words = array_slice($newWords, $operation->startInNew, $operation->endInNew - $operation->startInNew);

        return $this->insertTag('ins', $cssClass, $words, $openModTags);
    }

    /**
     * @param list<string> $oldWords
     */
    private function renderDelete(Operation $operation, array $oldWords, string $cssClass, int &$openModTags): string
    {
        $words = array_slice($oldWords, $operation->startInOld, $operation->endInOld - $operation->startInOld);

        return $this->insertTag('del', $cssClass, $words, $openModTags);
    }

    /**
     * @param list<string> $words
     */
    private function insertTag(string $tag, string $cssClass, array $words, int &$openModTags): string
    {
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
                $result .= $specialCaseTagInjection . implode('', $this->extractConsecutiveWords($words, extractTags: true));
            } else {
                $workTags = $this->extractConsecutiveWords($words, extractTags: true);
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

        $items = array_splice($words, 0, $splitIndex);

        return $items;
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
