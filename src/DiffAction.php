<?php

declare(strict_types=1);

namespace Suhlma\HtmlDiff;

enum DiffAction: string
{
    case Equal = 'equal';
    case Delete = 'delete';
    case Insert = 'insert';
    case Replace = 'replace';
}
