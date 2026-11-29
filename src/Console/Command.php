<?php

declare(strict_types=1);

namespace AlpineRonin\Hachibu\Console;

interface Command
{
    public function name(): string;

    public function summary(): string;

    public function usage(): string;

    /**
     * @return list<string>
     */
    public function valueOptions(): array;

    public function execute(Input $input, Output $output): int;
}
