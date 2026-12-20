<?php

declare(strict_types=1);

namespace Suhlma\HtmlDiff;

use InvalidArgumentException;
use Suhlma\HtmlDiff\Exception\InvalidEncodingException;

final readonly class HtmlDiffConfig
{
    /**
     * @param list<string> $specialCaseOpeningTagPatterns
     * @param list<string> $specialCaseClosingTags
     * @param list<string> $blockExpressions
     */
    public function __construct(
        public string $encoding = 'UTF-8',
        public bool $extractBody = true,
        public string $insertClass = 'diffins',
        public string $deleteClass = 'diffdel',
        public string $modifyClass = 'diffmod',
        public string $modTagClass = 'mod',
        public bool $highlightAttributeChanges = false,
        public bool $ignoreWhitespaceDifferences = false,
        public float $repeatingWordsAccuracy = 0.0,
        public array $blockExpressions = [],
        public int $mergeThreshold = 0,
        public bool $normalizeNbsp = false,
        public array $specialCaseOpeningTagPatterns = [
            '/^<strong(?:\s|>)/i',
            '/^<b(?:\s|>)/i',
            '/^<i(?:\s|>)/i',
            '/^<em(?:\s|>)/i',
            '/^<big(?:\s|>)/i',
            '/^<small(?:\s|>)/i',
            '/^<u(?:\s|>)/i',
            '/^<sub(?:\s|>)/i',
            '/^<sup(?:\s|>)/i',
            '/^<strike(?:\s|>)/i',
            '/^<s(?:\s|>)/i',
            '/^<code(?:\s|>)/i',
            '/^<mark(?:\s|>)/i',
            '/^<p(?:\s|>)/i',
        ],
        public array $specialCaseClosingTags = [
            '</strong>',
            '</b>',
            '</i>',
            '</em>',
            '</big>',
            '</small>',
            '</u>',
            '</sub>',
            '</sup>',
            '</strike>',
            '</s>',
            '</code>',
            '</mark>',
            '</p>',
        ],
        public bool $detectMoves = false,
        public string $moveClass = 'diffmove',
    ) {
        self::assertValidEncoding($this->encoding);

        if ($this->repeatingWordsAccuracy < 0.0) {
            throw new InvalidArgumentException('repeatingWordsAccuracy must be >= 0.0.');
        }

        if ($this->mergeThreshold < 0) {
            throw new InvalidArgumentException('mergeThreshold must be >= 0.');
        }
    }

    public function withEncoding(string $encoding): self
    {
        return $this->copyWith(encoding: $encoding);
    }

    public function withExtractBody(bool $extractBody): self
    {
        return $this->copyWith(extractBody: $extractBody);
    }

    public function withCssClasses(
        ?string $insertClass = null,
        ?string $deleteClass = null,
        ?string $modifyClass = null,
        ?string $modTagClass = null,
        ?string $moveClass = null,
    ): self {
        return $this->copyWith(
            insertClass: $insertClass,
            deleteClass: $deleteClass,
            modifyClass: $modifyClass,
            modTagClass: $modTagClass,
            moveClass: $moveClass,
        );
    }

    public function withHighlightAttributeChanges(bool $highlightAttributeChanges = true): self
    {
        return $this->copyWith(highlightAttributeChanges: $highlightAttributeChanges);
    }

    public function withIgnoreWhitespaceDifferences(bool $ignoreWhitespaceDifferences = true): self
    {
        return $this->copyWith(ignoreWhitespaceDifferences: $ignoreWhitespaceDifferences);
    }

    public function withRepeatingWordsAccuracy(float $repeatingWordsAccuracy): self
    {
        return $this->copyWith(repeatingWordsAccuracy: $repeatingWordsAccuracy);
    }

    /**
     * @param list<string> $blockExpressions
     */
    public function withBlockExpressions(array $blockExpressions): self
    {
        return $this->copyWith(blockExpressions: $blockExpressions);
    }

    public function withMergeThreshold(int $mergeThreshold): self
    {
        return $this->copyWith(mergeThreshold: $mergeThreshold);
    }

    public function withNormalizeNbsp(bool $normalizeNbsp = true): self
    {
        return $this->copyWith(normalizeNbsp: $normalizeNbsp);
    }

    /**
     * Mark text that was deleted in one place and inserted unchanged in another as moved:
     * both sides get the move class and a shared `data-move` id.
     */
    public function withDetectMoves(bool $detectMoves = true): self
    {
        return $this->copyWith(detectMoves: $detectMoves);
    }

    /**
     * @param list<string>|null $blockExpressions
     */
    private function copyWith(
        ?string $encoding = null,
        ?bool $extractBody = null,
        ?string $insertClass = null,
        ?string $deleteClass = null,
        ?string $modifyClass = null,
        ?string $modTagClass = null,
        ?bool $highlightAttributeChanges = null,
        ?bool $ignoreWhitespaceDifferences = null,
        ?float $repeatingWordsAccuracy = null,
        ?array $blockExpressions = null,
        ?int $mergeThreshold = null,
        ?bool $normalizeNbsp = null,
        ?bool $detectMoves = null,
        ?string $moveClass = null,
    ): self {
        return new self(
            encoding: $encoding ?? $this->encoding,
            extractBody: $extractBody ?? $this->extractBody,
            insertClass: $insertClass ?? $this->insertClass,
            deleteClass: $deleteClass ?? $this->deleteClass,
            modifyClass: $modifyClass ?? $this->modifyClass,
            modTagClass: $modTagClass ?? $this->modTagClass,
            highlightAttributeChanges: $highlightAttributeChanges ?? $this->highlightAttributeChanges,
            ignoreWhitespaceDifferences: $ignoreWhitespaceDifferences ?? $this->ignoreWhitespaceDifferences,
            repeatingWordsAccuracy: $repeatingWordsAccuracy ?? $this->repeatingWordsAccuracy,
            blockExpressions: $blockExpressions ?? $this->blockExpressions,
            mergeThreshold: $mergeThreshold ?? $this->mergeThreshold,
            normalizeNbsp: $normalizeNbsp ?? $this->normalizeNbsp,
            specialCaseOpeningTagPatterns: $this->specialCaseOpeningTagPatterns,
            specialCaseClosingTags: $this->specialCaseClosingTags,
            detectMoves: $detectMoves ?? $this->detectMoves,
            moveClass: $moveClass ?? $this->moveClass,
        );
    }

    private static function assertValidEncoding(string $encoding): void
    {
        if (trim($encoding) === '') {
            throw InvalidEncodingException::forEncoding($encoding);
        }

        if (strtoupper($encoding) === 'UTF-8') {
            return;
        }

        if (function_exists('mb_list_encodings')) {
            $supported = array_map('strtoupper', mb_list_encodings());
            if (!in_array(strtoupper($encoding), $supported, true)) {
                throw InvalidEncodingException::forEncoding($encoding);
            }
        }
    }
}
