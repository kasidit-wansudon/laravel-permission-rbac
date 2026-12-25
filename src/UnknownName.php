<?php

namespace OakStack\Rbac;

use InvalidArgumentException;

class UnknownName extends InvalidArgumentException
{
    /** @param list<string> $names */
    public static function of(string $what, array $names): self
    {
        return new self("Unknown $what: ".implode(', ', $names).'.');
    }
}
