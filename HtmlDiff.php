<?php

declare(strict_types=1);

if (!class_exists(\Suhlma\HtmlDiff\HtmlDiff::class)) {
    $autoloadPath = __DIR__ . '/vendor/autoload.php';
    if (is_file($autoloadPath)) {
        require_once $autoloadPath;
    } else {
        require_once __DIR__ . '/src/Exception/HtmlDiffException.php';
        require_once __DIR__ . '/src/Exception/InvalidEncodingException.php';
        require_once __DIR__ . '/src/DiffAction.php';
        require_once __DIR__ . '/src/DiffStats.php';
        require_once __DIR__ . '/src/MatchBlock.php';
        require_once __DIR__ . '/src/Operation.php';
        require_once __DIR__ . '/src/HtmlDiffConfig.php';
        require_once __DIR__ . '/src/HtmlDiffInterface.php';
        require_once __DIR__ . '/src/Tokenizer/HtmlTokenizer.php';
        require_once __DIR__ . '/src/Diff/Matcher.php';
        require_once __DIR__ . '/src/Diff/OperationBuilder.php';
        require_once __DIR__ . '/src/Renderer/HtmlDiffRendererInterface.php';
        require_once __DIR__ . '/src/Renderer/TableDiffer.php';
        require_once __DIR__ . '/src/Renderer/HtmlDiffRenderer.php';
        require_once __DIR__ . '/src/HtmlDiff.php';
    }
}

/**
 * Legacy global-namespace wrapper preserved for backward compatibility.
 *
 * @deprecated Use \Suhlma\HtmlDiff\HtmlDiff instead.
 */
class HtmlDiff extends \Suhlma\HtmlDiff\HtmlDiff
{
}

/**
 * Legacy match value object preserved for backward compatibility.
 *
 * @deprecated Use \Suhlma\HtmlDiff\MatchBlock instead.
 */
class HtmlDiff_Match
{
    public int $StartInOld;
    public int $StartInNew;
    public int $Size;

    public function __construct(int $startInOld, int $startInNew, int $size)
    {
        $this->StartInOld = $startInOld;
        $this->StartInNew = $startInNew;
        $this->Size = $size;
    }

    public function EndInOld(): int
    {
        return $this->StartInOld + $this->Size;
    }

    public function EndInNew(): int
    {
        return $this->StartInNew + $this->Size;
    }
}

/**
 * Legacy operation value object preserved for backward compatibility.
 *
 * @deprecated Use \Suhlma\HtmlDiff\Operation instead.
 */
class HtmlDiff_Operation
{
    public string $Action;
    public int $StartInOld;
    public int $EndInOld;
    public int $StartInNew;
    public int $EndInNew;

    public function __construct(string $action, int $startInOld, int $endInOld, int $startInNew, int $endInNew)
    {
        $this->Action = $action;
        $this->StartInOld = $startInOld;
        $this->EndInOld = $endInOld;
        $this->StartInNew = $startInNew;
        $this->EndInNew = $endInNew;
    }
}
