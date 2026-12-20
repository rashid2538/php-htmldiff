<?php

declare(strict_types=1);

namespace Suhlma\HtmlDiff\Diff;

use Suhlma\HtmlDiff\MatchBlock;
use Suhlma\HtmlDiff\Tokenizer\HtmlTokenizer;

final class Matcher
{
    public function __construct(
        private readonly HtmlTokenizer $tokenizer,
    ) {
    }

    /**
     * @param list<string> $oldWords
     * @param list<string> $newWords
     *
     * @return list<MatchBlock>
     */
    public function findMatchingBlocks(
        array $oldWords,
        array $newWords,
        bool $ignoreWhitespaceDifferences = false,
        float $repeatingWordsAccuracy = 0.0,
    ): array {
        $wordIndices = $this->indexNewWords($newWords, $ignoreWhitespaceDifferences, $repeatingWordsAccuracy);
        $matchingBlocks = [];

        /** @var list<array{int, int, int, int}|MatchBlock> $stack */
        $stack = [[0, count($oldWords), 0, count($newWords)]];

        while ($stack !== []) {
            $item = array_pop($stack);
            if ($item instanceof MatchBlock) {
                $matchingBlocks[] = $item;
                continue;
            }

            [$startInOld, $endInOld, $startInNew, $endInNew] = $item;
            $match = $this->findBestMatch(
                $oldWords,
                $wordIndices,
                $startInOld,
                $endInOld,
                $startInNew,
                $endInNew,
                $ignoreWhitespaceDifferences,
            );

            if ($match === null) {
                continue;
            }

            if ($match->endInOld() < $endInOld && $match->endInNew() < $endInNew) {
                $stack[] = [$match->endInOld(), $endInOld, $match->endInNew(), $endInNew];
            }

            $stack[] = $match;

            if ($startInOld < $match->startInOld && $startInNew < $match->startInNew) {
                $stack[] = [$startInOld, $match->startInOld, $startInNew, $match->startInNew];
            }
        }

        return $matchingBlocks;
    }

    /**
     * @param list<string> $newWords
     *
     * @return array<string, list<int>>
     */
    private function indexNewWords(
        array $newWords,
        bool $ignoreWhitespaceDifferences,
        float $repeatingWordsAccuracy,
    ): array {
        $wordIndices = [];

        foreach ($newWords as $index => $word) {
            $key = $this->normalizeToken($word, $ignoreWhitespaceDifferences);
            $wordIndices[$key][] = $index;
        }

        if ($repeatingWordsAccuracy > 0.0) {
            $threshold = max(1, (int) floor(count($newWords) * $repeatingWordsAccuracy));
            foreach ($wordIndices as $key => $positions) {
                if (count($positions) > $threshold) {
                    unset($wordIndices[$key]);
                }
            }
        }

        return $wordIndices;
    }

    /**
     * @param list<string> $oldWords
     * @param array<string, list<int>> $wordIndices
     */
    private function findBestMatch(
        array $oldWords,
        array $wordIndices,
        int $startInOld,
        int $endInOld,
        int $startInNew,
        int $endInNew,
        bool $ignoreWhitespaceDifferences,
    ): ?MatchBlock {
        $bestMatchInOld = $startInOld;
        $bestMatchInNew = $startInNew;
        $bestMatchSize = 0;
        $bestMatchText = 0;
        /** @var array<int, int> $matchLengthAt */
        $matchLengthAt = [];
        /** @var array<int, int> $matchTextAt */
        $matchTextAt = [];

        for ($indexInOld = $startInOld; $indexInOld < $endInOld; $indexInOld++) {
            /** @var array<int, int> $newMatchLengthAt */
            $newMatchLengthAt = [];
            /** @var array<int, int> $newMatchTextAt */
            $newMatchTextAt = [];
            $key = $this->normalizeToken($oldWords[$indexInOld], $ignoreWhitespaceDifferences);

            if (!isset($wordIndices[$key])) {
                $matchLengthAt = $newMatchLengthAt;
                $matchTextAt = $newMatchTextAt;
                continue;
            }

            $isText = !$this->tokenizer->isTag($oldWords[$indexInOld]) && trim($oldWords[$indexInOld]) !== '' ? 1 : 0;

            $positions = $wordIndices[$key];
            $posCount = count($positions);
            $startPos = $posCount > 16 ? $this->lowerBound($positions, $startInNew) : 0;

            for ($p = $startPos; $p < $posCount; $p++) {
                $indexInNew = $positions[$p];
                if ($indexInNew < $startInNew) {
                    continue;
                }
                if ($indexInNew >= $endInNew) {
                    break;
                }

                $newMatchLength = ($matchLengthAt[$indexInNew - 1] ?? 0) + 1;
                $newMatchLengthAt[$indexInNew] = $newMatchLength;
                $newMatchText = ($matchTextAt[$indexInNew - 1] ?? 0) + $isText;
                $newMatchTextAt[$indexInNew] = $newMatchText;

                // Equal-length ties go to the match with more text, so pure-markup runs
                // like `</li><li>` don't win over `Three</li>`.
                if (
                    $newMatchLength > $bestMatchSize
                    || ($newMatchLength === $bestMatchSize && $newMatchText > $bestMatchText)
                ) {
                    $bestMatchInOld = $indexInOld - $newMatchLength + 1;
                    $bestMatchInNew = $indexInNew - $newMatchLength + 1;
                    $bestMatchSize = $newMatchLength;
                    $bestMatchText = $newMatchText;
                }
            }

            $matchLengthAt = $newMatchLengthAt;
            $matchTextAt = $newMatchTextAt;
        }

        if ($bestMatchSize === 1 && preg_match('/^\s+$/u', $oldWords[$bestMatchInOld]) === 1) {
            return null;
        }

        return $bestMatchSize > 0
            ? new MatchBlock($bestMatchInOld, $bestMatchInNew, $bestMatchSize)
            : null;
    }

    /**
     * @param list<int> $sorted
     */
    private function lowerBound(array $sorted, int $target): int
    {
        $low = 0;
        $high = count($sorted);

        while ($low < $high) {
            $mid = $low + (($high - $low) >> 1);
            if ($sorted[$mid] < $target) {
                $low = $mid + 1;
            } else {
                $high = $mid;
            }
        }

        return $low;
    }

    private function normalizeToken(string $token, bool $ignoreWhitespaceDifferences): string
    {
        if ($this->tokenizer->isTag($token)) {
            $normalized = $this->tokenizer->stripTagAttributes($token);
            // A different image is a content change, not an attribute tweak.
            if ($normalized === '<img>' && preg_match('/\bsrc\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', $token, $src) === 1) {
                return '<img src=' . trim($src[1], '"\'') . '>';
            }

            return $normalized;
        }

        if ($ignoreWhitespaceDifferences && preg_match('/^(?:\s|&nbsp;|&#160;|&#x0*a0;)+$/iu', $token) === 1) {
            return ' ';
        }

        return $token;
    }
}
