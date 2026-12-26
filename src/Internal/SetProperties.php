<?php

declare(strict_types=1);

namespace Attributes\Strictify\Internal;

use Attributes\Strictify\BaseModel;
use WeakMap;

/**
 * Tracks the properties validate() explicitly wrote on each model instance,
 * so toDict(includeUnset: false) can drop the ones that still hold their
 * class default because the payload omitted them.
 *
 * The extension keeps the set on the model object itself, where it stays
 * invisible to get_object_vars(), (array) casts and serialize(); userland
 * PHP has no such per-object storage, so the set lives in a WeakMap keyed
 * by the instance and dies with it.
 *
 * Only properties with a class default are tracked: a required property
 * fails validation when the payload omits it, so a hydrated model always
 * has it set, and an unhydrated one is caught by the initialization
 * check in toDict(). A property written directly on the model, outside
 * validate(), is not tracked, exactly like the extension.
 *
 * @internal
 */
final class SetProperties
{
    /**
     * @var WeakMap<BaseModel, array<string, true>>|null
     */
    private static ?WeakMap $sets = null;

    /**
     * Marks a property as explicitly written on the model by validate().
     */
    public static function mark(BaseModel $model, string $property): void
    {
        self::$sets ??= new WeakMap;

        $set = self::$sets[$model] ?? [];
        $set[$property] = true;

        self::$sets[$model] = $set;
    }

    /**
     * Whether validate() explicitly wrote the property on the model.
     */
    public static function isSet(BaseModel $model, string $property): bool
    {
        if (self::$sets === null) {
            return false;
        }

        $set = self::$sets[$model] ?? null;

        return $set !== null && isset($set[$property]);
    }
}
