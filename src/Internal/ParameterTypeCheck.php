<?php

declare(strict_types=1);

namespace Attributes\Strictify\Internal;

use Attributes\Strictify\Exceptions\ValidationException;
use Attributes\Strictify\Fields\Sensitive;
use ReflectionIntersectionType;
use ReflectionParameter;
use ReflectionType;
use ReflectionUnionType;

/**
 * The type check of one scalar parameter value, shared by the parameters of
 * a call() target and by the arguments a #[Depends] factory resolves: strict
 * requires the declared type, loose coerces a scalar. Only scalars are
 * checked, so an array, an object or a resource is left to the engine and to
 * the model hydration that owns the class arms. A mismatch throws a
 * ValidationException under $fieldName.
 *
 * @internal
 */
final class ParameterTypeCheck
{
    /**
     * Checks a scalar payload against the parameter type hint, coercing it in
     * place when $strict is false, and reporting a failure under $fieldName
     * like validate() reports a property one.
     *
     * @throws ValidationException
     */
    public static function check(
        ReflectionParameter $parameter,
        string $fieldName,
        bool $sensitive,
        bool $strict,
        mixed &$value,
    ): void {
        $type = $parameter->getType();
        $mask = self::mask($type);

        $scalars = $mask & (Masks::INT | Masks::FLOAT | Masks::STRING | Masks::BOOL | Masks::NULL);

        if ($scalars === 0) {
            return;
        }

        if ($value !== null && ! is_scalar($value)) {
            // An array, an object or a resource is left to the engine and to
            // the model hydration that owns the class arms
            return;
        }

        if ((Masks::of($value) & $scalars) !== 0) {
            return;
        }

        if ($value !== null && self::coerce($value, $scalars & ~Masks::NULL, $strict)) {
            return;
        }

        if ($value !== null) {
            // The scalar arms rejected the value: a class arm of the hint
            // may still accept it. An enum arm coerces a scalar in both
            // strict and loose mode, the same way validate() coerces a
            // model property — backed enums take their backing value, pure
            // enums take the case name.
            $plan = TypeHintValidator::planForType($type, $parameter->getDeclaringClass()?->getName());

            foreach ($plan->classes as $arm) {
                if (! enum_exists($arm['class'])) {
                    continue;
                }

                $case = TypeHintValidator::coerceEnum($value, $arm['class']);

                if ($case !== null) {
                    $value = $case;

                    return;
                }
            }
        }

        $errors = [];

        ErrorMessages::addFieldError(
            ErrorMessages::TYPE,
            null,
            $fieldName,
            null,
            $value,
            $errors,
            $type === null ? null : ErrorMessages::expectedForHint($type),
            $sensitive,
        );

        throw new ValidationException($errors);
    }

    /**
     * Whether the scalar arms accept the value, coercing it in place when
     * $strict is false. A string-only arm takes a boolean as the word, where
     * the engine would write "1"/""; the other scalars coerce in the loose
     * int, float, string order, and the boolean bit is kept out of that mask
     * so its truthiness never stands in for the spellings coerceBool() takes.
     */
    private static function coerce(mixed &$value, int $mask, bool $strict): bool
    {
        if (
            ! $strict
            && ($mask & Masks::STRING) !== 0
            && ($mask & (Masks::INT | Masks::FLOAT | Masks::BOOL)) === 0
        ) {
            $rewritten = Coercion::stringArmRewrite($value);

            if ($rewritten !== null) {
                $value = $rewritten;

                return true;
            }
        }

        $scalarMask = $mask & ~Masks::BOOL;

        if ($scalarMask !== 0) {
            $coerced = Coercion::verifyScalar($value, $scalarMask, $strict);

            if ($coerced !== null) {
                $value = $coerced;

                return true;
            }
        }

        if (! $strict && ($mask & Masks::BOOL) !== 0) {
            $bool = Coercion::coerceBool($value);

            if ($bool !== null) {
                $value = $bool;

                return true;
            }
        }

        return false;
    }

    /**
     * The builtin arms of a parameter type hint: 'mixed' accepts every type,
     * and an intersection carries no builtin arm of its own.
     */
    public static function mask(?ReflectionType $type): int
    {
        if ($type === null) {
            return 0;
        }

        $arms = $type instanceof ReflectionUnionType ? $type->getTypes() : [$type];
        $mask = $type->allowsNull() ? Masks::NULL : 0;

        foreach ($arms as $arm) {
            if ($arm instanceof ReflectionIntersectionType || ! $arm->isBuiltin()) {
                continue;
            }

            if ($arm->getName() === 'mixed') {
                return Masks::ALL_BITS;
            }

            if ($arm->getName() === 'iterable') {
                $mask |= Masks::ARRAY | Masks::OBJECT;

                continue;
            }

            $mask |= Masks::forName($arm->getName());
        }

        return $mask;
    }

    /**
     * Whether the parameter carries #[\SensitiveParameter] or the library's
     * own #[Sensitive], either of which keeps its value out of every message
     * a failure renders. Only the engine attribute reaches the stack trace,
     * since the engine alone substitutes a SensitiveParameterValue.
     */
    public static function isSensitive(ReflectionParameter $parameter): bool
    {
        return (
            $parameter->getAttributes(Sensitive::class) !== []
            || $parameter->getAttributes(\SensitiveParameter::class) !== []
        );
    }
}
