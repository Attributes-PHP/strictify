<?php

declare(strict_types=1);

namespace Attributes\Strictify\Internal;

use Attributes\Strictify\BaseModel;
use Attributes\Strictify\Container;
use Attributes\Strictify\Depends;
use Attributes\Strictify\Exceptions\CallException;
use Attributes\Strictify\Exceptions\InvalidBaseModelException;
use Attributes\Strictify\Exceptions\ValidationException;
use Attributes\Strictify\Fields\Alias;
use Attributes\Strictify\Fields\Dependency;
use Attributes\Strictify\Fields\Union;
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
 * A parameter carrying #[Depends] has the definition it resolves built by a
 * callable factory, and a marker carrying useCache: true reuses the value an
 * earlier point of the same field built during the run; a nested call()
 * shares that file. An unmarked parameter takes the definition as it is, a
 * closure included. An attribute implementing Fields\Dependency provides the
 * value the parameter takes when the payload omits its key, exactly like a
 * definition; the payload always wins.
 *
 * A parameter carrying #[Alias] reads its entries and reports its errors under
 * the alias name instead of its own; without one, the #[CallConfigs]
 * aliasGenerator of the callable derives the name from the parameter name.
 * The value of a parameter follows the #[CallConfigs] of the callable the way
 * a model property follows the ModelConfigs of its class: the string
 * normalizations run first, then the type hint (strict by default, loose when
 * the callable asks for it) and finally the constraint attributes the
 * parameter declares.
 *
 * A parameter whose type hint names a class that does not exist can never be
 * satisfied and is reported as a field error, one message per missing class
 * arm of a union, intersection or DNF hint; a nullable hint still accepts
 * null and reports them only for a non-null value. A union hint tries each
 * direct BaseModel arm until one hydrates an array payload successfully,
 * in declaration order unless a #[Union] attribute of the parameter declares
 * the arm order; a payload that belongs to another arm of the hint passes
 * through untouched.
 *
 * @internal
 */
final class Caller
{
    /**
     * @param  array<string|int, mixed>  $params
     * @param  array<int|string, mixed>|Container  $dependencies
     */
    public static function call(string|callable $function, array $params, array|Container $dependencies): mixed
    {
        return Dependencies::withSource(
            $dependencies,
            static fn (): mixed => self::dispatch($function, $params, $dependencies),
        );
    }

    /**
     * Builds the argument list and invokes the callable, with the container of
     * the run already installed for the models it hydrates.
     *
     * @param  array<string|int, mixed>  $params
     * @param  array<int|string, mixed>|Container  $dependencies
     */
    private static function dispatch(string|callable $function, array $params, array|Container $dependencies): mixed
    {
        $reflection = self::reflect($function);
        $isInternal = $reflection->isInternal();
        // A mode the callable declares wins; an undeclared one follows the
        // run, and the strict_types of the calling file at the top
        $configs = ResolvedCallConfigs::resolve($reflection)->effective();
        $sources = new CallSources($params, $dependencies);

        $arguments = [];
        $gap = false;

        $parameters = $reflection->getParameters();
        $variadic = $reflection->isVariadic() ? $parameters[count($parameters) - 1] : null;
        $variadicContext = null;

        if ($variadic !== null && ! $isInternal) {
            $variadicContext = self::context($variadic, $reflection, $configs);
        }

        foreach ($parameters as $parameter) {
            if ($parameter->isVariadic()) {
                break;
            }

            // Internal functions name their parameters inconsistently across
            // versions, so they are only matched positionally and never
            // checked against a hint or a constraint.
            $context = $isInternal ? null : self::context($parameter, $reflection, $configs);

            if ($context !== null) {
                $hint = self::resolveHint($parameter);

                if ($hint['unsatisfiable'] && ! $hint['nullable']) {
                    self::throwMissingClasses($context, $hint['missing']);
                }

                if ($hint['models'] !== []) {
                    $modelArgument = self::modelArgument($hint['models'], $hint['fromUnion'], $context, $sources);

                    if ($modelArgument !== null) {
                        $arguments = self::append($arguments, $modelArgument['value'], $parameter, $gap);

                        continue;
                    }
                }
            } else {
                $hint = self::emptyHint();
            }

            $argument = self::parameterArgument($context, $sources, $parameter);

            if ($argument !== null) {
                if ($hint['unsatisfiable'] && $argument['value'] !== null) {
                    self::throwMissingClasses($context, $hint['missing']);
                }

                $value = $argument['value'];

                if ($context !== null) {
                    self::validateParameter($context, $value, $argument['fromPayload']);
                }

                $arguments = self::append($arguments, $value, $parameter, $gap);

                continue;
            }

            // The payload and the dependencies source hold no value for the
            // parameter: a dependency attribute provides it, exactly like a
            // definition
            if ($context !== null && self::parameterHasDependency($parameter)) {
                $constraints = Constraints::ofParameter($parameter, $context->callable->getName());
                [$value, $provided] = self::resolveDependencies($context, $constraints, null);

                if ($provided) {
                    if ($hint['unsatisfiable'] && $value !== null) {
                        self::throwMissingClasses($context, $hint['missing']);
                    }

                    ParameterTypeCheck::check(
                        $parameter,
                        $context->fieldName,
                        $context->sensitive,
                        $context->configs->strict,
                        $value,
                    );

                    self::runParameterConstraints($context, $value, $constraints);

                    $arguments = self::append($arguments, $value, $parameter, $gap);

                    continue;
                }
            }

            if ($parameter->isOptional()) {
                // A declared default fills the parameter, and the gap widens
                $gap = true;

                continue;
            }

            self::missingArgument($parameter, $context, $reflection);
        }

        if ($variadic !== null && ! $gap) {
            while (($positional = $sources->nextParams($variadic)) !== null) {
                $value = $positional['value'];

                if ($variadicContext !== null) {
                    self::validateParameter($variadicContext, $value, true);
                }

                $arguments[] = $value;
            }

            $variadicDepends = $variadic->getAttributes(Depends::class) !== [];

            while (($positional = $sources->nextDependency($variadic)) !== null) {
                $value = $variadicDepends
                    ? Dependencies::build(
                        $positional['value'],
                        $sources->dependencies,
                        'parameter',
                        $variadicContext?->fieldName,
                    )
                    : $positional['value'];

                if ($variadicContext !== null) {
                    self::validateParameter($variadicContext, $value, false);
                }

                $arguments[] = $value;
            }
        }

        return self::invoke($function, $reflection, $arguments);
    }

    /**
     * The context of one declared parameter: the name it reads its payload
     * from, whether it is sensitive, and the configs of its callable.
     *
     * @throws InvalidBaseModelException when the #[Alias] of the parameter is malformed
     */
    private static function context(
        ReflectionParameter $parameter,
        ReflectionFunctionAbstract $reflection,
        ResolvedCallConfigs $configs,
    ): ParameterContext {
        return new ParameterContext(
            $parameter,
            self::fieldName($parameter, $parameter->getName(), $reflection, $configs->aliasGenerator),
            $reflection,
            ParameterTypeCheck::isSensitive($parameter),
            $configs,
        );
    }

    /**
     * The empty hint of a parameter whose declaration is not inspected.
     *
     * @return array{models: list<string>, fromUnion: bool, missing: list<string>, unsatisfiable: bool, nullable: bool}
     */
    private static function emptyHint(): array
    {
        return [
            'models' => [],
            'fromUnion' => false,
            'missing' => [],
            'unsatisfiable' => false,
            'nullable' => false,
        ];
    }

    /**
     * The name a parameter reads its payload from, and the prefix of its error
     * paths: the #[Alias] name when the parameter carries one, the name the
     * aliasGenerator of the callable derives otherwise, and its own name when
     * it carries neither.
     *
     * @throws InvalidBaseModelException when the alias value is not a non-empty string
     */
    private static function fieldName(
        ReflectionParameter $parameter,
        string $name,
        ReflectionFunctionAbstract $reflection,
        ?string $generator,
    ): string {
        $attributes = $parameter->getAttributes(Alias::class);

        if ($attributes === []) {
            return self::generatedFieldName($name, $generator);
        }

        $arguments = $attributes[0]->getArguments();

        if ($arguments === []) {
            return self::generatedFieldName($name, $generator);
        }

        $alias = $arguments[0] ?? $arguments['name'] ?? null;

        if (! is_string($alias)) {
            throw new InvalidBaseModelException(sprintf(
                'The #[Alias] name of parameter $%s of %s() must be a string, %s given.',
                $name,
                $reflection->getName(),
                Value::typeName($alias),
            ));
        }

        if ($alias === '') {
            throw new InvalidBaseModelException(sprintf(
                'The #[Alias] name of parameter $%s of %s() must not be empty.',
                $name,
                $reflection->getName(),
            ));
        }

        return $alias;
    }

    /**
     * The field name the aliasGenerator of the callable derives from a
     * parameter name, or the name itself without a generator.
     */
    private static function generatedFieldName(string $name, ?string $generator): string
    {
        return match ($generator) {
            'pascal' => CaseConvert::pascal($name),
            'camel' => CaseConvert::camel($name),
            'snake' => CaseConvert::snake($name),
            'kebab' => CaseConvert::kebab($name),
            default => $name,
        };
    }

    /**
     * Resolves the class arms of a userland parameter type hint before any
     * value is looked up: the models to hydrate and the class names that do
     * not exist.
     *
     * A hint no non-null value can satisfy is reported instead of passing
     * the raw payload to the callable, which would only make the engine
     * raise a TypeError that points at library internals. A nullable hint
     * still accepts null, so its missing classes are reported only once a
     * non-null value is chosen.
     *
     * @return array{models: list<string>, fromUnion: bool, missing: list<string>, unsatisfiable: bool, nullable: bool}
     */
    private static function resolveHint(ReflectionParameter $parameter): array
    {
        $hint = self::emptyHint();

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
                    // The direct BaseModel arms of a union, in hydration
                    // order: an array payload hydrates the first arm that
                    // accepts it.
                    $models = [];

                    foreach ($arms as $arm) {
                        if ($arm instanceof ReflectionIntersectionType || $arm->isBuiltin()) {
                            continue;
                        }

                        $class = self::resolveHintClass($parameter, $arm->getName());

                        if ($class !== null && is_subclass_of($class, BaseModel::class)) {
                            $models[] = $class;
                        }
                    }

                    if ($models !== []) {
                        $hint['models'] = $models;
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
                $hint['models'] = [$class];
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
     * library internals. A #[Sensitive] or #[\SensitiveParameter] parameter
     * is reported positionally, since a named message would disclose it.
     *
     * @param  list<string>  $classes
     *
     * @throws ValidationException
     */
    private static function throwMissingClasses(ParameterContext $context, array $classes): never
    {
        $parameter = $context->parameter;
        $named = ! $context->sensitive;
        $messages = [];

        foreach ($classes as $class) {
            $messages[] = $named
                ? sprintf(
                    'The type hint class %s of parameter $%s of %s() does not exist.',
                    $class,
                    $parameter->getName(),
                    $context->callable->getName(),
                )
                : sprintf(
                    'The type hint class %s of parameter %d of %s() does not exist.',
                    $class,
                    $parameter->getPosition() + 1,
                    $context->callable->getName(),
                );
        }

        throw new ValidationException([$context->fieldName => $messages]);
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
     * its field, each used as the raw data. A source that is neither an array
     * nor an instance of the model class reports a type error on the
     * parameter; a null source satisfies a nullable hint and is passed
     * through as it is. Hydration errors carry the field name as their path
     * prefix.
     *
     * $models holds the BaseModel arms of the hint in hydration order. An
     * array payload hydrates each arm in turn until one accepts it: the
     * native declaration order applies by default, the arm order of a
     * #[Union] attribute of the parameter takes precedence, the first
     * successful arm wins, and when no arm accepts the payload the last
     * arm's ValidationException is thrown. A model that is one arm of a
     * union hint leaves a non-array payload to the generic parameter path,
     * since another arm of the hint may accept it. A missing payload is left
     * to the generic parameter path either way when the parameter declares
     * a default, so the default fills it.
     *
     * @param  list<string>  $models
     * @return array{value: mixed}|null the argument when the model took it, null when the parameter leaves it to the generic path
     */
    private static function modelArgument(
        array $models,
        bool $fromUnion,
        ParameterContext $context,
        CallSources $sources,
    ): ?array {
        $raw = self::named($sources->params, $context->fieldName);

        if ($raw === null) {
            $raw = $sources->nextParams($context->parameter);
        }

        $fromPayload = $raw !== null;

        if ($raw === null) {
            $raw = self::resolveDependency($sources, $context->parameter, $context->fieldName);
        }

        // The payload always wins: a dependency attribute provides the value
        // only when the payload omits the key, exactly like a definition
        if (! $fromPayload && self::parameterHasDependency($context->parameter)) {
            $constraints = Constraints::ofParameter($context->parameter, $context->callable->getName());
            [$value, $provided] = self::resolveDependencies($context, $constraints, null);

            if ($provided) {
                ParameterTypeCheck::check(
                    $context->parameter,
                    $context->fieldName,
                    $context->sensitive,
                    $context->configs->strict,
                    $value,
                );

                self::runParameterConstraints($context, $value, $constraints);

                return ['value' => $value];
            }
        }

        if ($raw === null) {
            if ($fromUnion || $context->parameter->isOptional()) {
                // A declared default fills the parameter, and a union arm
                // leaves the missing payload to the generic parameter path
                return null;
            }

            throw new ValidationException([
                $context->fieldName => ['Must be '.$models[0]],
            ]);
        }

        $rawData = $raw['value'];

        if ($rawData instanceof $models[0]) {
            // An already built model is passed through as it is
            self::validateParameter($context, $rawData, $fromPayload);

            return ['value' => $rawData];
        }

        $nullable = $context->parameter->getType()?->allowsNull() ?? false;

        if (! is_array($rawData) && ($fromUnion || ($nullable && $rawData === null))) {
            // Another arm of the hint may accept the payload: an arm of the
            // union, or the null arm of a nullable hint
            self::validateParameter($context, $rawData, $fromPayload);

            return ['value' => $rawData];
        }

        if (! is_array($rawData)) {
            // A required model parameter with no usable payload reports its
            // own type error
            throw new ValidationException([
                $context->fieldName => ['Must be '.$models[0]],
            ]);
        }

        $tryEachModel = $fromUnion && count($models) > 1;

        if ($tryEachModel) {
            $models = self::orderUnionModelArms($context->parameter, $models);
        }

        $validationError = null;

        foreach ($models as $modelClass) {
            $model = (new ReflectionClass($modelClass))->newInstanceWithoutConstructor();

            try {
                $hydrated = Hydrator::hydrate($rawData, $model, $context->fieldName);

                self::validateParameter($context, $hydrated, $fromPayload);
            } catch (ValidationException $e) {
                if (! $tryEachModel) {
                    throw $e;
                }

                // The arm rejected the payload: the next arm of the union
                // gets its own try from the original payload, and the last
                // rejection is the error call() reports when no arm accepts
                $validationError = $e;

                continue;
            }

            return ['value' => $hydrated];
        }

        throw $validationError;
    }

    /**
     * The hydration order of the model arms of a union hint: the native
     * declaration order unless the parameter declares a #[Union] attribute,
     * whose arm order takes precedence. Each class name the attribute lists
     * moves its arm to the front, in the order the attribute declares them;
     * the arms it does not name keep their relative order behind. Arguments
     * that name no model arm of the hint are ignored.
     *
     * @param  list<string>  $models
     * @return list<string>
     */
    private static function orderUnionModelArms(ReflectionParameter $parameter, array $models): array
    {
        $attributes = $parameter->getAttributes(Union::class);

        if ($attributes === []) {
            return $models;
        }

        $ordered = 0;
        $count = count($models);

        foreach ($attributes[0]->getArguments() as $value) {
            if (! is_string($value)) {
                continue;
            }

            $class = self::resolveHintClass($parameter, $value);

            if ($class === null) {
                continue;
            }

            for ($j = $ordered; $j < $count; $j++) {
                if ($models[$j] !== $class) {
                    continue;
                }

                [$models[$ordered], $models[$j]] = [$models[$j], $models[$ordered]];
                $ordered++;

                break;
            }
        }

        return $models;
    }

    /**
     * The value for a parameter that is not a model: the params entry named
     * after its field, the next positional params entry, a dependency named
     * after its field, then the next positional dependency. fromPayload
     * tells the payload entries from the ones the dependencies source
     * provided: a dependency attribute resolves only for the latter.
     *
     * @return array{value: mixed, fromPayload: bool}|null
     */
    private static function parameterArgument(
        ?ParameterContext $context,
        CallSources $sources,
        ReflectionParameter $parameter,
    ): ?array {
        if ($context !== null) {
            $named = self::named($sources->params, $context->fieldName);

            if ($named !== null) {
                return ['value' => $named['value'], 'fromPayload' => true];
            }
        }

        $positional = $sources->nextParams($parameter);

        if ($positional !== null) {
            return ['value' => $positional['value'], 'fromPayload' => true];
        }

        $dependency = self::resolveDependency($sources, $parameter, $context?->fieldName);

        if ($dependency === null) {
            return null;
        }

        return ['value' => $dependency['value'], 'fromPayload' => false];
    }

    /**
     * The value a parameter takes from the dependencies source: the entry
     * named after its field, then the next positional entry. A parameter
     * marked #[Depends] has its definition built by a callable factory, and a
     * marker carrying useCache: true answers from the value an earlier point of
     * the field filed; an unmarked parameter takes the definition as it is.
     * Returns null when the source holds no definition for the parameter; a
     * factory that failed leaves an exception pending.
     *
     * @return array{value: mixed}|null
     */
    private static function resolveDependency(
        CallSources $sources,
        ReflectionParameter $parameter,
        ?string $fieldName,
    ): ?array {
        $depends = $parameter->getAttributes(Depends::class) !== [];
        $caches = $depends && $fieldName !== null && Dependencies::parameterCaches($parameter);

        if ($caches) {
            $cached = Dependencies::cachedValue($fieldName);

            if ($cached['found']) {
                return ['value' => $cached['value']];
            }
        }

        $fetched = null;

        if ($fieldName !== null) {
            $fetched = Dependencies::fetch($sources->dependencies, $fieldName, $parameter);
        }

        if (
            (
                $fetched === null
                || ! $fetched['found']
            )
            && ($positional = $sources->nextDependency($parameter)) !== null
        ) {
            $fetched = ['found' => true, 'value' => $positional['value']];
        }

        if ($fetched === null || ! $fetched['found']) {
            return null;
        }

        if (! $depends) {
            return ['value' => $fetched['value']];
        }

        $value = Dependencies::build($fetched['value'], $sources->dependencies, 'parameter', $fieldName);

        if ($fieldName !== null) {
            Dependencies::storeValue($fieldName, $value);
        }

        return ['value' => $value];
    }

    /**
     * The params entry stored under $name.
     *
     * @param  array<string|int, mixed>  $params
     * @return array{value: mixed}|null
     */
    private static function named(array $params, string $name): ?array
    {
        if (! array_key_exists($name, $params)) {
            return null;
        }

        return ['value' => $params[$name]];
    }

    /**
     * Reports a declared parameter that was given no value: a field error
     * under the parameter's field name, like every other failure of that
     * parameter. A #[Sensitive] or #[\SensitiveParameter] parameter has no
     * field name that does not disclose it, so it keeps the positionally
     * worded CallException.
     *
     * @throws CallException when the parameter is sensitive
     * @throws ValidationException otherwise
     */
    private static function missingArgument(
        ReflectionParameter $parameter,
        ?ParameterContext $context,
        ReflectionFunctionAbstract $reflection,
    ): never {
        $sensitive = $context === null ? ParameterTypeCheck::isSensitive($parameter) : $context->sensitive;

        if ($sensitive) {
            throw new CallException(sprintf(
                'No value provided for parameter %d of %s().',
                $parameter->getPosition() + 1,
                $reflection->getName(),
            ));
        }

        $errors = [];
        ErrorMessages::addRequiredError($context->fieldName ?? $parameter->getName(), $errors);

        throw new ValidationException($errors);
    }

    /**
     * Applies the string normalizations, the type hint and the constraint
     * attributes of a parameter to the value it takes, reporting a failure
     * under the parameter's field name like validate() reports a property one.
     * A dependency attribute of the parameter resolves the value when it
     * comes from the dependencies source ($fromPayload false), replacing the
     * definition in place of the payload; the payload always wins.
     *
     * @throws ValidationException
     */
    private static function validateParameter(ParameterContext $context, mixed &$value, bool $fromPayload = true): void
    {
        $provided = false;
        $constraints = null;

        if (self::parameterHasDependency($context->parameter)) {
            // The attributes compile before the value is checked: a
            // dependency attribute replaces the value the parameter takes
            $constraints = Constraints::ofParameter($context->parameter, $context->callable->getName());

            if (! $fromPayload) {
                [$value, $provided] = self::resolveDependencies($context, $constraints, $value);
            }
        }

        $type = $context->parameter->getType();
        $mask = ParameterTypeCheck::mask($type);

        // A value a dependency attribute resolved is already the value it
        // means to hand over, so the string normalizations leave it untouched
        if (
            ! $provided
            && is_string($value)
            && (
                $context->configs->stripWhitespace
                || $context->configs->strToLower
                || $context->configs->strToUpper
            )
            && (
                $type === null
                || ($mask & Masks::STRING) !== 0
            )
        ) {
            $value = Normalize::string(
                $value,
                $context->configs->stripWhitespace,
                $context->configs->strToLower,
                $context->configs->strToUpper,
            );
        }

        ParameterTypeCheck::check(
            $context->parameter,
            $context->fieldName,
            $context->sensitive,
            $context->configs->strict,
            $value,
        );

        $constraints ??= Constraints::ofParameter($context->parameter, $context->callable->getName());

        self::runParameterConstraints($context, $value, $constraints);
    }

    /**
     * Whether the parameter carries an attribute implementing
     * Fields\Dependency.
     */
    private static function parameterHasDependency(ReflectionParameter $parameter): bool
    {
        foreach ($parameter->getAttributes() as $attribute) {
            $name = $attribute->getName();

            if (class_exists($name) && is_subclass_of($name, Dependency::class)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Resolves the value each Dependency attribute of the compiled
     * constraints provides, in declaration order: setFieldName() receives
     * the field name first, then resolve() is called like a callable
     * factory. The last one wins. Returns the resolved value and whether
     * any attribute provided one. A provider that finds no value leaves
     * the value and the flag untouched, so the declared default or the
     * required-value rule applies.
     *
     * @param  list<object>  $constraints
     * @return array{mixed, bool}
     */
    private static function resolveDependencies(ParameterContext $context, array $constraints, mixed $value): array
    {
        $provided = false;

        foreach ($constraints as $constraint) {
            if (! $constraint instanceof Dependency) {
                continue;
            }

            $resolved = Dependencies::resolveProvider(
                $constraint,
                $context->fieldName,
                $context->configs->toCallConfigs(),
            );

            if ($resolved['found']) {
                $value = $resolved['value'];
                $provided = true;
            }
        }

        return [$value, $provided];
    }

    /**
     * Runs the constraint attributes of a parameter against the value it
     * takes, each one reporting under the parameter's field name.
     *
     * @param  list<object>  $constraints
     *
     * @throws ValidationException
     */
    private static function runParameterConstraints(ParameterContext $context, mixed &$value, array $constraints): void
    {
        if ($constraints === []) {
            return;
        }

        $type = $context->parameter->getType();
        $errors = [];
        $valid = true;

        foreach ($constraints as $constraint) {
            if ($constraint instanceof Union && $context->plan === null) {
                $context->plan = TypeHintValidator::planForType(
                    $type,
                    $context->parameter->getDeclaringClass()?->getName(),
                );
            }

            if (! Constraints::runParameter($constraint, $value, $context, $errors)) {
                $valid = false;
            }
        }

        if (! $valid) {
            throw new ValidationException($errors);
        }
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
