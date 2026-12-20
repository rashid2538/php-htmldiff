<?php

declare(strict_types=1);

namespace Suhlma\HtmlDiff\Tokenizer;

final class HtmlTokenizer
{
    private const MODE_CHARACTER = 0;
    private const MODE_TAG = 1;
    private const MODE_WHITESPACE = 2;

    private const VOID_ELEMENTS = [
        'area' => true,
        'base' => true,
        'br' => true,
        'col' => true,
        'embed' => true,
        'hr' => true,
        'img' => true,
        'input' => true,
        'link' => true,
        'meta' => true,
        'param' => true,
        'source' => true,
        'track' => true,
        'wbr' => true,
    ];

    private const RAW_TEXT_ELEMENTS = [
        'script' => true,
        'style' => true,
        'textarea' => true,
    ];

    /**
     * @param list<string> $blockExpressions
     *
     * @return list<string>
     */
    public function tokenize(
        string $html,
        string $encoding = 'UTF-8',
        array $blockExpressions = [],
        bool $normalizeNbsp = false,
    ): array {
        if ($html === '') {
            return [];
        }

        if ($blockExpressions === []) {
            $words = $this->tokenizeSegment($html, $encoding);
        } else {
            $words = $this->tokenizeWithBlockExpressions($html, $encoding, $blockExpressions);
        }

        if ($normalizeNbsp) {
            return $this->mergeNbspWithWhitespace($words);
        }

        return $words;
    }

    /**
     * @param list<string> $blockExpressions
     *
     * @return list<string>
     */
    private function tokenizeWithBlockExpressions(string $html, string $encoding, array $blockExpressions): array
    {
        /** @var list<array{start: int, end: int}> $ranges */
        $ranges = [];

        foreach ($blockExpressions as $pattern) {
            if (@preg_match_all($pattern, $html, $matches, PREG_OFFSET_CAPTURE) === false) {
                continue;
            }
            foreach ($matches[0] as [$matchedText, $offset]) {
                $length = strlen($matchedText);
                if ($length > 0) {
                    $ranges[] = ['start' => $offset, 'end' => $offset + $length];
                }
            }
        }

        if ($ranges === []) {
            return $this->tokenizeSegment($html, $encoding);
        }

        usort($ranges, static fn (array $a, array $b): int => $a['start'] <=> $b['start']);

        $words = [];
        $cursor = 0;
        $htmlLength = strlen($html);

        foreach ($ranges as $range) {
            if ($range['start'] < $cursor) {
                continue;
            }
            if ($range['start'] > $cursor) {
                $segment = substr($html, $cursor, $range['start'] - $cursor);
                array_push($words, ...$this->tokenizeSegment($segment, $encoding));
            }
            $words[] = substr($html, $range['start'], $range['end'] - $range['start']);
            $cursor = $range['end'];
        }

        if ($cursor < $htmlLength) {
            array_push($words, ...$this->tokenizeSegment(substr($html, $cursor), $encoding));
        }

        return $words;
    }

    /**
     * @param list<string> $words
     *
     * @return list<string>
     */
    private function mergeNbspWithWhitespace(array $words): array
    {
        $merged = [];
        $buffer = '';

        foreach ($words as $word) {
            if ($this->isWhitespaceOrNbsp($word)) {
                $buffer .= $word;
                continue;
            }

            if ($buffer !== '') {
                $merged[] = $buffer;
                $buffer = '';
            }
            $merged[] = $word;
        }

        if ($buffer !== '') {
            $merged[] = $buffer;
        }

        return $merged;
    }

    private function isWhitespaceOrNbsp(string $token): bool
    {
        return $this->isWhitespace($token)
            || preg_match('/^(&nbsp;|&#160;|&#x0*a0;)$/i', $token) === 1;
    }

    /**
     * @return list<string>
     */
    private function tokenizeSegment(string $html, string $encoding): array
    {
        if ($html === '') {
            return [];
        }

        $characters = $this->splitCharacters($html, $encoding);
        $count = count($characters);
        $mode = self::MODE_CHARACTER;
        $currentWord = '';
        $words = [];
        $quoteChar = null;

        for ($i = 0; $i < $count; $i++) {
            $character = $characters[$i];

            switch ($mode) {
                case self::MODE_CHARACTER:
                    if ($character === '<') {
                        if ($currentWord !== '') {
                            $words[] = $currentWord;
                            $currentWord = '';
                        }

                        $comment = $this->tryReadComment($characters, $i, $count);
                        if ($comment !== null) {
                            $words[] = $comment['token'];
                            $i = $comment['endIndex'];
                            break;
                        }

                        $currentWord = '<';
                        $mode = self::MODE_TAG;
                        $quoteChar = null;
                    } elseif ($this->isWhitespace($character)) {
                        if ($currentWord !== '') {
                            $words[] = $currentWord;
                        }
                        $currentWord = $character;
                        $mode = self::MODE_WHITESPACE;
                    } elseif ($character === '&') {
                        $entity = $this->tryReadEntity($characters, $i, $count);
                        if ($entity !== null) {
                            if ($currentWord !== '') {
                                $words[] = $currentWord;
                                $currentWord = '';
                            }
                            $words[] = $entity;
                            $i += strlen($entity) - 1;
                        } else {
                            if ($currentWord !== '') {
                                $words[] = $currentWord;
                            }
                            $currentWord = $character;
                        }
                    } elseif ($this->isAlphaNum($character) && ($currentWord === '' || $this->isAlphaNum($currentWord))) {
                        $currentWord .= $character;
                    } else {
                        if ($currentWord !== '') {
                            $words[] = $currentWord;
                        }
                        $currentWord = $character;
                    }
                    break;

                case self::MODE_TAG:
                    if ($quoteChar !== null) {
                        $currentWord .= $character;
                        if ($character === $quoteChar) {
                            $quoteChar = null;
                        }
                    } elseif ($character === '"' || $character === "'") {
                        $currentWord .= $character;
                        $quoteChar = $character;
                    } elseif ($character === '>') {
                        $currentWord .= '>';
                        $rawTagName = $this->extractRawTextTagName($currentWord);
                        if ($rawTagName !== null) {
                            $rawBlock = $this->readUntilClosingTag($characters, $i + 1, $count, $rawTagName);
                            $words[] = $currentWord . $rawBlock['content'];
                            $i = $rawBlock['endIndex'];
                        } else {
                            $words[] = $currentWord;
                        }
                        $currentWord = '';
                        $mode = self::MODE_CHARACTER;
                    } else {
                        $currentWord .= $character;
                    }
                    break;

                case self::MODE_WHITESPACE:
                    if ($character === '<') {
                        if ($currentWord !== '') {
                            $words[] = $currentWord;
                            $currentWord = '';
                        }

                        $comment = $this->tryReadComment($characters, $i, $count);
                        if ($comment !== null) {
                            $words[] = $comment['token'];
                            $i = $comment['endIndex'];
                            $mode = self::MODE_CHARACTER;
                            break;
                        }

                        $currentWord = '<';
                        $mode = self::MODE_TAG;
                        $quoteChar = null;
                    } elseif ($this->isWhitespace($character)) {
                        $currentWord .= $character;
                    } elseif ($character === '&') {
                        if ($currentWord !== '') {
                            $words[] = $currentWord;
                            $currentWord = '';
                        }
                        $entity = $this->tryReadEntity($characters, $i, $count);
                        if ($entity !== null) {
                            $words[] = $entity;
                            $i += strlen($entity) - 1;
                            $mode = self::MODE_CHARACTER;
                        } else {
                            $currentWord = $character;
                            $mode = self::MODE_CHARACTER;
                        }
                    } else {
                        if ($currentWord !== '') {
                            $words[] = $currentWord;
                        }
                        $currentWord = $character;
                        $mode = self::MODE_CHARACTER;
                    }
                    break;
            }
        }

        if ($currentWord !== '') {
            $words[] = $currentWord;
        }

        return $words;
    }

    public function isTag(string $token): bool
    {
        return $this->isOpeningTag($token) || $this->isClosingTag($token);
    }

    public function isOpeningTag(string $token): bool
    {
        return preg_match('/^<[^\/!?][^>]*>\s*$/s', $token) === 1;
    }

    public function isClosingTag(string $token): bool
    {
        return preg_match('/^<\/[^>]+>\s*$/s', $token) === 1;
    }

    public function isSelfClosingTag(string $token): bool
    {
        return preg_match('/^<[^>]+\/>\s*$/s', $token) === 1;
    }

    public function isVoidTag(string $token): bool
    {
        if ($this->isSelfClosingTag($token)) {
            return true;
        }

        if (!$this->isOpeningTag($token)) {
            return false;
        }

        $name = trim($this->stripTagAttributes($token), '<>');

        return isset(self::VOID_ELEMENTS[$name]);
    }

    /**
     * Joins each complete top-level `<table>…</table>` into one token so tables are matched as
     * units and diffed row-by-row. Unclosed tables are left as individual tokens.
     *
     * @param list<string> $tokens
     *
     * @return list<string>
     */
    public function groupTables(array $tokens): array
    {
        $result = [];
        $count = count($tokens);

        for ($i = 0; $i < $count; $i++) {
            if (!$this->isTagNamed($tokens[$i], 'table', opening: true)) {
                $result[] = $tokens[$i];
                continue;
            }

            $depth = 0;
            for ($j = $i; $j < $count; $j++) {
                if ($this->isTagNamed($tokens[$j], 'table', opening: true)) {
                    $depth++;
                } elseif ($this->isTagNamed($tokens[$j], 'table', opening: false) && --$depth === 0) {
                    break;
                }
            }

            if ($j === $count) {
                $result[] = $tokens[$i];
                continue;
            }

            $result[] = implode('', array_slice($tokens, $i, $j - $i + 1));
            $i = $j;
        }

        return $result;
    }

    public function isTableToken(string $token): bool
    {
        return preg_match('/^<table(?:\s[^>]*)?>.*<\/table\s*>$/is', $token) === 1;
    }

    public function isTagNamed(string $token, string $name, bool $opening): bool
    {
        $isMatchingKind = $opening ? $this->isOpeningTag($token) : $this->isClosingTag($token);

        return $isMatchingKind && ltrim(trim($this->stripTagAttributes($token), '<>'), '/') === $name;
    }

    /**
     * Whether the non-void tags in $tokens open and close in matching pairs.
     *
     * @param list<string> $tokens
     */
    public function isBalanced(array $tokens): bool
    {
        $stack = [];

        foreach ($tokens as $token) {
            if (!$this->isTag($token) || $this->isVoidTag($token)) {
                continue;
            }
            $name = ltrim(trim($this->stripTagAttributes($token), '<>'), '/');
            if ($this->isOpeningTag($token)) {
                $stack[] = $name;
            } elseif (array_pop($stack) !== $name) {
                return false;
            }
        }

        return $stack === [];
    }

    public function stripTagAttributes(string $tag): string
    {
        $trimmed = trim($tag, "<> \t\n\r\0\x0B");
        $trimmed = rtrim($trimmed, '/');
        $parts = preg_split('/\s+/', $trimmed, 2);
        $name = $parts[0] ?? '';

        return '<' . strtolower($name) . '>';
    }

    public function addClassToOpeningTag(string $tag, string $cssClass): string
    {
        if (preg_match('/\bclass\s*=\s*"([^"]*)"/i', $tag) === 1) {
            return (string) preg_replace('/\bclass\s*=\s*"([^"]*)"/i', 'class="' . $cssClass . ' $1"', $tag, 1);
        }

        if (preg_match("/\bclass\s*=\s*'([^']*)'/i", $tag) === 1) {
            return (string) preg_replace("/\bclass\s*=\s*'([^']*)'/i", "class='" . $cssClass . " $1'", $tag, 1);
        }

        if ($this->isSelfClosingTag($tag)) {
            return (string) preg_replace('/\s*\/>(\s*)$/', ' class="' . $cssClass . '"/>$1', $tag, 1);
        }

        return (string) preg_replace('/>(\s*)$/', ' class="' . $cssClass . '">$1', $tag, 1);
    }

    /**
     * @return list<string>
     */
    private function splitCharacters(string $html, string $encoding): array
    {
        if (strtoupper($encoding) !== 'UTF-8' && function_exists('mb_str_split')) {
            return mb_str_split($html, 1, $encoding);
        }

        $chars = preg_split('//u', $html, -1, PREG_SPLIT_NO_EMPTY);
        if ($chars === false) {
            return str_split($html);
        }

        return $chars;
    }

    /**
     * @param list<string> $characters
     *
     * @return array{token: string, endIndex: int}|null
     */
    private function tryReadComment(array $characters, int $startIndex, int $count): ?array
    {
        if (
            $startIndex + 3 >= $count
            || $characters[$startIndex + 1] !== '!'
            || $characters[$startIndex + 2] !== '-'
            || $characters[$startIndex + 3] !== '-'
        ) {
            return null;
        }

        $buffer = '<!--';
        for ($j = $startIndex + 4; $j < $count; $j++) {
            $buffer .= $characters[$j];
            if (str_ends_with($buffer, '-->')) {
                return ['token' => $buffer, 'endIndex' => $j];
            }
        }

        return ['token' => $buffer, 'endIndex' => $count - 1];
    }

    private function extractRawTextTagName(string $openingTag): ?string
    {
        if ($this->isSelfClosingTag($openingTag) || !$this->isOpeningTag($openingTag)) {
            return null;
        }

        $name = trim($this->stripTagAttributes($openingTag), '<>');

        return isset(self::RAW_TEXT_ELEMENTS[$name]) ? $name : null;
    }

    /**
     * @param list<string> $characters
     *
     * @return array{content: string, endIndex: int}
     */
    private function readUntilClosingTag(array $characters, int $startIndex, int $count, string $tagName): array
    {
        $buffer = '';
        $needle = '</' . $tagName . '>';
        $needleLength = strlen($needle);

        for ($j = $startIndex; $j < $count; $j++) {
            $buffer .= $characters[$j];
            if (
                strlen($buffer) >= $needleLength
                && strcasecmp(substr($buffer, -$needleLength), $needle) === 0
            ) {
                return ['content' => $buffer, 'endIndex' => $j];
            }
        }

        return ['content' => $buffer, 'endIndex' => $count - 1];
    }

    /**
     * @param list<string> $characters
     */
    private function tryReadEntity(array $characters, int $startIndex, int $count): ?string
    {
        $maxEnd = min($count, $startIndex + 16);
        $buffer = '&';

        for ($j = $startIndex + 1; $j < $maxEnd; $j++) {
            $ch = $characters[$j];
            if ($ch === ';') {
                return strlen($buffer) > 1 ? $buffer . ';' : null;
            }
            if (preg_match('/^[a-zA-Z0-9#]$/', $ch) !== 1) {
                return null;
            }
            $buffer .= $ch;
        }

        return null;
    }

    private function isWhitespace(string $value): bool
    {
        return preg_match('/^\s+$/u', $value) === 1;
    }

    private function isAlphaNum(string $value): bool
    {
        return preg_match('/^[\p{L}\p{N}]+$/u', $value) === 1;
    }
}
