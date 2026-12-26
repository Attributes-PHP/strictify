<?php

declare(strict_types=1);

namespace Attributes\Strictify\Internal;

use Attributes\Strictify\BaseModel;
use ReflectionProperty;

/**
 * Serializes a BaseModel into an array: public properties only,
 * uninitialized properties skipped, #[Sensitive] properties omitted unless
 * requested, #[NoSerialize] properties omitted unless requested, properties
 * that validate() did not write (still holding their class default) dropped
 * when includeUnset is false, DateTimeInterface values formatted as strings
 * (using the property's #[DateTime] constraint format and timezone when
 * declared), nested models recursed with their own alias generator. Dynamic
 * properties (ModelConfigs extra: 'allow') follow the declared ones under
 * their own name, since they carry no Alias and can never be #[Sensitive].
 *
 * The two modes differ on the values that carry a type: in 'json' mode a
 * DateTimeInterface becomes its formatted string and an enum its backing
 * value, or its case name for a non-backed enum (PHP has no default JSON
 * form for those: json_encode() returns false); in 'php' mode both are kept
 * as the objects they are.
 *
 * 'json' mode emits a json-ready structure: JsonSerializable values are
 * asked for their own form and recursed, Stringable values become their
 * string, and any other object is recursed through its public properties.
 * Values json_encode() cannot represent (NAN, INF, resources, closures) are
 * rejected instead of producing a dict that fails to encode. 'php' mode
 * copies them untouched.
 *
 * @internal
 */
final class ToDict
{
    private const DEFAULT_PARSE_FORMAT = 'X-m-d\TH:i:sP';

    private const DEFAULT_OUTPUT_FORMAT = 'Y-m-d\TH:i:sP';

    /**
     * @var array<string, list<array{property: ReflectionProperty, name: string, fieldName: string, hasDefault: bool, sensitive: bool, noSerialize: bool}>>
     */
    private static array $entryCache = [];

    public static function serialize(
        BaseModel $model,
        bool $includeSensitive,
        bool $useAlias,
        string $mode = 'json',
        bool $includeNulls = true,
        bool $includeNoSerialize = false,
        bool $includeUnset = true,
    ): array {
        return self::serializeWith($model, new ToDictOptions(
            includeSensitive: $includeSensitive,
            includeNulls: $includeNulls,
            useAlias: $useAlias,
            mode: $mode,
            includeNoSerialize: $includeNoSerialize,
            includeUnset: $includeUnset,
        ));
    }

    private static function serializeWith(BaseModel $model, ToDictOptions $options): array
    {
        DepthGuard::enter(context: 'serialization');

        try {
            $class = $model::class;
            $configs = ResolvedConfigs::resolve($class);
            $generator = $options->useAlias ? $configs->aliasGenerator : null;

            $result = [];
            $declared = [];

            foreach (self::entries($class, $generator) as $entry) {
                $declared[$entry['name']] = true;

                if ($entry['sensitive'] && ! $options->includeSensitive) {
                    continue;
                }

                // #[NoSerialize] fields are omitted unless explicitly requested
                if ($entry['noSerialize'] && ! $options->includeNoSerialize) {
                    continue;
                }

                // Properties with a class default that validate() did not
                // write (the payload omitted them, so they still hold the
                // default) are dropped unless includeUnset is set
                if (
                    ! $options->includeUnset
                    && $entry['hasDefault']
                    && ! SetProperties::isSet($model, $entry['name'])
                ) {
                    continue;
                }

                $property = $entry['property'];
                $name = $entry['name'];

                if (self::hasHooks($property)) {
                    // Hooked (incl. virtual) properties are read through the
                    // engine so the get hook runs
                    if (! $property->isVirtual() && ! $property->isInitialized($model)) {
                        continue;
                    }

                    $value = $model->{$name};
                } else {
                    if (! $property->isInitialized($model)) {
                        continue;
                    }

                    $value = $property->getValue($model);
                }

                // Null values are dropped unless requested, like a
                // #[Sensitive] field
                if (! $options->keepsNulls() && $value === null) {
                    continue;
                }

                $key = $options->useAlias ? $entry['fieldName'] : $name;
                $result[$key] = self::serializeValue($value, $options, $property);
            }

            return self::withDynamicProperties($model, $result, $declared, $options);
        } finally {
            DepthGuard::leave();
        }
    }

    /**
     * Serializes a single value: in 'json' mode DateTimeInterface -> string
     * and enums -> backing value/case name; in 'php' mode both are kept
     * as-is. BaseModel -> recursive dict, array -> recurse into elements
     * with the owning property so its #[DateTime] format and timezone reach
     * the dates of a list, else convert in json mode and copy in php mode.
     */
    private static function serializeValue(mixed $value, ToDictOptions $options, ?ReflectionProperty $property): mixed
    {
        DepthGuard::enter(context: 'serialization');

        try {
            return self::convertValue($value, $options, $property);
        } finally {
            DepthGuard::leave();
        }
    }

    private static function convertValue(mixed $value, ToDictOptions $options, ?ReflectionProperty $property): mixed
    {
        if ($value instanceof \DateTimeInterface) {
            return $options->isPhpMode() ? $value : self::formatDateTime($value, $property);
        }

        if ($value instanceof \UnitEnum) {
            if ($options->isPhpMode()) {
                return $value;
            }

            return $value instanceof \BackedEnum ? $value->value : $value->name;
        }

        if ($value instanceof BaseModel) {
            return self::serializeWith($value, $options);
        }

        if (is_array($value)) {
            // Null elements are always kept, so a list keeps its shape
            $result = [];

            foreach ($value as $key => $element) {
                $result[$key] = self::serializeValue($element, $options, $property);
            }

            return $result;
        }

        if ($options->isPhpMode()) {
            return $value;
        }

        return self::toJsonValue($value, $options);
    }

    /**
     * Converts a non-model scalar or object into its json-ready form,
     * rejecting the values json_encode() cannot represent.
     */
    private static function toJsonValue(mixed $value, ToDictOptions $options): mixed
    {
        if (is_float($value) && ! is_finite($value)) {
            $rendered = match (true) {
                is_nan($value) => 'NAN',
                $value > 0 => 'INF',
                default => '-INF',
            };

            throw new \ValueError(sprintf(
                'BaseModel::toDict(): %s is not representable in "json" mode, use mode: "php" to keep it.',
                $rendered,
            ));
        }

        if (is_resource($value)) {
            throw new \ValueError(
                'BaseModel::toDict(): a resource is not representable in "json" mode, use mode: "php" to keep it.',
            );
        }

        if ($value instanceof \Closure) {
            throw new \ValueError(
                'BaseModel::toDict(): a closure is not representable in "json" mode, use mode: "php" to keep it.',
            );
        }

        if ($value instanceof \JsonSerializable) {
            return self::serializeValue($value->jsonSerialize(), $options, null);
        }

        if ($value instanceof \Stringable) {
            return (string) $value;
        }

        if (is_object($value)) {
            // Plain objects have no dict contract of their own: their public
            // properties are recursed so the result stays json-ready
            $result = [];

            foreach (get_object_vars($value) as $key => $element) {
                $result[$key] = self::serializeValue($element, $options, null);
            }

            return $result;
        }

        return $value;
    }

    /**
     * Formats a date with the #[DateTime] constraint of the owning property
     * when it declares one. The conversion goes through an immutable copy,
     * so a DateTime and a DateTimeImmutable alike take the declared timezone
     * without the model's object being mutated.
     */
    private static function formatDateTime(\DateTimeInterface $value, ?ReflectionProperty $property): string
    {
        $format = self::DEFAULT_OUTPUT_FORMAT;
        $timezone = null;

        if ($property !== null) {
            $dateTime = Constraints::dateTimeOf($property);

            if ($dateTime !== null) {
                if ($dateTime->format !== self::DEFAULT_PARSE_FORMAT) {
                    $format = $dateTime->format;
                }

                $timezone = $dateTime->getTimezoneObj();
            }
        }

        if ($timezone === null) {
            return $value->format($format);
        }

        return \DateTimeImmutable::createFromInterface($value)->setTimezone($timezone)->format($format);
    }

    /**
     * Appends the initialized dynamic properties the reflection walk cannot
     * see (ModelConfigs extra: 'allow'). Declared properties are skipped by
     * name, so aliased and sensitive ones keep the name they were emitted
     * under or stay omitted.
     *
     * @param  array<string, mixed>  $result
     * @param  array<string, true>  $declared
     * @return array<string, mixed>
     */
    private static function withDynamicProperties(
        BaseModel $model,
        array $result,
        array $declared,
        ToDictOptions $options,
    ): array {
        foreach (get_object_vars($model) as $name => $value) {
            if (array_key_exists($name, $declared) || array_key_exists($name, $result)) {
                continue;
            }

            if (! $options->keepsNulls() && $value === null) {
                continue;
            }

            $result[$name] = self::serializeValue($value, $options, null);
        }

        return $result;
    }

    /**
     * The prepared property entries of a model class hierarchy, cached per
     * class and alias generator.
     *
     * @return list<array{property: ReflectionProperty, name: string, fieldName: string, hasDefault: bool, sensitive: bool, noSerialize: bool}>
     */
    private static function entries(string $class, ?string $generator): array
    {
        $cacheKey = $class."\0".(string) $generator;

        if (isset(self::$entryCache[$cacheKey])) {
            return self::$entryCache[$cacheKey];
        }

        $entries = [];

        foreach (Hydrator::entriesFor($cacheKey, $class, $generator) as $entry) {
            $entries[] = [
                'property' => $entry['property'],
                'name' => $entry['name'],
                'fieldName' => $entry['fieldName'],
                'hasDefault' => $entry['hasDefault'],
                'sensitive' => $entry['sensitive'],
                'noSerialize' => $entry['noSerialize'],
            ];
        }

        return self::$entryCache[$cacheKey] = $entries;
    }

    /**
     * Whether the property declares hooks (PHP 8.4+ syntax).
     */
    private static function hasHooks(ReflectionProperty $property): bool
    {
        return PHP_VERSION_ID >= 80_400 && $property->getHooks() !== [];
    }
}
