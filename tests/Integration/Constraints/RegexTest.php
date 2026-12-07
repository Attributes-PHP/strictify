<?php

declare(strict_types=1);

namespace Attributes\Strictify\Tests\Integration\Constraints;

use Attributes\Strictify\BaseModel;
use Attributes\Strictify\Exceptions\InvalidBaseModelException;
use Attributes\Strictify\Exceptions\ValidationException;
use Attributes\Strictify\Fields\Constraints\Regex;
use TypeError;

use function Attributes\Strictify\validate;

describe('Regex constructor argument validation', function () {
    it('promotes regex to a public property', function () {
        $constraint = new Regex('/^[a-z]+$/');

        expect($constraint->regex)->toBe('/^[a-z]+$/');
    });

    it('throws a TypeError for non-string patterns', function () {
        expect(fn () => new Regex(123))->toThrow(TypeError::class);
    });
});

describe('Regex validation', function () {
    it('accepts strings matching the pattern', function (string $value) {
        $model = new class extends BaseModel {
            #[Regex('/^[a-z]+$/')]
            public string $value;
        };

        $result = validate(['value' => $value], $model);
        expect($result->value)->toBe($value);
    })->with(['abc', 'a', 'abcdefghijklmnopqrstuvwxyz', 'aaa']);

    it('supports patterns with modifiers', function () {
        $model = new class extends BaseModel {
            #[Regex('/^abc$/i')]
            public mixed $value;
        };

        expect(validate(['value' => 'ABC'], $model)->value)->toBe('ABC');
    });

    it('reports an error for non-matching strings', function (string $value) {
        $model = new class extends BaseModel {
            #[Regex('/^[a-z]+$/')]
            public string $value;
        };

        try {
            validate(['value' => $value], $model);
            expect(false)->toBeTrue();
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['value' => ["Must match the pattern '/^[a-z]+$/'"]]);
        }
    })->with(['ABC', 'abc1', 'a b', '']);

    it('reports an error for non-string values', function () {
        $model = new class extends BaseModel {
            #[Regex('/x/')]
            public mixed $value;
        };

        try {
            validate(['value' => 123], $model);
            expect(false)->toBeTrue();
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['value' => ["Must match the pattern '/x/'"]]);
        }
    })->with([
        123,
        42.5,
        true,
        false,
        null,
        [[123]],
        new \stdClass,
    ]);

    it('rejects a pattern that does not compile when the field is first compiled', function () {
        $model = new class extends BaseModel {
            #[Regex('/(/')]
            public string $value;
        };

        // The pattern is validated at compile time, so validate() raises no
        // PCRE warning and the malformed model fails with a ValueError.
        expect(fn () => validate(['value' => 'x'], $model))->toThrow(
            InvalidBaseModelException::class,
            '::$value: the pattern does not compile: missing closing parenthesis at offset 1.',
        );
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
        '{a{b}c}',
        '<a>',
        '(a)',
        '#[0-9]+#u',
    ]);

    it('rejects malformed patterns with a reason', function (string $pattern, string $reason) {
        expect(Regex::patternError($pattern))->toBe($reason);
    })->with([
        'empty pattern' => ['', 'the pattern is empty.'],
        'alphanumeric delimiter' => ['abc', 'the delimiter must not be alphanumeric, a backslash or whitespace.'],
        'backslash delimiter' => ['\\abc', 'the delimiter must not be alphanumeric, a backslash or whitespace.'],
        'whitespace delimiter' => [' a/', 'the delimiter must not be alphanumeric, a backslash or whitespace.'],
        'missing closing delimiter' => ['/abc', 'no ending delimiter was found.'],
        'unknown modifier' => ['/a/z', "unknown modifier 'z'."],
        'duplicate modifier' => ['/a/ii', "duplicate modifier 'i'."],
        'NUL byte in body' => ["/\0/", 'the pattern contains a NUL byte.'],
        'unbalanced bracket delimiter' => ['{a', 'no ending delimiter was found.'],
    ]);
});
