<?php

declare(strict_types=1);

namespace Attributes\Strictify\Internal;

use ArrayAccess;
use Attributes\Strictify\BaseModel;
use Attributes\Strictify\Exceptions\CallException;
use Attributes\Strictify\Exceptions\ValidationException;
use ReflectionClass;
use ReflectionFunction;
use ReflectionFunctionAbstract;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionParameter;

/**
 * Calls a callable, resolving each parameter from the params array first and
 * the dependencies source second:
 *
 * - a BaseModel parameter hydrates from a params entry named after it, from
 *   the next positional params entry, or from a dependency named after it;
 * - any other parameter takes a params entry named after it, the next
 *   positional params entry, a dependency named after it, or the next
 *   positional dependency.
 *
 * Keys of the dependencies source that no parameter asks for are ignored,
 * and a closure dependency is a factory: it is called and its result is
 * injected.
 *
 * @internal
 */
final class Caller
{
    /**
     * @param  array<string|int, mixed>  $params
     * @param  array<int|string, mixed>|ArrayAccess<array-key, mixed>  $dependencies
     */
    public static function call(string|callable $function, array $params, array|ArrayAccess $dependencies): mixed
    {
        $reflection = self::reflect($function);
        $isInternal = $reflection->isInternal();

        $arguments = [];
        $paramsCursor = 0;
        $dependenciesCursor = 0;
        $gap = false;

        foreach ($reflection->getParameters() as $parameter) {
            if ($parameter->isVariadic()) {
                break;
            }

            // Internal functions name their parameters inconsistently across
            // versions, so they are only matched positionally.
            $name = $isInternal ? null : $parameter->getName();
            $modelClass = $isInternal ? null : self::baseModelClass($parameter);

            if ($modelClass !== null) {
                $arguments = self::append(
                    $arguments,
                    self::modelArgument($modelClass, $name, $params, $dependencies, $paramsCursor),
                    $parameter,
                    $gap,
                );

                continue;
            }

            $argument = self::parameterArgument($name, $params, $dependencies, $paramsCursor, $dependenciesCursor);

            if ($argument !== null) {
                $arguments = self::append($arguments, $argument['value'], $parameter, $gap);

                continue;
            }

            if ($parameter->isDefaultValueAvailable()) {
                $gap = true;

                continue;
            }

            // A #[\SensitiveParameter] parameter is reported positionally:
            // the named message would disclose the parameter name.
            // Internal functions name their parameters too.
            if (self::isSensitiveParameter($parameter)) {
                throw new CallException(sprintf(
                    'No value provided for parameter %d of %s().',
                    $parameter->getPosition() + 1,
                    $reflection->getName(),
                ));
            }

            throw new CallException(sprintf(
                'No value provided for parameter $%s of %s().',
                $parameter->getName(),
                $reflection->getName(),
            ));
        }

        if ($reflection->isVariadic() && !$gap) {
            while (($positional = self::nextPositional($params, $paramsCursor)) !== null) {
                $arguments[] = $positional['value'];
            }

            while (($positional = self::nextPositional($dependencies, $dependenciesCursor)) !== null) {
                $arguments[] = self::dependencyValue($positional['value']);
            }
        }

        return self::invoke($function, $reflection, $arguments);
    }

    /**
     * Appends the argument for a parameter. Past a skipped optional parameter
     * the value is passed by name, or it would land on the wrong parameter.
     *
     * @param  array<int|string, mixed>  $arguments
     * @return array<int|string, mixed>
     */
    private static function append(array $arguments, mixed $value, ReflectionParameter $parameter, bool $gap): array
    {
        if ($gap) {
            $arguments[$parameter->getName()] = $value;

            return $arguments;
        }

        $arguments[] = $value;

        return $arguments;
    }

    /**
     * The model instance for a BaseModel parameter: the params entry named
     * after it, the next positional params entry, or a dependency named after
     * it, each used as the raw data. No source at all hydrates an empty
     * payload, so the missing fields are reported the way validate() does.
     *
     * @param  array<string|int, mixed>  $params
     * @param  array<int|string, mixed>|ArrayAccess<array-key, mixed>  $dependencies
     */
    private static function modelArgument(
        string $modelClass,
        ?string $name,
        array $params,
        array|ArrayAccess $dependencies,
        int &$paramsCursor,
    ): BaseModel {
        $rawData = self::modelRawData($name, $params, $dependencies, $paramsCursor);

        if ($rawData instanceof $modelClass) {
            return $rawData;
        }

        if (!is_array($rawData)) {
            throw new ValidationException([
                $name ?? $modelClass => ['Must be ' . $modelClass],
            ]);
        }

        return Hydrator::hydrate($rawData, (new ReflectionClass($modelClass))->newInstanceWithoutConstructor());
    }

    /**
     * The value for a parameter that is not a model: the params entry named
     * after it, the next positional params entry, a dependency named after it,
     * then the next positional dependency.
     *
     * @param  array<string|int, mixed>  $params
     * @param  array<int|string, mixed>|ArrayAccess<array-key, mixed>  $dependencies
     */
    private static function parameterArgument(
        ?string $name,
        array $params,
        array|ArrayAccess $dependencies,
        int &$paramsCursor,
        int &$dependenciesCursor,
    ): ?array {
        if ($name !== null && array_key_exists($name, $params)) {
            return ['value' => $params[$name]];
        }

        $positional = self::nextPositional($params, $paramsCursor);

        if ($positional !== null) {
            return $positional;
        }

        if ($name !== null) {
            $dependency = self::namedDependency($dependencies, $name);

            if ($dependency !== null) {
                return $dependency;
            }
        }

        $positional = self::nextPositional($dependencies, $dependenciesCursor);

        if ($positional !== null) {
            return ['value' => self::dependencyValue($positional['value'])];
        }

        return null;
    }

    /**
     * The raw data of a model parameter: the params entry named after it, the
     * next positional params entry, or a dependency named after it. No source
     * at all is an empty payload, so the missing fields are reported the way
     * validate() does.
     *
     * @param  array<string|int, mixed>  $params
     * @param  array<int|string, mixed>|ArrayAccess<array-key, mixed>  $dependencies
     */
    private static function modelRawData(
        ?string $name,
        array $params,
        array|ArrayAccess $dependencies,
        int &$paramsCursor,
    ): mixed {
        if ($name !== null && array_key_exists($name, $params)) {
            return $params[$name];
        }

        $positional = self::nextPositional($params, $paramsCursor);

        if ($positional !== null) {
            return $positional['value'];
        }

        if ($name === null) {
            return [];
        }

        $dependency = self::namedDependency($dependencies, $name);

        return $dependency === null ? [] : $dependency['value'];
    }

    /**
     * The dependency stored under $name.
     *
     * @param  array<int|string, mixed>|ArrayAccess<array-key, mixed>  $dependencies
     */
    private static function namedDependency(array|ArrayAccess $dependencies, string $name): ?array
    {
        if (is_array($dependencies)) {
            if (!array_key_exists($name, $dependencies)) {
                return null;
            }

            return ['value' => self::dependencyValue($dependencies[$name])];
        }

        if (!$dependencies->offsetExists($name)) {
            return null;
        }

        return ['value' => self::dependencyValue($dependencies->offsetGet($name))];
    }

    /**
     * A dependency holding a closure is a factory: it is called and the result
     * is injected. Any other value is injected as it is.
     */
    private static function dependencyValue(mixed $value): mixed
    {
        return $value instanceof \Closure ? $value() : $value;
    }

    /**
     * The reflection of the target callable.
     */
    private static function reflect(string|callable $function): ReflectionFunctionAbstract
    {
        if ($function instanceof \Closure) {
            return new ReflectionFunction($function);
        }

        if (is_string($function) && function_exists($function)) {
            return new ReflectionFunction($function);
        }

        if (is_string($function) && str_contains($function, '::')) {
            [$class, $method] = explode('::', $function, 2);

            return new ReflectionMethod($class, $method);
        }

        if (is_array($function) && count($function) === 2) {
            return new ReflectionMethod($function[0], $function[1]);
        }

        if (is_object($function) && is_callable($function)) {
            return new ReflectionMethod($function, '__invoke');
        }

        throw new \TypeError(sprintf(
            'call(): Argument #1 ($function) must be of type string|callable, %s given',
            Value::typeName($function),
        ));
    }

    /**
     * Whether the parameter carries the #[\SensitiveParameter] attribute
     * (a PHP 8.4+ core attribute; absent on older versions).
     */
    private static function isSensitiveParameter(ReflectionParameter $parameter): bool
    {
        return $parameter->getAttributes(\SensitiveParameter::class) !== [];
    }

    /**
     * The BaseModel subclass of a single class-typed parameter, when any.
     */
    private static function baseModelClass(ReflectionParameter $parameter): ?string
    {
        $type = $parameter->getType();

        if (!$type instanceof ReflectionNamedType || $type->isBuiltin()) {
            return null;
        }

        $class = ltrim($type->getName(), '\\');

        if (strcasecmp($class, 'self') === 0 || strcasecmp($class, 'parent') === 0) {
            return null;
        }

        if (!class_exists($class) || !is_subclass_of($class, BaseModel::class)) {
            return null;
        }

        return $class;
    }

    /**
     * Takes the next unused positional entry of a params or dependencies
     * source. Named entries are matched against parameter names and skipped
     * here.
     *
     * @param  array<string|int, mixed>|ArrayAccess<array-key, mixed>  $source
     * @return array{value: mixed}|null
     */
    private static function nextPositional(array|ArrayAccess $source, int &$cursor): ?array
    {
        if (is_array($source)) {
            $count = count($source);

            while ($cursor < $count) {
                $current = $cursor;
                $cursor++;

                if (array_key_exists($current, $source)) {
                    return ['value' => $source[$current]];
                }
            }

            return null;
        }

        $current = $cursor;
        $cursor++;

        if (!$source->offsetExists($current)) {
            return null;
        }

        return ['value' => $source->offsetGet($current)];
    }

    /**
     * Invokes the callable with the built argument list.
     *
     * @param  array<int|string, mixed>  $arguments
     */
    private static function invoke(
        string|callable $function,
        ReflectionFunctionAbstract $reflection,
        array $arguments,
    ): mixed {
        if ($reflection instanceof ReflectionMethod) {
            if (is_array($function)) {
                return $reflection->invokeArgs($function[0], $arguments);
            }

            if (is_string($function) && str_contains($function, '::')) {
                return $reflection->invokeArgs(null, $arguments);
            }

            if (is_object($function)) {
                return $reflection->invokeArgs($function, $arguments);
            }
        }

        return $function(...$arguments);
    }
}
