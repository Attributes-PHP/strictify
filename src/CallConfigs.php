<?php

declare(strict_types=1);

namespace Attributes\Strictify;

use Attributes\Strictify\Internal\RunState;

#[\Attribute(\Attribute::TARGET_FUNCTION | \Attribute::TARGET_METHOD)]
final class CallConfigs
{
    private const ALIAS_GENERATORS = ['pascal', 'camel', 'snake', 'kebab'];

    private ?string $aliasGenerator = null;

    private bool $strToLower = false;

    private bool $strToUpper = false;

    private bool $stripWhitespace = false;

    private ?bool $strict = null;

    public function __construct(
        ?string $aliasGenerator = null,
        bool $strToLower = false,
        bool $strToUpper = false,
        bool $stripWhitespace = false,
        ?bool $strict = null,
    ) {
        if ($aliasGenerator !== null) {
            $normalized = strtolower($aliasGenerator);
            if (! in_array($normalized, self::ALIAS_GENERATORS, true)) {
                throw new \ValueError(sprintf('Attributes\Strictify\CallConfigs::__construct(): Argument #1 must be of one of the following options: %s', implode(
                    ', ',
                    self::ALIAS_GENERATORS,
                )));
            }

            $this->aliasGenerator = $normalized;
        }

        $this->strToLower = $strToLower;
        $this->strToUpper = $strToUpper;
        $this->stripWhitespace = $stripWhitespace;
        // isStrict() always reports a mode: an undeclared one resolves
        // through the run in force, and the strict_types of the calling
        // file at the top
        $this->strict = $strict ?? RunState::mode();
    }

    public function getAliasGenerator(): ?string
    {
        return $this->aliasGenerator;
    }

    public function isStrToLower(): bool
    {
        return $this->strToLower;
    }

    public function isStrToUpper(): bool
    {
        return $this->strToUpper;
    }

    public function isStripWhitespace(): bool
    {
        return $this->stripWhitespace;
    }

    public function isStrict(): bool
    {
        return $this->strict ?? RunState::mode();
    }
}
