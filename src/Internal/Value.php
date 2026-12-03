<?php

declare(strict_types=1);

namespace Attributes\Strictify\Internal;

use Stringable;

/**
 * Value inspection helpers shared by the field attributes and the validators.
 *
 * @internal
 */
final class Value
{
    /**
     * The name the engine reports for a value in its own "must be of type X,
     * Y given" messages: booleans print as the value itself (true/false),
     * every other type prints as a type name.
     */
    public static function typeName(mixed $value): string
    {
        if ($value === null) {
            return 'null';
        }

        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        if (is_int($value)) {
            return 'int';
        }

        if (is_float($value)) {
            return 'float';
        }

        if (is_string($value)) {
            return 'string';
        }

        if (is_array($value)) {
            return 'array';
        }

        if (is_object($value)) {
            return $value::class;
        }

        return 'mixed';
    }

    /**
     * Renders a list of values as "a, b, c" for the constraint messages that
     * enumerate allowed or searched values (In, Contains, StartsWith,
     * EndsWith). Each value goes through toString().
     *
     * @param  list<mixed>  $values
     */
    public static function listString(array $values): string
    {
        $parts = [];

        foreach ($values as $value) {
            $parts[] = self::toString($value);
        }

        return implode(', ', $parts);
    }

    /**
     * Whether a string names a loadable class, interface or enum.
     */
    public static function isResolvableClassName(string $name): bool
    {
        return class_exists($name) || interface_exists($name) || enum_exists($name);
    }

    /**
     * Renders a value for inclusion in an error message template (the
     * {value} placeholder): strings are quoted, arrays flatten to "array",
     * objects use __toString() when available, else the class name.
     */
    public static function toString(mixed $value): string
    {
        if ($value === null) {
            return 'null';
        }

        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        if (is_int($value)) {
            return (string) $value;
        }

        if (is_float($value)) {
            // Shortest round-trip rendering (serialize_precision = -1
            // semantics): 0.1 renders "0.1", 0.30000000000000004 keeps its
            // full precision, and integral floats drop the fraction
            if (is_nan($value)) {
                return 'NAN';
            }

            if (is_infinite($value)) {
                return $value > 0 ? 'INF' : '-INF';
            }

            // Shortest representation that round-trips
            for ($precision = 1; $precision <= 17; $precision++) {
                $rendered = sprintf('%.' . $precision . 'G', $value);

                if ((float) $rendered === $value) {
                    return $rendered;
                }
            }

            return (string) $value;
        }

        if (is_string($value)) {
            return "'" . $value . "'";
        }

        if (is_array($value)) {
            return 'array';
        }

        if (is_object($value)) {
            if ($value instanceof Stringable) {
                return "'" . $value->__toString() . "'";
            }

            return $value::class;
        }

        return 'unknown';
    }
}
