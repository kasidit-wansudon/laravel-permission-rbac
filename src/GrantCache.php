<?php

namespace OakStack\Rbac;

use Illuminate\Contracts\Cache\Factory;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Keeps the grants of a user in the cache without ever serving a role that was taken away.
 *
 * Entries are not deleted when something changes. They are stored under two random stamps, one for
 * everybody and one for the user, and a change replaces the stamp. A slow reader that still writes
 * what it read before the change writes under the old stamp, where nobody looks. The stamps are
 * random and not counters: a counter that the store has evicted starts at one again, and the
 * entries from back then would be valid once more.
 *
 * Inside a transaction the shared cache is neither read nor written, because a rollback would leave
 * grants in it that never existed.
 */
class GrantCache
{
    private const EVERYBODY = 'rbac:stamp';

    /** @var array<int|string, Grants> answers of this request or job */
    private array $local = [];

    public function __construct(private Factory $cache) {}

    public function of(Model $user): Grants
    {
        $id = $user->getKey();

        if ($id === null) {
            return new Grants;
        }

        return $this->local[$id] ??= DB::transactionLevel() > 0 ? Grants::read($id) : $this->shared($id);
    }

    public function forgetUser(int|string $id): void
    {
        $this->replaceStamp("rbac:stamp:$id");
    }

    public function forgetEverybody(): void
    {
        $this->replaceStamp(self::EVERYBODY);
    }

    public function forgetLocal(): void
    {
        $this->local = [];
    }

    private function shared(int|string $id): Grants
    {
        // The stamps are read before the database, never after. If the store is down the database answers.
        $key = rescue(fn () => "rbac:grants:$id:".$this->stamp(self::EVERYBODY).':'.$this->stamp("rbac:stamp:$id"));
        $hit = $key ? rescue(fn () => $this->store()->get($key)) : null;

        if (is_array($hit)) {
            return new Grants(...$hit);
        }

        $grants = Grants::read($id);

        if ($key) {
            rescue(fn () => $this->store()->put($key, [$grants->roles, $grants->permissions], config('rbac.cache.ttl')));
        }

        return $grants;
    }

    private function stamp(string $key): string
    {
        $store = $this->store();

        if ($stamp = $store->get($key)) {
            return $stamp;
        }

        // If two readers find it missing at the same time, one of them stores its answer where nobody
        // looks for it. That costs a query and is never wrong.
        $store->forever($key, $stamp = Str::random(16));

        return $stamp;
    }

    private function replaceStamp(string $key): void
    {
        $this->forgetLocal();

        // After the commit: replaced earlier, another process would store the old state under the new stamp.
        DB::afterCommit(function () use ($key) {
            try {
                $this->store()->forever($key, Str::random(16));
            } catch (Throwable $e) {
                report($e);   // the change is saved; without a store the TTL is what limits the old answer
            }
        });
    }

    private function store(): Repository
    {
        return $this->cache->store(config('rbac.cache.store'));
    }
}
