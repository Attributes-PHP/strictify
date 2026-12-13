<?php

declare(strict_types=1);

namespace Attributes\Strictify\Internal;

use Attributes\Strictify\Container;
use ReflectionParameter;

/**
 * The two sources of one call() run and their positional cursors: the params
 * the caller handed over, and the dependency source (a plain array or a
 * Container). A named entry is never consumed positionally, so mixing the two
 * ways of keying the same array works.
 *
 * @internal
 */
final class CallSources
{
    public int $paramsCursor = 0;

    public int $dependenciesCursor = 0;

    /**
     * @param  array<string|int, mixed>  $params
     * @param  array<int|string, mixed>|Container  $dependencies
     */
    public function __construct(
        public readonly array $params,
        public readonly array|Container $dependencies,
    ) {}

    /**
     * Takes the next unused positional params entry, or null.
     *
     * @return array{value: mixed}|null
     */
    public function nextParams(ReflectionParameter $parameter): ?array
    {
        return self::nextPositional($this->params, $this->paramsCursor, $parameter);
    }

    /**
     * Takes the next unused positional dependency, or null.
     *
     * @return array{value: mixed}|null
     */
    public function nextDependency(ReflectionParameter $parameter): ?array
    {
        return self::nextPositional($this->dependencies, $this->dependenciesCursor, $parameter);
    }

    /**
     * Takes the next unused positional entry of a params or dependency source.
     * Named entries are matched against parameter names and skipped here; a
     * Container exposes its positional entries through integer ids.
     *
     * @param  array<string|int, mixed>|Container  $source
     * @return array{value: mixed}|null
     */
    private static function nextPositional(
        array|Container $source,
        int &$cursor,
        ReflectionParameter $parameter,
    ): ?array {
        if (is_array($source)) {
            $count = count($source);

            while ($cursor < $count) {
                $current = $cursor;
                $cursor++;

                if (array_key_exists($current, $source)) {
                    return ['value' => $source[$current]];
                }
            }

            return null;
        }

        $current = $cursor;
        $cursor++;

        $fetched = Dependencies::fetch($source, $current, $parameter);

        return $fetched['found'] ? ['value' => $fetched['value']] : null;
    }
}
