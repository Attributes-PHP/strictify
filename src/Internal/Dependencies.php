<?php

declare(strict_types=1);

namespace Attributes\Strictify\Internal;

use Attributes\Strictify\Container;
use Attributes\Strictify\Depends;
use Attributes\Strictify\Exceptions\InvalidBaseModelException;
use Attributes\Strictify\Exceptions\InvalidDependencyException;
use Attributes\Strictify\Exceptions\MaxDepthException;
use Attributes\Strictify\Exceptions\NotFoundException;
use Attributes\Strictify\Fields\Alias;
use Closure;
use ReflectionFunction;
use ReflectionFunctionAbstract;
use ReflectionMethod;
use ReflectionParameter;
use ReflectionProperty;

/**
 * The dependencies of one call() run: the plain array or the Container the
 * caller handed over, installed for the whole validate() walk so a nested
 * model resolves the properties its payload leaves empty from the same
 * source. A point marked #[Depends] — a parameter of the call() target or a
 * property of a hydrated model — has its definition built by a callable
 * factory; every other point takes the definition as it is.
 *
 * Every build is filed under the field name it resolved for the rest of the
 * run, and a marker carrying cache: true reads that file instead of building
 * again. The file is dropped at each run start and by Depends::clearCache().
 *
 * @internal
 */
final class Dependencies
{
    /**
     * @var array<int|string, mixed>|Container|null
     */
    private static array|Container|null $source = null;

    /**
     * The values the builds filed, keyed by the field name each one resolved.
     *
     * @var array<string, mixed>
     */
    private static array $cache = [];

    /**
     * Applies $source for the duration of one run and restores the previous
     * one afterwards, so a call() inside a callable starts with its own
     * source. A cached factory value is built against one source: it lives
     * for one run, so the file is dropped at each run start.
     *
     * @param  array<int|string, mixed>|Container|null  $source
     */
    public static function withSource(array|Container|null $source, callable $run): mixed
    {
        self::clearCache();

        $previous = self::$source;
        self::$source = $source;

        try {
            return $run();
        } finally {
            self::$source = $previous;
        }
    }

    /**
     * Drops the filed values, at each run start and on demand through
     * Depends::clearCache().
     */
    public static function clearCache(): void
    {
        self::$cache = [];
    }

    /**
     * The value an earlier build of the run filed under $id, if any. Every
     * build files its value, so a cache: true marker reuses what an earlier
     * point of the field produced; a marker without the flag never reads
     * the file.
     *
     * @return array{found: bool, value: mixed}
     */
    public static function cachedValue(string $id): array
    {
        if (! array_key_exists($id, self::$cache)) {
            return ['found' => false, 'value' => null];
        }

        return ['found' => true, 'value' => self::$cache[$id]];
    }

    /**
     * Files $value under $id for the rest of the run.
     */
    public static function storeValue(string $id, mixed $value): void
    {
        self::$cache[$id] = $value;
    }

    /**
     * Whether the parameter's #[Depends] marker carries cache: true, as a
     * positional or a named argument.
     */
    public static function parameterCaches(ReflectionParameter $parameter): bool
    {
        return self::caches($parameter->getAttributes(Depends::class));
    }

    /**
     * Whether the property's #[Depends] marker carries cache: true.
     */
    public static function propertyCaches(ReflectionProperty $property): bool
    {
        return self::caches($property->getAttributes(Depends::class));
    }

    /**
     * @param  list<\ReflectionAttribute<Depends>>  $attributes
     */
    private static function caches(array $attributes): bool
    {
        foreach ($attributes as $attribute) {
            foreach ($attribute->getArguments() as $key => $value) {
                if (is_string($key) && strcasecmp($key, 'cache') !== 0) {
                    continue;
                }

                return (bool) $value;
            }
        }

        return false;
    }

    /**
     * Asks $source for $id: a plain array answers from its entries, a
     * Container is handed the declaration the id belongs to, so a subclass
     * can route it with a marker of its own. A definition the source does
     * not hold is a caught NotFoundException; any other container exception
     * propagates as-is.
     *
     * @param  array<int|string, mixed>|Container  $source
     * @return array{found: bool, value: mixed}
     */
    public static function fetch(
        array|Container $source,
        string|int $id,
        ReflectionParameter|ReflectionProperty $reflection,
    ): array {
        if (is_array($source)) {
            if (! array_key_exists($id, $source)) {
                return ['found' => false, 'value' => null];
            }

            return ['found' => true, 'value' => $source[$id]];
        }

        try {
            return ['found' => true, 'value' => $source->get($id, $reflection)];
        } catch (NotFoundException) {
            return ['found' => false, 'value' => null];
        }
    }

    /**
     * The value the source of the run holds for a model property, keyed by
     * the field name the model reads it under. A plain array of definitions
     * serves a marked property only: the payload stays the only source of an
     * unmarked one. A missing definition is not an error: the caller falls
     * back to the declared default and then to its own required-field error.
     *
     * @return array{found: bool, value: mixed}
     */
    public static function fetchProperty(string $fieldName, ReflectionProperty $property): array
    {
        $source = self::$source;

        if ($source === null) {
            return ['found' => false, 'value' => null];
        }

        $depends = $property->getAttributes(Depends::class) !== [];
        $caches = $depends && self::propertyCaches($property);

        if ($caches) {
            $cached = self::cachedValue($fieldName);

            if ($cached['found']) {
                return $cached;
            }
        }

        if (is_array($source)) {
            if (! $depends || ! array_key_exists($fieldName, $source)) {
                return ['found' => false, 'value' => null];
            }

            $definition = $source[$fieldName];
        } else {
            $fetched = self::fetch($source, $fieldName, $property);

            if (! $fetched['found']) {
                return ['found' => false, 'value' => null];
            }

            if (! $depends) {
                return $fetched;
            }

            $definition = $fetched['value'];
        }

        $value = self::build($definition, $source, 'property', $fieldName);

        self::storeValue($fieldName, $value);

        return ['found' => true, 'value' => $value];
    }

    /**
     * Builds the value a marked point receives. The definition must be a
     * callable factory: it is invoked, with the definitions its own
     * parameters name as its arguments, and the result is the value. A
     * definition that is not callable is an InvalidDependencyException,
     * reported against the marked point.
     *
     * @param  array<int|string, mixed>|Container  $source
     *
     * @throws InvalidDependencyException when the definition is not callable
     * @throws MaxDepthException when a chain of factories nests too deeply
     */
    public static function build(mixed $definition, array|Container $source, string $kind, ?string $id): mixed
    {
        if (! is_callable($definition)) {
            throw new InvalidDependencyException(sprintf(
                'The #[Depends] %s needs a callable factory for "%s", %s given.',
                $kind,
                $id ?? '',
                Value::typeName($definition),
            ));
        }

        // A cycle of factories stops at the depth limit instead of being
        // detected by id; every level of the chain holds stack, since the
        // arguments resolve other factories and the call may reach back here
        if (DepthGuard::depth() >= DepthGuard::limit()) {
            throw new MaxDepthException(sprintf(
                'Maximum dependency nesting depth of %d exceeded: the #[Depends] factories resolve each other too deeply.',
                DepthGuard::limit(),
            ));
        }

        DepthGuard::enter();

        try {
            return $definition(...self::factoryArguments($definition, $source));
        } finally {
            DepthGuard::leave();
        }
    }

    /**
     * The arguments of a factory: each declared parameter names a definition
     * of the same source, resolved exactly as the parameter of a call()
     * target is. The arguments travel as named arguments, so a parameter
     * left to its default costs nothing.
     *
     * @param  array<int|string, mixed>|Container  $source
     * @return array<string, mixed>
     */
    private static function factoryArguments(mixed $factory, array|Container $source): array
    {
        $reflection = self::reflectFactory($factory);

        if ($reflection === null || $reflection->isInternal()) {
            return [];
        }

        $factoryName = $reflection->getName();
        $arguments = [];

        foreach ($reflection->getParameters() as $parameter) {
            if ($parameter->isVariadic()) {
                continue;
            }

            if ($parameter->isPassedByReference()) {
                throw new InvalidBaseModelException(sprintf(
                    'The #[Depends] factory %s() cannot take $%s by reference.',
                    $factoryName,
                    $parameter->getName(),
                ));
            }

            $id = self::factoryArgumentId($parameter, $factoryName);
            $argument = self::factoryArgument($parameter, $id, $source, $factoryName);

            if ($argument !== null) {
                $arguments[$parameter->getName()] = $argument;
            }
        }

        return $arguments;
    }

    /**
     * The id a factory parameter asks for: the name its #[Alias] declares,
     * its own name otherwise. A definition named "db.read" is not a valid
     * parameter name, so the alias is the only way to consume it.
     *
     * @throws InvalidBaseModelException when the alias value is not a non-empty string
     */
    private static function factoryArgumentId(ReflectionParameter $parameter, string $factoryName): string
    {
        $attributes = $parameter->getAttributes(Alias::class);

        if ($attributes === []) {
            return $parameter->getName();
        }

        $arguments = $attributes[0]->getArguments();

        if ($arguments === []) {
            return $parameter->getName();
        }

        $alias = $arguments[0] ?? $arguments['name'] ?? null;

        if (! is_string($alias)) {
            throw new InvalidBaseModelException(sprintf(
                'The #[Alias] name of parameter $%s of the #[Depends] factory %s() must be a string, %s given.',
                $parameter->getName(),
                $factoryName,
                Value::typeName($alias),
            ));
        }

        if ($alias === '') {
            throw new InvalidBaseModelException(sprintf(
                'The #[Alias] name of parameter $%s of the #[Depends] factory %s() must not be empty.',
                $parameter->getName(),
                $factoryName,
            ));
        }

        return $alias;
    }

    /**
     * Resolves one factory parameter: the definition is asked for $id, its
     * #[Alias] name or its own, while the argument travels under the
     * parameter name the call itself needs. A parameter the source holds no
     * definition for is skipped when it declares a default, and fails when
     * it is required. A parameter marked #[Depends] is built like any other
     * marked point; an unmarked one receives the definition as it is.
     *
     * @param  array<int|string, mixed>|Container  $source
     * @return mixed the argument, or null when the parameter keeps its default
     */
    private static function factoryArgument(
        ReflectionParameter $parameter,
        string $id,
        array|Container $source,
        string $factoryName,
    ): mixed {
        $depends = $parameter->getAttributes(Depends::class) !== [];
        $caches = $depends && self::parameterCaches($parameter);

        if ($caches) {
            $cached = self::cachedValue($id);

            if ($cached['found']) {
                return $cached['value'];
            }
        }

        $fetched = self::fetch($source, $id, $parameter);

        if (! $fetched['found']) {
            if ($parameter->isOptional()) {
                return null;
            }

            throw new InvalidBaseModelException(sprintf(
                'The #[Depends] factory %s() needs a definition for "%s".',
                $factoryName,
                $id,
            ));
        }

        if (! $depends) {
            return $fetched['value'];
        }

        $value = self::build($fetched['value'], $source, 'factory parameter', $id);

        self::storeValue($id, $value);

        return $value;
    }

    /**
     * The reflection of a factory callable, so its parameters can be read
     * and handed to a Container as ReflectionParameter entries.
     */
    private static function reflectFactory(mixed $factory): ?ReflectionFunctionAbstract
    {
        if ($factory instanceof Closure) {
            return new ReflectionFunction($factory);
        }

        if (is_array($factory) && count($factory) === 2) {
            return new ReflectionMethod($factory[0], $factory[1]);
        }

        if (is_string($factory) && function_exists($factory)) {
            return new ReflectionFunction($factory);
        }

        if (is_string($factory) && str_contains($factory, '::')) {
            [$class, $method] = explode('::', $factory, 2);

            return new ReflectionMethod($class, $method);
        }

        if (is_object($factory) && is_callable($factory)) {
            return new ReflectionMethod($factory, '__invoke');
        }

        return null;
    }
}
