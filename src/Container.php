<?php

declare(strict_types=1);

namespace Attributes\Strictify;

use Attributes\Strictify\Exceptions\NotFoundException;
use Attributes\Strictify\Internal\Dependencies;
use ReflectionParameter;
use ReflectionProperty;

/**
 * The dependency source call() accepts in place of a plain array: it holds
 * the definitions of a run, resolves them by field name or by position, and
 * invokes a #[Depends] closure to build the value it holds.
 *
 * The lookup also receives the declaration behind the id it resolves, so a
 * subclass can read the attributes of a parameter or a property and pick the
 * definition from a marker instead of the name.
 */
class Container
{
    private array $definitions;

    /**
     * @param  array<int|string, mixed>  $definitions
     */
    public function __construct(array $definitions = [])
    {
        $this->definitions = $definitions;
    }

    /**
     * The definition stored under $id, resolved through #[Depends] when it
     * holds a tagged closure.
     *
     * @throws NotFoundException when the container holds no definition for $id
     */
    public function get(string|int $id, ReflectionParameter|ReflectionProperty $reflection): mixed
    {
        if (! array_key_exists($id, $this->definitions)) {
            throw new NotFoundException(
                is_string($id)
                    ? sprintf('No definition for "%s".', $id)
                    : sprintf('No definition for dependency %d.', $id),
            );
        }

        return Dependencies::value($this->definitions[$id]);
    }
}
