<?php

declare(strict_types=1);

namespace Suhlma\HtmlDiff;

use Suhlma\HtmlDiff\Exception\InvalidEncodingException;

final readonly class HtmlDiffConfig
{
    /**
     * @param list<string> $specialCaseOpeningTagPatterns
     * @param list<string> $specialCaseClosingTags
     */
    public function __construct(
        public string $encoding = 'UTF-8',
        public bool $extractBody = true,
        public string $insertClass = 'diffins',
        public string $deleteClass = 'diffdel',
        public string $modifyClass = 'diffmod',
        public string $modTagClass = 'mod',
        public bool $highlightAttributeChanges = false,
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
    ) {
        self::assertValidEncoding($this->encoding);
    }

    public function withEncoding(string $encoding): self
    {
        return new self(
            encoding: $encoding,
            extractBody: $this->extractBody,
            insertClass: $this->insertClass,
            deleteClass: $this->deleteClass,
            modifyClass: $this->modifyClass,
            modTagClass: $this->modTagClass,
            highlightAttributeChanges: $this->highlightAttributeChanges,
            specialCaseOpeningTagPatterns: $this->specialCaseOpeningTagPatterns,
            specialCaseClosingTags: $this->specialCaseClosingTags,
        );
    }

    public function withExtractBody(bool $extractBody): self
    {
        return new self(
            encoding: $this->encoding,
            extractBody: $extractBody,
            insertClass: $this->insertClass,
            deleteClass: $this->deleteClass,
            modifyClass: $this->modifyClass,
            modTagClass: $this->modTagClass,
            highlightAttributeChanges: $this->highlightAttributeChanges,
            specialCaseOpeningTagPatterns: $this->specialCaseOpeningTagPatterns,
            specialCaseClosingTags: $this->specialCaseClosingTags,
        );
    }

    public function withCssClasses(
        ?string $insertClass = null,
        ?string $deleteClass = null,
        ?string $modifyClass = null,
        ?string $modTagClass = null,
    ): self {
        return new self(
            encoding: $this->encoding,
            extractBody: $this->extractBody,
            insertClass: $insertClass ?? $this->insertClass,
            deleteClass: $deleteClass ?? $this->deleteClass,
            modifyClass: $modifyClass ?? $this->modifyClass,
            modTagClass: $modTagClass ?? $this->modTagClass,
            highlightAttributeChanges: $this->highlightAttributeChanges,
            specialCaseOpeningTagPatterns: $this->specialCaseOpeningTagPatterns,
            specialCaseClosingTags: $this->specialCaseClosingTags,
        );
    }

    public function withHighlightAttributeChanges(bool $highlightAttributeChanges = true): self
    {
        return new self(
            encoding: $this->encoding,
            extractBody: $this->extractBody,
            insertClass: $this->insertClass,
            deleteClass: $this->deleteClass,
            modifyClass: $this->modifyClass,
            modTagClass: $this->modTagClass,
            highlightAttributeChanges: $highlightAttributeChanges,
            specialCaseOpeningTagPatterns: $this->specialCaseOpeningTagPatterns,
            specialCaseClosingTags: $this->specialCaseClosingTags,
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
