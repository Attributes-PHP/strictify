<?php

declare(strict_types=1);

namespace Attributes\Strictify\Internal;

use Attributes\Strictify\CallConfigs;
use Attributes\Strictify\Exceptions\InvalidBaseModelException;
use ReflectionFunctionAbstract;

/**
 * The #[CallConfigs] of a callable — a function, a method or a closure —
 * resolved from its attribute into plain values. A callable without the
 * attribute keeps the declared defaults; an undeclared strict leaves the
 * mode to the run.
 *
 * Only the attribute of the callable itself is read: a method does not
 * inherit the #[ModelConfigs] of its class, since that one configures the
 * class as a model.
 *
 * @internal
 */
final class ResolvedCallConfigs
{
    private const ALIAS_GENERATORS = ['pascal', 'camel', 'snake', 'kebab'];

    private const ARGUMENT_NAMES = [
        'aliasGenerator',
        'strToLower',
        'strToUpper',
        'stripWhitespace',
        'strict',
    ];

    private function __construct(
        public readonly ?string $aliasGenerator,
        public readonly bool $strToLower,
        public readonly bool $strToUpper,
        public readonly bool $stripWhitespace,
        public readonly ?bool $strict,
    ) {}

    /**
     * Resolves the #[CallConfigs] attribute of a callable, the options that
     * describe a model payload as a whole (extra, stopAtFirstError) excluded.
     *
     * @throws InvalidBaseModelException when an option value belongs to a malformed declaration
     */
    public static function resolve(ReflectionFunctionAbstract $callable): self
    {
        $generator = null;
        $strToLower = false;
        $strToUpper = false;
        $stripWhitespace = false;
        $strict = null;

        $attributes = $callable->getAttributes(CallConfigs::class);

        if ($attributes !== []) {
            foreach ($attributes[0]->getArguments() as $name => $value) {
                $index = is_int($name) ? $name : self::argumentIndex($name);
                $argumentNumber = $index + 1;
                $argumentName = self::ARGUMENT_NAMES[$index] ?? throw new \Error(sprintf(
                    'Unknown named parameter $%s',
                    is_int($name) ? $index : $name,
                ));

                switch ($index) {
                    case 0: // aliasGenerator
                        if ($value === null) {
                            break;
                        }

                        if (! is_string($value)) {
                            throw new InvalidBaseModelException(sprintf(
                                'Attributes\Strictify\CallConfigs::__construct(): Argument #%d ($%s) must be of type ?string, %s given',
                                $argumentNumber,
                                $argumentName,
                                Value::typeName($value),
                            ));
                        }

                        if (! in_array(strtolower($value), self::ALIAS_GENERATORS, true)) {
                            throw new InvalidBaseModelException(
                                'Attributes\Strictify\CallConfigs::__construct(): Argument #1 must be of one of the following options: pascal, camel, snake, kebab',
                            );
                        }

                        $generator = strtolower($value);

                        break;
                    default: // strToLower, strToUpper, stripWhitespace, strict
                        if ($index === 4 && $value === null) {
                            // strict: null declares nothing; the run decides
                            // the mode
                            break;
                        }

                        if (! is_bool($value)) {
                            throw new InvalidBaseModelException(sprintf(
                                'Attributes\Strictify\CallConfigs::__construct(): Argument #%d ($%s) must be of type bool, %s given',
                                $argumentNumber,
                                $argumentName,
                                Value::typeName($value),
                            ));
                        }

                        switch ($index) {
                            case 1:
                                $strToLower = $value;

                                break;
                            case 2:
                                $strToUpper = $value;

                                break;
                            case 3:
                                $stripWhitespace = $value;

                                break;
                            case 4:
                                $strict = $value;

                                break;
                        }
                }
            }
        }

        return new self($generator, $strToLower, $strToUpper, $stripWhitespace, $strict);
    }

    /**
     * The configs with the strict mode in force: a mode the attribute
     * declares wins, an undeclared one follows the run, and the strict_types
     * of the calling file at the top.
     */
    public function effective(): self
    {
        if ($this->strict !== null) {
            return $this;
        }

        return new self(
            $this->aliasGenerator,
            $this->strToLower,
            $this->strToUpper,
            $this->stripWhitespace,
            RunState::mode(),
        );
    }

    /**
     * Materializes the configs as a CallConfigs instance, the argument a
     * config-aware constraint of a parameter receives.
     */
    public function toCallConfigs(): CallConfigs
    {
        return new CallConfigs(
            $this->aliasGenerator,
            $this->strToLower,
            $this->strToUpper,
            $this->stripWhitespace,
            $this->strict,
        );
    }

    private static function argumentIndex(string $name): int
    {
        return match ($name) {
            'aliasGenerator' => 0,
            'strToLower' => 1,
            'strToUpper' => 2,
            'stripWhitespace' => 3,
            'strict' => 4,
            default => throw new \Error("Unknown named parameter \${$name}"),
        };
    }
}
