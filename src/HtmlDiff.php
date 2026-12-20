<?php

declare(strict_types=1);

namespace Suhlma\HtmlDiff;

use Suhlma\HtmlDiff\Diff\Matcher;
use Suhlma\HtmlDiff\Diff\OperationBuilder;
use Suhlma\HtmlDiff\Renderer\HtmlDiffRenderer;
use Suhlma\HtmlDiff\Renderer\HtmlDiffRendererInterface;
use Suhlma\HtmlDiff\Tokenizer\HtmlTokenizer;

class HtmlDiff implements HtmlDiffInterface
{
    private readonly string $oldText;
    private readonly string $newText;
    private readonly HtmlDiffConfig $config;
    private readonly HtmlTokenizer $tokenizer;
    private readonly Matcher $matcher;
    private readonly OperationBuilder $operationBuilder;
    private readonly HtmlDiffRendererInterface $renderer;
    private string $content = '';
    private ?DiffStats $stats = null;

    public function __construct(
        string $oldText,
        string $newText,
        string|HtmlDiffConfig $encodingOrConfig = 'UTF-8',
        ?HtmlTokenizer $tokenizer = null,
        ?Matcher $matcher = null,
        ?OperationBuilder $operationBuilder = null,
        ?HtmlDiffRendererInterface $renderer = null,
    ) {
        $this->config = $encodingOrConfig instanceof HtmlDiffConfig
            ? $encodingOrConfig
            : new HtmlDiffConfig(encoding: $encodingOrConfig);

        $this->oldText = $this->purifyHtml(trim($oldText));
        $this->newText = $this->purifyHtml(trim($newText));

        $this->tokenizer = $tokenizer ?? new HtmlTokenizer();
        $this->matcher = $matcher ?? new Matcher($this->tokenizer);
        $this->operationBuilder = $operationBuilder ?? new OperationBuilder();
        $this->renderer = $renderer ?? new HtmlDiffRenderer($this->tokenizer, $this->config);
    }

    public static function create(
        string $oldText,
        string $newText,
        string|HtmlDiffConfig $encodingOrConfig = 'UTF-8',
    ): self {
        return new self($oldText, $newText, $encodingOrConfig);
    }

    public function getOldHtml(): string
    {
        return $this->oldText;
    }

    public function getNewHtml(): string
    {
        return $this->newText;
    }

    public function getDifference(): string
    {
        return $this->content;
    }

    public function hasDifferences(): bool
    {
        return $this->getStats()->hasDifferences();
    }

    public function getStats(): DiffStats
    {
        if ($this->stats === null) {
            $this->build();
        }

        /** @var DiffStats $stats */
        $stats = $this->stats;

        return $stats;
    }

    public function build(): string
    {
        $oldWords = $this->tokenizer->tokenize(
            $this->oldText,
            $this->config->encoding,
            $this->config->blockExpressions,
            $this->config->normalizeNbsp,
        );
        $newWords = $this->tokenizer->tokenize(
            $this->newText,
            $this->config->encoding,
            $this->config->blockExpressions,
            $this->config->normalizeNbsp,
        );

        $oldWords = $this->tokenizer->groupTables($oldWords);
        $newWords = $this->tokenizer->groupTables($newWords);

        $matchingBlocks = $this->matcher->findMatchingBlocks(
            $oldWords,
            $newWords,
            $this->config->ignoreWhitespaceDifferences,
            $this->config->repeatingWordsAccuracy,
        );
        $operations = $this->operationBuilder->build(
            $matchingBlocks,
            count($oldWords),
            count($newWords),
            $this->config->mergeThreshold,
            $newWords,
            $this->tokenizer,
            $oldWords,
        );

        if ($this->config->detectMoves) {
            $operations = $this->operationBuilder->markMoves($operations, $oldWords, $newWords);
        }

        $this->stats = $this->computeStats($operations);
        $this->content = $this->renderer->render($operations, $oldWords, $newWords);

        return $this->content;
    }

    /**
     * @param list<Operation> $operations
     */
    private function computeStats(array $operations): DiffStats
    {
        $insertions = 0;
        $deletions = 0;
        $replacements = 0;
        $equalBlocks = 0;

        foreach ($operations as $operation) {
            match ($operation->action) {
                DiffAction::Insert => $insertions++,
                DiffAction::Delete => $deletions++,
                DiffAction::Replace => $replacements++,
                DiffAction::Equal => $equalBlocks++,
            };
        }

        return new DiffStats(
            insertions: $insertions,
            deletions: $deletions,
            replacements: $replacements,
            equalBlocks: $equalBlocks,
        );
    }

    private function purifyHtml(string $html): string
    {
        if (!$this->config->extractBody) {
            return $html;
        }

        if (preg_match('/<body\b[^>]*>(.*)<\/body>/is', $html, $matches) === 1) {
            return $matches[1];
        }

        return $html;
    }
}
