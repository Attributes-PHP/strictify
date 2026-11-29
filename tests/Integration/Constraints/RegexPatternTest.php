<?php

declare(strict_types=1);

namespace Attributes\Strictify\Tests\Integration\Constraints;

use Attributes\Strictify\BaseModel;
use Attributes\Strictify\Exceptions\ValidationException;
use Attributes\Strictify\Fields\Constraints\Regex;

use function Attributes\Strictify\validate;

describe('Regex constraint validation', function () {
    it('accepts values matching the pattern', function () {
        $model = new class extends BaseModel {
            #[Regex('/^a+$/')]
            public mixed $value;
        };

        expect(validate(['value' => 'aaa'], $model)->value)->toBe('aaa');
    });

    it('rejects non-matching values with the pattern in the message', function (mixed $value) {
        $model = new class extends BaseModel {
            #[Regex('/^a+$/')]
            public mixed $value;
        };

        try {
            validate(['value' => $value], $model);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['value' => ["Must match the pattern '/^a+$/'"]]);
        }
    })->with([
        'aab',
        'b',
        '',
        42,
        ['a'],
    ]);

    it('supports patterns with modifiers', function () {
        $model = new class extends BaseModel {
            #[Regex('/^abc$/i')]
            public mixed $value;
        };

        expect(validate(['value' => 'ABC'], $model)->value)->toBe('ABC');
    });
});

describe('Regex::patternError', function () {
    it('accepts compilable patterns', function (string $pattern) {
        expect(Regex::patternError($pattern))->toBeNull();
    })->with([
        '/^a+$/',
        '/^a+$/i',
        '~foo~imsx',
        '{a}',
        '#[0-9]+#u',
    ]);

    it('rejects malformed patterns with a reason', function (string $pattern, string $reason) {
        expect(Regex::patternError($pattern))->toBe($reason);
    })->with([
        'empty pattern' => ['', 'the pattern is empty.'],
        'alphanumeric delimiter' => ['abc', 'the delimiter must not be alphanumeric, a backslash or whitespace.'],
        'backslash delimiter' => ['\\abc', 'the delimiter must not be alphanumeric, a backslash or whitespace.'],
        'whitespace delimiter' => [" a/", 'the delimiter must not be alphanumeric, a backslash or whitespace.'],
        'missing closing delimiter' => ['/abc', 'no ending delimiter was found.'],
        'unknown modifier' => ['/a/z', "unknown modifier 'z'."],
        'duplicate modifier' => ['/a/ii', "duplicate modifier 'i'."],
        'NUL byte in body' => ["/\0/", 'the pattern contains a NUL byte.'],
        'unbalanced bracket delimiter' => ['{a', 'no ending delimiter was found.'],
    ]);
});
