<?php

declare(strict_types=1);

namespace AlpineRonin\Hachibu\Application;

enum CheckStatus: string
{
    case Ok = 'ok';
    case Warn = 'warn';
    case Fail = 'fail';
}
