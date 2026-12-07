<?php

declare(strict_types=1);

namespace Attributes\Strictify\Fields\Constraints;

use Attributes\Strictify\Fields\NativeConstraint;
use Attributes\Strictify\Internal\ErrorMessages;
use Attributes\Strictify\Internal\Value;

#[\Attribute(\Attribute::TARGET_PROPERTY | \Attribute::TARGET_PARAMETER)]
final readonly class In implements NativeConstraint
{
    public array $values;

    public function __construct(string|int|float|bool ...$values)
    {
        $this->values = $values;
    }

    public function validate(mixed $value): bool
    {
        foreach ($this->values as $allowed) {
            if ($allowed === $value) {
                return true;
            }
        }

        return false;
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
        return [ErrorMessages::IN, Value::listString($this->values)];
    }

    /**
     * The compile-time argument rule: an empty list makes the constraint
     * fail every input.
     *
     * @internal
     */
    public function argError(): ?string
    {
        return $this->values === [] ? 'at least one value must be declared.' : null;
    }
}
