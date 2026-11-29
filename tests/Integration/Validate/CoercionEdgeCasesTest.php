<?php

declare(strict_types=1);

namespace Attributes\Strictify\Tests\Integration\Validate;

use Attributes\Strictify\BaseModel;
use Attributes\Strictify\Exceptions\ValidationException;
use Attributes\Strictify\ModelConfigs;

use function Attributes\Strictify\validate;

describe('loose-mode coercion edge cases', function () {
    it('coerces numeric strings and ints to an int property', function (mixed $input, int $expected) {
        $model = new #[ModelConfigs(strict: false)] class extends BaseModel {
            public int $field;
        };

        expect(validate(['field' => $input], $model)->field)->toBe($expected);
    })->with([
        ['42', 42],
        ['-7', -7],
        [42.0, 42],
        [true, 1],
    ]);

    it('coerces to float', function (mixed $input, float $expected) {
        $model = new #[ModelConfigs(strict: false)] class extends BaseModel {
            public float $field;
        };

        expect(validate(['field' => $input], $model)->field)->toBe($expected);
    })->with([
        [1, 1.0],
        ['1.5', 1.5],
        [2.5, 2.5],
    ]);

    it('coerces scalars to string', function (mixed $input, string $expected) {
        $model = new #[ModelConfigs(strict: false)] class extends BaseModel {
            public string $field;
        };

        expect(validate(['field' => $input], $model)->field)->toBe($expected);
    })->with([
        [42, '42'],
        [1.5, '1.5'],
        [true, '1'],
        [false, ''],
    ]);

    it('coerces the engine boolean spellings to bool', function (mixed $input, bool $expected) {
        $model = new #[ModelConfigs(strict: false)] class extends BaseModel {
            public bool $field;
        };

        expect(validate(['field' => $input], $model)->field)->toBe($expected);
    })->with([
        ['true', true],
        ['TRUE', true],
        ['yes', true],
        ['on', true],
        ['1', true],
        ['t', true],
        ['y', true],
        [1, true],
        [1.0, true],
        ['false', false],
        ['no', false],
        ['off', false],
        ['0', false],
        ['f', false],
        ['n', false],
        [0, false],
        [0.0, false],
    ]);

    it('rejects values that cannot coerce to bool', function (mixed $input) {
        $model = new #[ModelConfigs(strict: false)] class extends BaseModel {
            public bool $field;
        };

        try {
            validate(['field' => $input], $model);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['field' => ['Must be boolean']]);
        }
    })->with([
        ['maybe'],
        [2],
        [2.5],
    ]);

    it('rejects non-numeric strings for an int property', function () {
        $model = new #[ModelConfigs(strict: false)] class extends BaseModel {
            public int $field;
        };

        try {
            validate(['field' => 'abc'], $model);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['field' => ['Must be integer']]);
        }
    });

    it('rejects numeric strings for an int property in strict mode', function () {
        $model = new class extends BaseModel {
            public int $field;
        };

        try {
            validate(['field' => '42'], $model);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['field' => ['Must be integer']]);
        }
    });
});
