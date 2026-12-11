<?php

declare(strict_types=1);

namespace Attributes\Strictify\Internal;

use ArrayAccess;
use Attributes\Strictify\BaseModel;
use Attributes\Strictify\Depends;
use Attributes\Strictify\Exceptions\CallException;
use Attributes\Strictify\Exceptions\InvalidBaseModelException;
use Attributes\Strictify\Exceptions\ValidationException;
use Attributes\Strictify\Fields\Alias;
use ReflectionClass;
use ReflectionFunction;
use ReflectionFunctionAbstract;
use ReflectionIntersectionType;
use ReflectionMethod;
use ReflectionParameter;
use ReflectionUnionType;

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
 * A parameter carrying #[Alias] reads its entries and reports its errors under
 * the alias name instead of its own. A parameter whose type hint names a
 * class that does not exist can never be satisfied and is reported as a field
 * error, one message per missing class arm of a union, intersection or DNF
 * hint; a nullable hint still accepts null and reports them only for a
 * non-null value. A union hint with exactly one BaseModel arm hydrates that
 * model from an array payload and passes any other payload through untouched.
 * Keys of the dependencies source that no parameter asks for are
 * ignored, and a dependency holding a closure tagged #[Depends] is a factory:
 * it is called and its result is injected; any other value, an untagged
 * closure included, is injected as it is.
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
            $fieldName = $name;

            $hint = null;

            if (! $isInternal) {
                // The #[Alias] name when the parameter carries one, its own
                // name otherwise: the field name it reads its payload from and
                // the prefix of its error paths.
                $fieldName = self::fieldName($parameter, $name, $reflection);

                $hint = self::resolveHint($parameter);

                if ($hint['unsatisfiable'] && ! $hint['nullable']) {
                    self::throwMissingClasses($parameter, $fieldName, $hint['missing'], $reflection);
                }

                if ($hint['model'] !== null) {
                    $modelArgument = self::modelArgument(
                        $hint['model'],
                        $hint['fromUnion'],
                        $fieldName,
                        $params,
                        $dependencies,
                        $paramsCursor,
                    );

                    if ($modelArgument !== null) {
                        $arguments = self::append($arguments, $modelArgument['value'], $parameter, $gap);

                        continue;
                    }
                }
            }

            $argument = self::parameterArgument($fieldName, $params, $dependencies, $paramsCursor, $dependenciesCursor);

            if ($argument !== null) {
                if ($hint !== null && $hint['unsatisfiable'] && $argument['value'] !== null) {
                    self::throwMissingClasses($parameter, $fieldName, $hint['missing'], $reflection);
                }

                $arguments = self::append($arguments, $argument['value'], $parameter, $gap);

                continue;
            }

            if ($parameter->isDefaultValueAvailable()) {
                $gap = true;

                continue;
            }

            // A #[\\SensitiveParameter] parameter is reported positionally:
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

        if ($reflection->isVariadic() && ! $gap) {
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
     * The name a parameter reads its payload from, and the prefix of its error
     * paths: the #[Alias] name when the parameter carries one, its own name
     * otherwise.
     *
     * @throws InvalidBaseModelException when the alias value is not a non-empty string
     */
    private static function fieldName(
        ReflectionParameter $parameter,
        ?string $name,
        ReflectionFunctionAbstract $reflection,
    ): ?string {
        $attributes = $parameter->getAttributes(Alias::class);

        if ($attributes === []) {
            return $name;
        }

        $arguments = $attributes[0]->getArguments();

        if ($arguments === []) {
            return $name;
        }

        $alias = $arguments[0];

        if (! is_string($alias)) {
            throw new InvalidBaseModelException(sprintf(
                'The #[Alias] name of parameter $%s of %s() must be a string, %s given.',
                $name ?? '',
                $reflection->getName(),
                Value::typeName($alias),
            ));
        }

        if ($alias === '') {
            throw new InvalidBaseModelException(sprintf(
                'The #[Alias] name of parameter $%s of %s() must not be empty.',
                $name ?? '',
                $reflection->getName(),
            ));
        }

        return $alias;
    }

    /**
     * Resolves the class arms of a userland parameter type hint before any
     * value is looked up: the model to hydrate and the class names that do
     * not exist.
     *
     * A hint no non-null value can satisfy is reported instead of passing
     * the raw payload to the callable, which would only make the engine
     * raise a TypeError that points at library internals. A nullable hint
     * still accepts null, so its missing classes are reported only once a
     * non-null value is chosen.
     *
     * @return array{model: ?string, fromUnion: bool, missing: list<string>, unsatisfiable: bool, nullable: bool}
     */
    private static function resolveHint(ReflectionParameter $parameter): array
    {
        $hint = [
            'model' => null,
            'fromUnion' => false,
            'missing' => [],
            'unsatisfiable' => false,
            'nullable' => false,
        ];

        $type = $parameter->getType();

        if ($type === null) {
            return $hint;
        }

        $hint['nullable'] = $type->allowsNull();

        if ($type instanceof ReflectionUnionType || $type instanceof ReflectionIntersectionType) {
            $arms = $type->getTypes();
            $intersection = $type instanceof ReflectionIntersectionType;

            $satisfiable = false;
            $missing = [];

            foreach ($arms as $arm) {
                if ($arm instanceof ReflectionIntersectionType) {
                    // Every member of an intersection must resolve: the value
                    // has to be an instance of all of them.
                    $armSatisfiable = true;

                    foreach ($arm->getTypes() as $member) {
                        if (self::resolveHintClass($parameter, $member->getName()) !== null) {
                            continue;
                        }

                        $armSatisfiable = false;
                        $missing[] = $member->getName();
                    }

                    if ($armSatisfiable) {
                        $satisfiable = true;
                    }

                    continue;
                }

                if ($arm->isBuiltin()) {
                    // A null arm accepts no non-null value
                    if ($arm->getName() !== 'null') {
                        $satisfiable = true;
                    }

                    continue;
                }

                if (self::resolveHintClass($parameter, $arm->getName()) !== null) {
                    $satisfiable = true;
                } else {
                    $missing[] = $arm->getName();
                }
            }

            if ($satisfiable) {
                if (! $intersection) {
                    // The only BaseModel arm of a union: an array payload
                    // then hydrates one model without ambiguity.
                    $model = null;
                    $models = 0;

                    foreach ($arms as $arm) {
                        if ($arm instanceof ReflectionIntersectionType || $arm->isBuiltin()) {
                            continue;
                        }

                        $class = self::resolveHintClass($parameter, $arm->getName());

                        if ($class !== null && is_subclass_of($class, BaseModel::class)) {
                            $model = $class;
                            $models++;
                        }
                    }

                    if ($models === 1) {
                        $hint['model'] = $model;
                        $hint['fromUnion'] = true;
                    }
                }

                return $hint;
            }

            $hint['missing'] = $missing;
            $hint['unsatisfiable'] = true;

            return $hint;
        }

        if ($type->isBuiltin()) {
            return $hint;
        }

        $name = $type->getName();
        $class = self::resolveHintClass($parameter, $name);

        if ($class !== null) {
            if (is_subclass_of($class, BaseModel::class)) {
                $hint['model'] = $class;
            }

            return $hint;
        }

        $hint['missing'] = [$name];
        $hint['unsatisfiable'] = true;

        return $hint;
    }

    /**
     * Resolves a hint class name the way the engine resolves a type hint:
     * `self` and `parent` against the declaring scope, every other name with
     * autoloading, so a model the run has not loaded yet still resolves.
     * Returns null when the name does not resolve.
     */
    private static function resolveHintClass(ReflectionParameter $parameter, string $name): ?string
    {
        if (strcasecmp($name, 'self') === 0) {
            return $parameter->getDeclaringClass()?->getName();
        }

        if (strcasecmp($name, 'parent') === 0) {
            return $parameter->getDeclaringClass()?->getParentClass()?->getName();
        }

        $name = ltrim($name, '\\');

        return self::hintExists($name) ? $name : null;
    }

    /**
     * Whether the hint class resolves, with autoloading: a model the run has
     * not loaded yet still hydrates.
     */
    private static function hintExists(string $class): bool
    {
        return class_exists($class) || interface_exists($class) || enum_exists($class);
    }

    /**
     * Reports the class names of a parameter whose type hint no non-null
     * value can satisfy, one message each: no value can satisfy such a hint,
     * so the parameter fails like any other field instead of reaching the
     * callable and making the engine raise a TypeError that points at
     * library internals.
     *
     * @param  list<string>  $classes
     * @throws ValidationException always
     */
    private static function throwMissingClasses(
        ReflectionParameter $parameter,
        ?string $fieldName,
        array $classes,
        ReflectionFunctionAbstract $reflection,
    ): never {
        // A #[\\SensitiveParameter] parameter is reported positionally: the
        // named message would disclose the parameter name in the error.
        $named = ! self::isSensitiveParameter($parameter);

        $messages = [];

        foreach ($classes as $class) {
            $messages[] = $named
                ? sprintf(
                    'The type hint class %s of parameter $%s of %s() does not exist.',
                    $class,
                    $parameter->getName(),
                    $reflection->getName(),
                )
                : sprintf(
                    'The type hint class %s of parameter %d of %s() does not exist.',
                    $class,
                    $parameter->getPosition() + 1,
                    $reflection->getName(),
                );
        }

        throw new ValidationException([$fieldName ?? $classes[0] => $messages]);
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
     * The argument a BaseModel parameter takes: the params entry named after
     * its field, the next positional params entry, or a dependency named after
     * its field, each used as the raw data. No source at all reports the same
     * type error as a source that is not an array. Hydration errors carry the
     * field name as their path prefix.
     *
     * A model that is one arm of a union hint leaves a missing payload and a
     * non-array payload to the generic parameter path: another arm of the
     * hint may accept them, so they are passed through untouched.
     *
     * @param  array<string|int, mixed>  $params
     * @param  array<int|string, mixed>|ArrayAccess<array-key, mixed>  $dependencies
     * @return array{value: mixed}|null the argument when the model took it, null when a union arm left it to the generic path
     */
    private static function modelArgument(
        string $modelClass,
        bool $fromUnion,
        ?string $fieldName,
        array $params,
        array|ArrayAccess $dependencies,
        int &$paramsCursor,
    ): ?array {
        $raw = self::modelRawData($fieldName, $params, $dependencies, $paramsCursor);

        if ($raw === null) {
            if ($fromUnion) {
                return null;
            }

            throw new ValidationException([
                $fieldName ?? $modelClass => ['Must be '.$modelClass],
            ]);
        }

        $rawData = $raw['value'];

        if ($rawData instanceof $modelClass) {
            // An already built model is passed through as it is
            return ['value' => $rawData];
        }

        if ($fromUnion && ! is_array($rawData)) {
            // Another arm of the union hint may accept the payload
            return ['value' => $rawData];
        }

        if (! is_array($rawData)) {
            throw new ValidationException([
                $fieldName ?? $modelClass => ['Must be '.$modelClass],
            ]);
        }

        return ['value' => Hydrator::hydrate(
            $rawData,
            (new ReflectionClass($modelClass))->newInstanceWithoutConstructor(),
            $fieldName,
        )];
    }

    /**
     * The value for a parameter that is not a model: the params entry named
     * after its field, the next positional params entry, a dependency named
     * after its field, then the next positional dependency.
     *
     * @param  array<string|int, mixed>  $params
     * @param  array<int|string, mixed>|ArrayAccess<array-key, mixed>  $dependencies
     */
    private static function parameterArgument(
        ?string $fieldName,
        array $params,
        array|ArrayAccess $dependencies,
        int &$paramsCursor,
        int &$dependenciesCursor,
    ): ?array {
        if ($fieldName !== null && array_key_exists($fieldName, $params)) {
            return ['value' => $params[$fieldName]];
        }

        $positional = self::nextPositional($params, $paramsCursor);

        if ($positional !== null) {
            return $positional;
        }

        if ($fieldName !== null) {
            $dependency = self::namedDependency($dependencies, $fieldName);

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
     * The raw data of a model parameter: the params entry named after its
     * field, the next positional params entry, or a dependency named after its
     * field. No source at all is null, so the parameter reports its own type
     * error.
     *
     * @param  array<string|int, mixed>  $params
     * @param  array<int|string, mixed>|ArrayAccess<array-key, mixed>  $dependencies
     * @return array{value: mixed}|null the raw data when a source exists, null when none does
     */
    private static function modelRawData(
        ?string $fieldName,
        array $params,
        array|ArrayAccess $dependencies,
        int &$paramsCursor,
    ): ?array {
        if ($fieldName !== null && array_key_exists($fieldName, $params)) {
            return ['value' => $params[$fieldName]];
        }

        $positional = self::nextPositional($params, $paramsCursor);

        if ($positional !== null) {
            return $positional;
        }

        if ($fieldName === null) {
            return null;
        }

        return self::namedDependency($dependencies, $fieldName);
    }

    /**
     * The dependency stored under $name.
     *
     * @param  array<int|string, mixed>|ArrayAccess<array-key, mixed>  $dependencies
     */
    private static function namedDependency(array|ArrayAccess $dependencies, string $name): ?array
    {
        if (is_array($dependencies)) {
            if (! array_key_exists($name, $dependencies)) {
                return null;
            }

            return ['value' => self::dependencyValue($dependencies[$name])];
        }

        if (! $dependencies->offsetExists($name)) {
            return null;
        }

        return ['value' => self::dependencyValue($dependencies->offsetGet($name))];
    }

    /**
     * A dependency holding a closure tagged #[Depends] is a factory: it is
     * called and its result is injected. Any other value, an untagged closure
     * included, is injected as it is: the closure is the value.
     */
    private static function dependencyValue(mixed $value): mixed
    {
        if ($value instanceof \Closure && self::closureIsDepends($value)) {
            return $value();
        }

        return $value;
    }

    /**
     * Whether the closure's function carries #[Depends], the marker that turns
     * a closure dependency into a factory. A closure built from a named
     * function or method (Closure::fromCallable(), first-class callable
     * syntax) reports that declaration's attributes, so the marker on the
     * declaration counts too.
     */
    private static function closureIsDepends(\Closure $closure): bool
    {
        return (new ReflectionFunction($closure))->getAttributes(Depends::class) !== [];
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
     * Whether the parameter carries the #[\\SensitiveParameter] attribute
     * (a PHP 8.4+ core attribute; absent on older versions).
     */
    private static function isSensitiveParameter(ReflectionParameter $parameter): bool
    {
        return $parameter->getAttributes(\SensitiveParameter::class) !== [];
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

        if (! $source->offsetExists($current)) {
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
