<?php

namespace OakStack\Rbac;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use LogicException;

/**
 * A many-to-many relation that tells the cache about every change. attach(), detach(), sync() and
 * toggle() on the plain relation are noticed too, so that no way of changing a grant leaves an old
 * answer behind.
 */
class GrantRelation extends BelongsToMany
{
    /** @param class-string<Model> $related */
    public static function make(Model $parent, string $related, string $table, string $parentColumn, string $relatedColumn, string $name): self
    {
        $related = new $related;

        return new self($related->newQuery(), $parent, $table, $parentColumn, $relatedColumn, $parent->getKeyName(), $related->getKeyName(), $name);
    }

    /**
     * Adds rows that may exist already. Two requests may give the same role at the same moment, so
     * this is one statement and not a look followed by an insert.
     */
    public function give(Collection $models): void
    {
        $this->parentMustBeSaved();
        $this->newPivotStatement()->insertOrIgnore($this->formatAttachRecords($this->parseIds($models), []));
        $this->forget();
    }

    public function attach($ids, array $attributes = [], $touch = true)
    {
        $this->parentMustBeSaved();
        parent::attach($ids, $attributes, $touch);
        $this->forget();
    }

    public function detach($ids = null, $touch = true)
    {
        $rows = parent::detach($ids, $touch);
        $this->forget();

        return $rows;
    }

    /** "insert or ignore" would swallow the missing id. */
    private function parentMustBeSaved(): void
    {
        if (! $this->parent->exists) {
            throw new LogicException('Save the '.strtolower(class_basename($this->parent)).' first, then give it roles or permissions.');
        }
    }

    private function forget(): void
    {
        $this->foreignPivotKey === 'user_id'
            ? app(GrantCache::class)->forgetUser($this->parent->getKey())
            : app(GrantCache::class)->forgetEverybody();
    }
}
