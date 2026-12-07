<?php

declare(strict_types=1);

namespace Attributes\Strictify\Fields\Constraints;

use Attributes\Strictify\Fields\NativeConstraint;
use Attributes\Strictify\Internal\ErrorMessages;

#[\Attribute(\Attribute::TARGET_PROPERTY | \Attribute::TARGET_PARAMETER)]
final readonly class Ascii implements NativeConstraint
{
    public function validate(mixed $value): bool
    {
        return is_string($value) && preg_match('/[\x80-\xFF]/', $value) !== 1;
    }

    /**
     * The error to report for a value that failed validate(): the catalog
     * error key and the {expected} placeholder override.
     *
     * @internal
     *
     * @return array{string, string|null}
     */
    public function error(mixed $value): array
    {
        return [is_string($value) ? ErrorMessages::ASCII : ErrorMessages::ASCII_TYPE, null];
    }
}
