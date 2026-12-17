<?php

declare(strict_types=1);

namespace Attributes\Strictify\Internal;

use Attributes\Strictify\Exceptions\MaxDepthException;

/**
 * Nesting-depth guard for validation: nested models and nested array
 * shapes recurse, and each level consumes stack, so past the limit the
 * run stops with a catchable MaxDepthException instead of overflowing
 * the stack. The limit defaults to 512 and a validate()/call() run can
 * pass its own $maxDepth for its duration.
 *
 * @internal
 */
final class DepthGuard
{
    public const DEFAULT_LIMIT = 512;

    private static int $depth = 0;

    private static int $limit = self::DEFAULT_LIMIT;

    /**
     * Enters one nesting level, throwing past the limit. $context names the
     * run in the message: validation, serialization.
     */
    public static function enter(string $context = 'validation'): void
    {
        if (self::$depth >= self::$limit) {
            throw new MaxDepthException(sprintf(
                'Maximum %s nesting depth of %d exceeded: the payload nests models or arrays too deeply.',
                $context,
                self::$limit,
            ));
        }

        self::$depth++;
    }

    /**
     * Leaves one nesting level.
     */
    public static function leave(): void
    {
        self::$depth--;
    }

    /**
     * The current nesting depth, so a recursive build can check the limit
     * with its own message before entering a level.
     */
    public static function depth(): int
    {
        return self::$depth;
    }

    /**
     * The current depth limit.
     */
    public static function limit(): int
    {
        return self::$limit;
    }

    /**
     * Runs $callback with $limit as the depth limit, restoring the
     * previous limit afterwards (also on exception).
     */
    public static function withLimit(int $limit, callable $callback): mixed
    {
        $previous = self::$limit;
        self::$limit = $limit;

        try {
            return $callback();
        } finally {
            self::$limit = $previous;
        }
    }
}
