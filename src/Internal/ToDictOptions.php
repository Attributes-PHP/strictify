<?php

declare(strict_types=1);

namespace Attributes\Strictify\Internal;

/**
 * The options of one toDict() walk: the flags and the mode, carried into the
 * nested models, arrays and objects the walk recurses through.
 *
 * @internal
 */
final class ToDictOptions
{
    public function __construct(
        public readonly bool $includeSensitive,
        public readonly bool $includeNulls,
        public readonly bool $useAlias,
        public readonly string $mode,
        public readonly bool $includeNoSerialize = false,
        public readonly bool $includeUnset = true,
    ) {}

    public function keepsNulls(): bool
    {
        return $this->includeNulls;
    }

    public function isPhpMode(): bool
    {
        return $this->mode === 'php';
    }
}
