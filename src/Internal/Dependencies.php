<?php

declare(strict_types=1);

namespace Attributes\Strictify\Internal;

use Attributes\Strictify\Container;
use Attributes\Strictify\Depends;
use Attributes\Strictify\Exceptions\NotFoundException;
use Closure;
use ReflectionFunction;
use ReflectionParameter;
use ReflectionProperty;

/**
 * The dependencies of one call() run: the plain array or the Container the
 * caller handed over, plus the container the run installed for the whole
 * validate() walk, so a nested model resolves the properties its payload
 * leaves empty from the same source.
 *
 * @internal
 */
final class Dependencies
{
    private static ?Container $container = null;

    /**
     * Applies $container for the duration of one run and restores the
     * previous one afterwards, so a call() inside a callable starts with its
     * own source.
     */
    public static function withContainer(?Container $container, callable $run): mixed
    {
        $previous = self::$container;
        self::$container = $container;

        try {
            return $run();
        } finally {
            self::$container = $previous;
        }
    }

    /**
     * A dependency holding a #[Depends] closure is a factory: it is called
     * and its result is injected. Any other value, an untagged closure
     * included, is injected as it is: the closure is the value.
     */
    public static function value(mixed $definition): mixed
    {
        if ($definition instanceof Closure && self::isFactory($definition)) {
            return $definition();
        }

        return $definition;
    }

    /**
     * Whether the closure's function carries #[Depends], the marker that
     * turns a closure dependency into a factory. A closure built from a named
     * function or method (Closure::fromCallable(), first-class callable
     * syntax) reports that declaration's attributes, so the marker on the
     * declaration counts too.
     */
    private static function isFactory(Closure $closure): bool
    {
        return (new ReflectionFunction($closure))->getAttributes(Depends::class) !== [];
    }

    /**
     * The value the container of the run holds for a model property, keyed by
     * the field name the model reads it under. A missing definition is not an
     * error: the caller falls back to the declared default and then to its own
     * required-field error.
     *
     * @return array{found: bool, value: mixed}
     */
    public static function fetchProperty(string $fieldName, ReflectionProperty $property): array
    {
        if (self::$container === null) {
            return ['found' => false, 'value' => null];
        }

        return self::fetch(self::$container, $fieldName, $property);
    }

    /**
     * Asks $container for $id, handing over the declaration it belongs to. A
     * definition the container does not hold is a caught NotFoundException;
     * any other container exception propagates as-is.
     *
     * @return array{found: bool, value: mixed}
     */
    public static function fetch(
        Container $container,
        string|int $id,
        ReflectionParameter|ReflectionProperty $reflection,
    ): array {
        try {
            return ['found' => true, 'value' => $container->get($id, $reflection)];
        } catch (NotFoundException) {
            return ['found' => false, 'value' => null];
        }
    }
}
