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
 * The cache flag files every build under the field name for the run, and a
 * point carrying it reuses the filed value instead of calling the factory
 * again. Depends::clearCache() drops the filed values mid-run.
 */
#[\Attribute(\Attribute::TARGET_PARAMETER | \Attribute::TARGET_PROPERTY)]
readonly class Depends
{
    public bool $cache;

    public function __construct(bool $cache = false)
    {
        $this->cache = $cache;
    }

    public static function clearCache(): void
    {
        Dependencies::clearCache();
    }
}
