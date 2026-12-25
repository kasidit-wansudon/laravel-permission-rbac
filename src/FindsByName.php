<?php

namespace OakStack\Rbac;

use Illuminate\Database\Eloquent\Collection;
use InvalidArgumentException;

/** Shared by Role and Permission. */
trait FindsByName
{
    protected static function bootFindsByName(): void
    {
        static::saving(function (self $model) {
            if (! is_string($model->name) || ! preg_match(static::PATTERN, $model->name)) {
                throw new InvalidArgumentException("\"{$model->name}\" is not a valid ".static::LABEL.' name.');
            }
        });

        static::saved(fn () => app(GrantCache::class)->forgetEverybody());
        static::deleted(fn () => app(GrantCache::class)->forgetEverybody());
    }

    /**
     * The models of all these names. A name that does not exist is an error and not a silent no.
     *
     * @return Collection<int, static>
     */
    public static function named(mixed ...$names): Collection
    {
        $names = Names::from(...$names);
        $found = static::query()->whereIn('name', $names)->get();

        if ($missing = array_diff($names, $found->pluck('name')->all())) {
            throw UnknownName::of(static::LABEL, array_values($missing));
        }

        return $found;
    }
}
