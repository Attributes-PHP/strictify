<?php

declare(strict_types=1);

namespace Attributes\Strictify\Internal;

/**
 * The string normalizations of ModelConfigs and CallConfigs.
 *
 * @internal
 */
final class Normalize
{
    /**
     * Applies stripWhitespace, strToLower and strToUpper in that order, so
     * strToUpper wins when both case flags are set.
     */
    public static function string(string $value, bool $stripWhitespace, bool $strToLower, bool $strToUpper): string
    {
        if ($stripWhitespace) {
            $value = trim($value, " \t\n\r\0\x0B");
        }

        if ($strToLower) {
            $value = strtolower($value);
        }

        if ($strToUpper) {
            $value = strtoupper($value);
        }

        return $value;
    }
}
