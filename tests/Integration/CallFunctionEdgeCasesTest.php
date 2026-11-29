<?php

declare(strict_types=1);

namespace Attributes\Strictify\Tests\Integration;

use ValueError;

use function Attributes\Strictify\call;

describe('call() edge cases', function () {
    it('calls a string function by name', function () {
        expect(call('strtoupper', ['abc']))->toBe('ABC');
    });

    it('calls a closure with named params', function () {
        $fn = static fn (int $a, int $b): int => $a + $b;

        expect(call($fn, ['a' => 2, 'b' => 3]))->toBe(5);
    });

    it('rejects a non-positive max depth', function (int $maxDepth) {
        call('strtoupper', ['abc'], [], $maxDepth);
    })->with([0, -1])->throws(ValueError::class, 'Argument #4 ($maxDepth) must be greater than 0');
});
