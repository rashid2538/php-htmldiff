<?php

declare(strict_types=1);

namespace Suhlma\HtmlDiff\Exception;

use InvalidArgumentException;

final class InvalidEncodingException extends InvalidArgumentException implements HtmlDiffException
{
    public static function forEncoding(string $encoding): self
    {
        return new self(sprintf('Unsupported or empty character encoding "%s".', $encoding));
    }
}
