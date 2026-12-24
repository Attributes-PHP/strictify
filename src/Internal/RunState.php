<?php

declare(strict_types=1);

namespace Attributes\Strictify\Internal;

/**
 * The strict mode of the run in progress, and the strict_types of the file
 * that called into the library.
 *
 * Every call() and validate() run publishes its mode for its duration: the
 * $strict argument of the call when it passes one, else the strict_types of
 * the file that writes the call. A run nested in another stands on its own —
 * it resolves from its own $strict argument and its own calling file instead
 * of inheriting the mode around it — and the previous mode is restored once
 * the nested run returns.
 *
 * A config that declares no mode reports the mode in force: the run's, and
 * the strict_types of the calling file at the top.
 *
 * @internal
 */
final class RunState
{
    private static bool $active = false;

    private static bool $strict = false;

    /**
     * The strict_types of each calling file read so far, so a file is read
     * and parsed once per request.
     *
     * @var array<string, bool>
     */
    private static array $fileCache = [];

    /**
     * Publishes the strict mode of a run for its duration and returns the
     * previous state for restore().
     *
     * @param  bool|null  $explicit  the $strict argument of the call, when it passes one
     * @return array{bool, bool} the previous mode and active flag
     */
    public static function enter(?bool $explicit): array
    {
        $previous = [self::$strict, self::$active];

        self::$strict = $explicit ?? self::callingFileStrictTypes();
        self::$active = true;

        return $previous;
    }

    /**
     * Puts the mode back once the run unwinds.
     *
     * @param  array{bool, bool}  $previous  the state enter() returned
     */
    public static function restore(array $previous): void
    {
        [self::$strict, self::$active] = $previous;
    }

    /**
     * The strict mode in force: the one the run published, else the
     * strict_types of the file that triggered this code.
     */
    public static function mode(): bool
    {
        return self::$active ? self::$strict : self::callingFileStrictTypes();
    }

    /**
     * The strict_types of the file that called into the library: the first
     * frame outside src/, read from the file itself the way the engine reads
     * it for a direct call. A file that cannot be read (eval'd code, a
     * deleted file) falls back to strict, the library default.
     */
    private static function callingFileStrictTypes(): bool
    {
        $source = dirname(__DIR__).DIRECTORY_SEPARATOR;

        foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 20) as $frame) {
            $file = $frame['file'] ?? null;

            if ($file === null || str_starts_with($file, $source)) {
                continue;
            }

            return self::fileDeclaresStrictTypes($file);
        }

        return true;
    }

    private static function fileDeclaresStrictTypes(string $file): bool
    {
        return self::$fileCache[$file] ??= self::parse($file);
    }

    /**
     * Whether the file opens with declare(strict_types=1): the declaration
     * must be the first statement of the script, so the first significant
     * tokens of the file decide.
     */
    private static function parse(string $file): bool
    {
        $code = @file_get_contents($file);

        if ($code === false) {
            return true;
        }

        $expected = [T_DECLARE, '(', T_STRING, '=', T_LNUMBER, ')', ';'];
        $index = 0;

        foreach (token_get_all($code) as $token) {
            if (is_array($token) && in_array($token[0], [T_OPEN_TAG, T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }

            if ($index >= count($expected)) {
                break;
            }

            $want = $expected[$index];

            if (is_array($token)) {
                if ($token[0] !== $want) {
                    return false;
                }

                if ($want === T_STRING && strcasecmp($token[1], 'strict_types') !== 0) {
                    return false;
                }

                if ($want === T_LNUMBER && $token[1] !== '1') {
                    return false;
                }
            } elseif ($token !== $want) {
                return false;
            }

            $index++;
        }

        return $index === count($expected);
    }
}
