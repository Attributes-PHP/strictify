<?php

declare(strict_types=1);

namespace Attributes\Strictify\Internal;

use Attributes\Strictify\BaseModel;
use Attributes\Strictify\Fields\Dict;
use Attributes\Strictify\Fields\Sequence;
use ReflectionClass;
use ReflectionIntersectionType;
use ReflectionProperty;
use ReflectionType;
use ReflectionUnionType;

/**
 * Validates a raw value against a property's type hint, with the same arm
 * ordering semantics as the engine: exact matches win over coercions, and
 * the builtin arms of a union collapse into one basic mask whose loose
 * verification prefers integer, float, string, then boolean.
 *
 * Type hints are compiled into TypePlan instances once per property, so the
 * arm walk and the class resolution do not repeat per validated value.
 *
 * @internal
 */
final class TypeHintValidator
{
    /**
     * @var array<string, TypePlan>
     */
    private static array $planCache = [];

    /**
     * The compiled class flags: DateTime-like and BaseModel subclass.
     *
     * @var array<string, array{dateTime: bool, baseModel: bool}>
     */
    private static array $classFlags = [];

    /**
     * Validates a value against the property type hint, coercing it when
     * needed. Returns ['ok' => bool, 'value' => mixed].
     */
    public static function validate(
        mixed $value,
        ReflectionProperty $property,
        ResolvedConfigs $configs,
        array &$errors,
        ?string $parentPath,
        string $fieldName,
        ?TypePlan $plan = null,
    ): array {
        $plan ??= self::plan($property);

        if ($plan->untyped) {
            // No native hint to check, but the array type-hint attributes
            // still apply when the value is an array
            if (is_array($value)) {
                $ok = ArraySpecValidator::validateArray($value, $property, $configs, $errors, $parentPath, $fieldName);

                return ['ok' => $ok, 'value' => $value];
            }

            if (self::hasArrayAttribute($property)) {
                // Sequence/Dict on an untyped property: a non-array value
                // cannot satisfy them
                ErrorMessages::addFieldError(
                    ErrorMessages::TYPE,
                    $parentPath,
                    $fieldName,
                    $property,
                    $value,
                    $errors,
                    'array',
                );

                return ['ok' => false, 'value' => $value];
            }

            return ['ok' => true, 'value' => $value];
        }

        $typeMask = Masks::of($value);
        $exact =
            $plan->mixed
            || ($typeMask & $plan->basicMask) !== 0
            || $plan->iterable && (is_array($value) || $value instanceof \Traversable)
            || $plan->classes !== [] && is_object($value) && self::instanceofAny($value, $plan->classes);

        if ($exact) {
            if (is_array($value)) {
                $ok = ArraySpecValidator::validateArray($value, $property, $configs, $errors, $parentPath, $fieldName);

                return ['ok' => $ok, 'value' => $value];
            }

            if ($plan->mixed && self::hasArrayAttribute($property)) {
                // mixed with #[Sequence(...)] and a non-array value: the
                // hint accepts anything, so the attribute would silently
                // never apply — report it instead
                ErrorMessages::addFieldError(
                    ErrorMessages::TYPE,
                    $parentPath,
                    $fieldName,
                    $property,
                    $value,
                    $errors,
                    'array',
                );

                return ['ok' => false, 'value' => $value];
            }

            return ['ok' => true, 'value' => $value];
        }

        if ($plan->basicMask !== 0) {
            // A string-only arm takes the word for a boolean and the empty
            // string for null, where the engine would write "1"/"" or
            // reject the null
            if (
                ! $configs->strict
                && ($plan->basicMask & Masks::STRING) !== 0
                && ($plan->basicMask & (Masks::INT | Masks::FLOAT | Masks::BOOL)) === 0
            ) {
                $rewritten = Coercion::stringArmRewrite($value);

                if ($rewritten !== null) {
                    return ['ok' => true, 'value' => $rewritten];
                }
            }

            // Scalars coerce in the loose-mode int, float, string order; the
            // boolean bit is kept out of the mask so its truthiness never
            // stands in for coerceBool()'s spellings
            $coerced = Coercion::verifyScalar($value, $plan->basicMask & ~Masks::BOOL, $configs->strict);

            if ($coerced !== null) {
                return ['ok' => true, 'value' => $coerced];
            }

            if (! $configs->strict && ($plan->basicMask & Masks::BOOL) !== 0) {
                $bool = Coercion::coerceBool($value);

                if ($bool !== null) {
                    return ['ok' => true, 'value' => $bool];
                }
            }
        }

        if (is_object($value)) {
            foreach ($plan->intersections as $members) {
                $matches = true;

                foreach ($members as $member) {
                    if ($value instanceof $member) {
                        continue;
                    }

                    $matches = false;

                    break;
                }

                if ($matches) {
                    return ['ok' => true, 'value' => $value];
                }
            }
        }

        foreach ($plan->classes as $arm) {
            $handled = self::handleClass($value, $arm, $configs, $errors, $parentPath, $fieldName, $property);

            if ($handled !== null) {
                return ['ok' => true, 'value' => $handled];
            }
        }

        if (! $plan->singleBaseModel) {
            ErrorMessages::addFieldError(ErrorMessages::TYPE, $parentPath, $fieldName, $property, $value, $errors);
        }

        return ['ok' => false, 'value' => $value];
    }

    /**
     * Whether the property declares a Sequence or Dict attribute (the
     * attributes that force array values even on untyped/mixed hints).
     */
    public static function hasArrayAttribute(ReflectionProperty $property): bool
    {
        return $property->getAttributes(Sequence::class) !== [] || $property->getAttributes(Dict::class) !== [];
    }

    /**
     * Handles a class type arm: accepts existing instances, coerces strings
     * for DateTime-like classes and hydrates raw arrays into nested
     * BaseModel instances.
     *
     * Returns the accepted value, or null when the arm rejects the value.
     *
     * @param  array{class: string, dateTime: bool, baseModel: bool}  $arm
     */
    public static function handleClass(
        mixed $value,
        array|string $arm,
        ResolvedConfigs $configs,
        array &$errors,
        ?string $parentPath,
        string $fieldName,
        ?ReflectionProperty $property = null,
    ): mixed {
        $arm = is_string($arm) ? self::classFlags($arm) : $arm;

        if ($arm['dateTime'] && is_string($value)) {
            // A #[DateTime(format: ..., timezone: ...)] constraint on the
            // property overrides the default parse format and timezone
            $format = 'X-m-d\\TH:i:sP';
            $timezone = null;

            if ($property !== null) {
                $dateTime = Constraints::dateTimeOf($property);

                if ($dateTime !== null) {
                    $format = $dateTime->format;
                    $timezone = $dateTime->getTimezoneObj();
                }
            }

            $datetime = $timezone === null
                ? date_create_from_format($format, $value)
                : date_create_from_format($format, $value, $timezone);

            if ($datetime !== false) {
                return $datetime;
            }
        }

        $class = $arm['class'];

        if (is_object($value) && $value instanceof $class) {
            return $value;
        }

        if (enum_exists($class)) {
            // Coerce scalars to enum cases in both strict and loose mode,
            // like the string-to-DateTime coercion: backed enums resolve by
            // backing value, pure enums by case name
            return self::coerceEnum($value, $class);
        }

        if ($arm['baseModel'] && is_array($value)) {
            $model = (new ReflectionClass($class))->newInstanceWithoutConstructor();
            $nestedPath = $parentPath === null || $parentPath === '' ? $fieldName : $parentPath.'.'.$fieldName;

            if (Hydrator::validateModel($value, $model, ResolvedConfigs::resolve($class), $errors, $nestedPath)) {
                return $model;
            }
        }

        return null;
    }

    /**
     * Resolves a scalar to an enum case: the backing value for backed enums
     * (string or int) and the case name for pure enums. Returns null when
     * the value matches no case or has the wrong scalar type. Shared with
     * the parameter type check of call(), which coerces a scalar to an
     * enum arm of a union hint the same way.
     */
    public static function coerceEnum(mixed $value, string $class): ?\UnitEnum
    {
        if (is_subclass_of($class, \BackedEnum::class)) {
            $backingType = (string) (new \ReflectionEnum($class))->getBackingType();

            if ($backingType === 'string' && ! is_string($value) || $backingType === 'int' && ! is_int($value)) {
                return null;
            }

            return $class::tryFrom($value);
        }

        if (is_string($value)) {
            foreach ((new \ReflectionEnum($class))->getCases() as $case) {
                if ($case->name === $value) {
                    return $case->getValue();
                }
            }
        }

        return null;
    }

    /**
     * Compiles the type hint of a property into a plan, cached per
     * property.
     */
    public static function plan(ReflectionProperty $property): TypePlan
    {
        $cacheKey = $property->getDeclaringClass()->getName().'::$'.$property->getName();

        if (isset(self::$planCache[$cacheKey])) {
            return self::$planCache[$cacheKey];
        }

        return self::$planCache[$cacheKey] = self::compile(
            $property->getType(),
            $property->getDeclaringClass()->getName(),
        );
    }

    /**
     * Compiles a type hint that belongs to no property, like the type hint of
     * a call() parameter. Nothing owns the plan, so it is not cached.
     */
    public static function planForType(?ReflectionType $type, ?string $scopeClass): TypePlan
    {
        return self::compile($type, $scopeClass);
    }

    /**
     * Compiles a type hint into a plan. $scopeClass resolves the `self` and
     * `parent` arms.
     */
    private static function compile(?ReflectionType $type, ?string $scopeClass): TypePlan
    {
        $plan = new TypePlan;

        if ($type === null) {
            $plan->untyped = true;

            return $plan;
        }

        $plan->nullable = $type->allowsNull();
        $plan->isUnion = $type instanceof ReflectionUnionType;

        $singleNamed = null;
        $arms = $type instanceof ReflectionUnionType ? $type->getTypes() : [$type];

        foreach ($arms as $arm) {
            if ($arm instanceof ReflectionIntersectionType) {
                $plan->hasDnfArm = $plan->isUnion;

                $members = [];

                foreach ($arm->getTypes() as $member) {
                    $members[] = self::resolveClassName($member->getName(), $scopeClass);
                }

                // An unresolvable member can never match, so the whole
                // intersection arm contributes no match
                if (! in_array(null, $members, true)) {
                    $plan->intersections[] = $members;
                }

                continue;
            }

            if ($arm->allowsNull()) {
                $plan->basicMask |= Masks::NULL;
            }

            $name = $arm->getName();

            if ($arm->isBuiltin()) {
                if ($name === 'mixed') {
                    $plan->mixed = true;
                } elseif ($name === 'iterable') {
                    $plan->iterable = true;
                    $plan->basicMask |= Masks::ARRAY;
                } else {
                    $plan->basicMask |= Masks::forName($name);
                }

                continue;
            }

            $singleNamed = $singleNamed === null ? $name : $singleNamed;
            $class = self::resolveClassName($name, $scopeClass);

            if ($class !== null) {
                $flags = self::classFlags($class);
                $plan->classes[] = [
                    'class' => $class,
                    'dateTime' => $flags['dateTime'],
                    'baseModel' => $flags['baseModel'],
                ];
            }
        }

        if (count($arms) === 1 && $singleNamed !== null) {
            $plan->singleBaseModel = $plan->classes !== [] && $plan->classes[0]['baseModel'];
        }

        return $plan;
    }

    /**
     * Whether an object matches one of the class arms.
     *
     * @param  list<array{class: string, dateTime: bool, baseModel: bool}>  $classes
     */
    private static function instanceofAny(object $value, array $classes): bool
    {
        foreach ($classes as $arm) {
            if ($value instanceof $arm['class']) {
                return true;
            }
        }

        return false;
    }

    /**
     * The compiled flags of a class: DateTime-like and BaseModel subclass.
     *
     * @return array{class: string, dateTime: bool, baseModel: bool}
     */
    private static function classFlags(string $class): array
    {
        if (isset(self::$classFlags[$class])) {
            return self::$classFlags[$class];
        }

        return self::$classFlags[$class] = [
            'class' => $class,
            'dateTime' =>
                $class === \DateTime::class
                    || $class === \DateTimeInterface::class
                    || is_subclass_of($class, \DateTimeInterface::class),
            'baseModel' => $class !== BaseModel::class && is_subclass_of($class, BaseModel::class),
        ];
    }

    /**
     * Resolves a type-hint class name against the declaring scope.
     */
    private static function resolveClassName(string $name, ?string $scopeClass): ?string
    {
        if (strcasecmp($name, 'self') === 0) {
            return $scopeClass;
        }

        if (strcasecmp($name, 'parent') === 0) {
            if ($scopeClass === null) {
                return null;
            }

            $parent = get_parent_class($scopeClass);

            return $parent === false ? null : $parent;
        }

        $name = ltrim($name, '\\');

        return Value::isResolvableClassName($name) ? $name : null;
    }
}
