<?php

namespace OakStack\Rbac;

use BackedEnum;
use InvalidArgumentException;

/**
 * Role names have no dot and permission names have at least one. That keeps "documents.update", a
 * permission, apart from "update", a policy method. Lower case only, because MySQL compares without
 * looking at the case and PHP does not.
 */
final class Names
{
    public const ROLE = '/^[a-z][a-z0-9_-]{0,99}$/D';

    public const PERMISSION = '/^(?=.{3,190}$)[a-z0-9_-]+(\.[a-z0-9_-]+)+$/D';

    /**
     * Turns 'a', 'a|b', enums, models and lists of them into a list of names.
     *
     * @return list<string>
     */
    public static function from(mixed ...$items): array
    {
        $names = [];

        array_walk_recursive($items, function ($item) use (&$names) {
            array_push($names, ...match (true) {
                $item instanceof Role, $item instanceof Permission => [$item->name],
                $item instanceof BackedEnum => [(string) $item->value],
                is_string($item) => explode('|', $item),
                default => throw new InvalidArgumentException('Expected a name, an enum or a model, got '.get_debug_type($item).'.'),
            });
        });

        return array_values(array_unique($names));
    }
}
