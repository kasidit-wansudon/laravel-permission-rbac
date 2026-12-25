<?php

namespace OakStack\Rbac;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\DB;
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

    /**
     * These and no others. sync() of Laravel first deletes and then inserts: interrupted in between, or
     * done twice at the same moment, it leaves a user without his roles. Here it is all or nothing,
     * one after the other, and the last one wins.
     */
    public function replace(Collection $models): void
    {
        $this->parentMustBeSaved();

        DB::transaction(function () use ($models) {
            $this->parent->newQueryWithoutScopes()->whereKey($this->parent->getKey())->lockForUpdate()->value($this->parent->getKeyName());
            $this->newPivotQuery()->whereNotIn($this->relatedPivotKey, $this->parseIds($models))->delete();
            $this->give($models);
        }, attempts: 3);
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
