<?php

declare(strict_types=1);

namespace Attributes\Strictify;

use Attributes\Strictify\Internal\Dependencies;

/**
 * The marker of a point that consumes a dependency: the parameter of a
 * call() target, or the public property of a BaseModel the run hydrates.
 * The definition it resolves must be a callable factory: call() invokes it
 * and injects the result. A point without the marker takes the definition
 * as it is, a closure included. Declaring it on a function or method is a
 * compile-time error in the extension; the pure attribute refuses the
 * target when instantiated.
 *
 * The useCache flag files every build under the field name for the run, and a
 * point carrying it reuses the filed value instead of calling the factory
 * again. A nested call() shares the file of the run it was called from.
 * Depends::cacheScope(per: 'request') widens the lifetime to the request,
 * and Depends::cacheClear() drops the filed values mid-run.
 */
#[\Attribute(\Attribute::TARGET_PARAMETER | \Attribute::TARGET_PROPERTY)]
readonly class Depends
{
    public bool $useCache;

    public function __construct(bool $useCache = false)
    {
        $this->useCache = $useCache;
    }

    /**
     * The lifetime of the values #[Depends(useCache: true)] factories file:
     * 'run' (the default) drops them when a run starts, 'request' keeps them
     * across runs until cacheClear(). Changing the scope drops the filed
     * values, so the new lifetime starts from an empty file.
     *
     * @throws \ValueError when $per is neither 'run' nor 'request'
     */
    public static function cacheScope(string $per = 'run'): void
    {
        Dependencies::cacheScope($per);
    }

    /**
     * Drops the filed values, whatever the cache scope.
     */
    public static function cacheClear(): void
    {
        Dependencies::clearCache();
    }
}
