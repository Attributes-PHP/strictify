<?php

declare(strict_types=1);

namespace Attributes\Strictify\Internal;

use Attributes\Strictify\BaseModel;
use Attributes\Strictify\CallConfigs;
use Attributes\Strictify\Container;
use Attributes\Strictify\Depends;
use Attributes\Strictify\Exceptions\InvalidBaseModelException;
use Attributes\Strictify\Exceptions\InvalidDependencyException;
use Attributes\Strictify\Exceptions\MaxDepthException;
use Attributes\Strictify\Exceptions\NotFoundException;
use Attributes\Strictify\Fields\Alias;
use Attributes\Strictify\Fields\ConfigAwareConstraint;
use Attributes\Strictify\ModelConfigs;
use Closure;
use ReflectionClass;
use ReflectionFunction;
use ReflectionFunctionAbstract;
use ReflectionIntersectionType;
use ReflectionMethod;
use ReflectionParameter;
use ReflectionProperty;
use ReflectionUnionType;

/**
 * The dependencies of one call() run: the plain array or the Container the
 * caller handed over, installed for the whole validate() walk so a nested
 * model resolves the properties its payload leaves empty from the same
 * source. A point marked #[Depends] — a parameter of the call() target or a
 * property of a hydrated model — has its definition built by a callable
 * factory; every other point takes the definition as it is, a factory
 * parameter declaring a BaseModel class hydrating an array into that model.
 * Every argument a factory resolves passes the type check of its parameter,
 * under the #[CallConfigs] of the factory.
 *
 * Every build is filed under the field name it resolved for the rest of the
 * run, and a marker carrying useCache: true reads that file instead of
 * building again. The file is dropped when an outermost run starts, by
 * Depends::cacheClear(), and when the cache scope changes; a nested call()
 * shares the file of the run it was called from, and the request scope keeps
 * the filed values across runs.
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
     * The call() runs in progress. A nested run shares the cache of the run
     * it was called from, so only the outermost one starts from an empty
     * file.
     */
    private static int $callDepth = 0;

    /**
     * The lifetime of the filed values: false drops them when a run starts,
     * true keeps them for the request until Depends::cacheClear().
     */
    private static bool $perRequest = false;

    /**
     * Applies $source for the duration of one run and restores the previous
     * one afterwards, so a call() inside a callable starts with its own
     * source. A cached factory value is built against one source: it lives
     * for one run in the default scope. A nested run reuses the values the
     * run it was called from filed, so only the outermost run starts from an
     * empty file, and the request scope keeps them across runs.
     *
     * @param  array<int|string, mixed>|Container|null  $source
     */
    public static function withSource(array|Container|null $source, callable $run): mixed
    {
        if (self::$callDepth === 0 && ! self::$perRequest) {
            self::clearCache();
        }

        self::$callDepth++;

        $previous = self::$source;
        self::$source = $source;

        try {
            return $run();
        } finally {
            self::$callDepth--;
            self::$source = $previous;
        }
    }

    /**
     * The lifetime of the filed values: 'run' (the default) drops them when
     * a run starts, 'request' keeps them across runs until
     * Depends::cacheClear(). Changing the scope drops the filed values, so
     * the new lifetime starts from an empty file; setting the same scope
     * twice is a no-op.
     *
     * @throws \ValueError when $per is neither 'run' nor 'request'
     */
    public static function cacheScope(string $per): void
    {
        $perRequest = match (strtolower($per)) {
            'run' => false,
            'request' => true,
            default => throw new \ValueError(sprintf(
                'Attributes\\Strictify\\Depends::cacheScope(): Argument #1 ($per) must be "request" or "run", "%s" given',
                $per,
            )),
        };

        if ($perRequest !== self::$perRequest) {
            self::clearCache();
        }

        self::$perRequest = $perRequest;
    }

    /**
     * Drops the filed values: on demand through Depends::cacheClear(), when
     * an outermost run starts in the default scope, and when the cache scope
     * changes.
     */
    public static function clearCache(): void
    {
        self::$cache = [];
    }

    /**
     * The value an earlier build of the run filed under $id, if any. Every
     * build files its value, so a useCache: true marker reuses what an earlier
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
     * Whether the parameter's #[Depends] marker carries useCache: true, as a
     * positional or a named argument.
     */
    public static function parameterCaches(ReflectionParameter $parameter): bool
    {
        return self::caches($parameter->getAttributes(Depends::class));
    }

    /**
     * Whether the property's #[Depends] marker carries useCache: true.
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
                if (is_string($key) && strcasecmp($key, 'useCache') !== 0) {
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
     * reported against the marked point. A run without a dependency source
     * resolves every definition as missing.
     *
     * @param  array<int|string, mixed>|Container|null  $source
     *
     * @throws InvalidDependencyException when the definition is not callable
     * @throws MaxDepthException when a chain of factories nests too deeply
     */
    public static function build(mixed $definition, array|Container|null $source, string $kind, ?string $id): mixed
    {
        $source ??= [];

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
     * Resolves the value an attribute implementing Fields\Dependency provides
     * for a field: setFieldName() receives the resolved field name first,
     * then resolve() is called like a callable factory — its parameters
     * resolve from the active dependencies as-is unless they are marked
     * #[Depends], under the #[CallConfigs] of the method. The source of the
     * run, which a plain validate() leaves without one. A provider that
     * cannot provide a value throws NotFoundException from resolve();
     * Strictify catches it and the caller applies the declared default or
     * required-value rule. Any other exception propagates as-is.
     *
     * @param  ModelConfigs|CallConfigs  $configs  the configs of what the
     *                                             attribute constrains
     * @return array{found: bool, value: mixed}
     */
    public static function resolveProvider(
        object $provider,
        string $fieldName,
        ModelConfigs|CallConfigs $configs,
    ): array {
        if ($provider instanceof ConfigAwareConstraint) {
            $provider->setConfigs($configs);
        }

        $provider->setFieldName($fieldName);

        try {
            $value = self::build([$provider, 'resolve'], self::$source, 'constraint', $fieldName);
        } catch (NotFoundException) {
            return ['found' => false, 'value' => null];
        }

        return ['found' => true, 'value' => $value];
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

        // A factory that declares no strict follows the run it builds in,
        // the way a parameter of the call() target does
        $configs = ResolvedCallConfigs::resolve($reflection)->effective();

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
            $argument = self::factoryArgument($parameter, $id, $source, $factoryName, $configs);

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
     * marked point; an unmarked one receives the definition as it is, a
     * model parameter hydrating an array into the model it declares.
     *
     * Either way the argument passes the type check of its parameter, under
     * the #[CallConfigs] of the factory: strict requires the declared type,
     * loose coerces a scalar, and a mismatch reports under $id.
     *
     * @param  array<int|string, mixed>|Container  $source
     * @return mixed the argument, or null when the parameter keeps its default
     */
    private static function factoryArgument(
        ReflectionParameter $parameter,
        string $id,
        array|Container $source,
        string $factoryName,
        ResolvedCallConfigs $configs,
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

        if ($depends) {
            $value = self::build($fetched['value'], $source, 'factory parameter', $id);

            self::storeValue($id, $value);
        } else {
            $value = self::hydrateFactoryDefinition($parameter, $id, $fetched['value']);
        }

        ParameterTypeCheck::check(
            $parameter,
            $id,
            ParameterTypeCheck::isSensitive($parameter),
            $configs->strict,
            $value,
        );

        return $value;
    }

    /**
     * The only direct BaseModel arm a factory parameter declares, or null
     * when its hint names no model, several models or an intersection. Other
     * arms keep their definition as it is, since the engine owns those.
     */
    private static function factoryParameterModel(ReflectionParameter $parameter): ?string
    {
        $type = $parameter->getType();

        if ($type === null || $type instanceof ReflectionIntersectionType) {
            return null;
        }

        $arms = $type instanceof ReflectionUnionType ? $type->getTypes() : [$type];
        $model = null;
        $models = 0;

        foreach ($arms as $arm) {
            if ($arm instanceof ReflectionIntersectionType || $arm->isBuiltin()) {
                continue;
            }

            $class = self::resolveFactoryArmClass($parameter, $arm->getName());

            if ($class === null) {
                continue;
            }

            if (is_a($class, BaseModel::class, true)) {
                $model = $class;
                $models++;
            }
        }

        return $models === 1 ? $model : null;
    }

    /**
     * Resolves one arm of a factory parameter type hint the way the engine
     * resolves a type hint: `self` and `parent` against the declaring scope,
     * every other name with autoloading, so a model the run has not loaded
     * yet still hydrates. Returns null when the name does not resolve.
     */
    private static function resolveFactoryArmClass(ReflectionParameter $parameter, string $name): ?string
    {
        if (strcasecmp($name, 'self') === 0) {
            return $parameter->getDeclaringClass()?->getName();
        }

        if (strcasecmp($name, 'parent') === 0) {
            return $parameter->getDeclaringClass()?->getParentClass()?->getName();
        }

        $name = ltrim($name, '\\');

        // class_exists() autoloads, so a model the run has not loaded
        // yet still hydrates
        return class_exists($name) ? $name : null;
    }

    /**
     * Hydrates an array definition into the model a factory parameter
     * declares, through the same validate() flow a call() parameter goes
     * through, so the factory receives the same model either way. The errors
     * travel under $id, the definition the parameter resolved. A definition
     * that is not an array, or a parameter that declares no model class, is
     * handed over as it is.
     */
    private static function hydrateFactoryDefinition(
        ReflectionParameter $parameter,
        string $id,
        mixed $definition,
    ): mixed {
        if (! is_array($definition)) {
            return $definition;
        }

        $class = self::factoryParameterModel($parameter);

        if ($class === null) {
            return $definition;
        }

        $model = (new ReflectionClass($class))->newInstanceWithoutConstructor();

        return Hydrator::hydrate($definition, $model, $id);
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
