<?php

declare(strict_types=1);

namespace Attributes\Strictify;

use Attributes\Strictify\Fields\Sensitive;
use Attributes\Strictify\Internal\ErrorMessages;
use Attributes\Strictify\Internal\ToDict;

abstract class BaseModel
{
    /**
     * Masks #[Sensitive] properties in debug output (print_r, var_dump,
     * ...): the dump shows the mask, the property keeps the real value.
     */
    public function __debugInfo(): array
    {
        $vars = get_object_vars($this);

        foreach ((new \ReflectionClass($this))->getProperties() as $property) {
            if ($property->isStatic() || ! array_key_exists($property->getName(), $vars)) {
                continue;
            }

            if ($property->getAttributes(Sensitive::class) !== []) {
                $vars[$property->getName()] = ErrorMessages::SENSITIVE_MASK;
            }
        }

        return $vars;
    }

    protected function beforeValidation(array $rawData, ModelConfigs $configs): array
    {
        return $rawData;
    }

    protected function afterValidation(array $rawData, ModelConfigs $configs): void {}

    /**
     * Serializes the model's public properties into an array. Keys are the
     * resolved field names (Alias / aliasGenerator) when $useAlias is set,
     * the raw property names otherwise. #[Sensitive] properties are omitted
     * unless $includeSensitive is set.
     *
     * $mode controls value conversion: 'json' (default) formats
     * DateTimeInterface values as strings and serializes enums to their
     * backing value (or case name for pure enums); 'php' returns datetimes
     * and enums as-is. The mode propagates into nested models and arrays.
     *
     * $includeNulls keeps null values when set (the default) and drops every
     * null field when it is false. The flag propagates into nested models;
     * null elements of an array are always kept, so a list keeps its shape.
     *
     * $includeNoSerialize keeps #[NoSerialize] properties when set and omits
     * them by default, including in nested models and arrays.
     *
     * $includeUnset keeps every property when set (the default); when false,
     * the properties validate() did not write — those still holding their
     * class default because the payload omitted them — are dropped. The flag
     * propagates into nested models. Dynamic properties from
     * ModelConfigs extra: 'allow' are always kept.
     */
    public function toDict(
        bool $includeSensitive = false,
        bool $useAlias = false,
        string $mode = 'json',
        bool $includeNulls = true,
        bool $includeNoSerialize = false,
        bool $includeUnset = true,
    ): array {
        if ($mode !== 'json' && $mode !== 'php') {
            throw new \ValueError(sprintf(
                'BaseModel::toDict(): Argument #3 ($mode) must be "json" or "php", "%s" given',
                $mode,
            ));
        }

        return ToDict::serialize(
            $this,
            $includeSensitive,
            $useAlias,
            $mode,
            $includeNulls,
            $includeNoSerialize,
            $includeUnset,
        );
    }
}
