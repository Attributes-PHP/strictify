<?php

declare(strict_types=1);

namespace Attributes\Strictify\Tests\Integration\Constraints;

use Attributes\Strictify\BaseModel;
use Attributes\Strictify\Exceptions\ValidationException;
use Attributes\Strictify\Fields\Constraints\MultipleOf;

use function Attributes\Strictify\validate;

describe('MultipleOf constructor argument validation', function () {
    it('promotes value to a public property', function () {
        $constraint = new MultipleOf(3);

        expect($constraint->value)->toBe(3);
    });
});

describe('MultipleOf validation', function () {
    it('accepts numbers that are multiples of the divisor', function (int|float $value) {
        $model = new class extends BaseModel {
            #[MultipleOf(3)]
            public $value;
        };

        $result = validate(['value' => $value], $model);
        expect($result->value)->toBe($value);
    })->with([9, 3, 0, -6, 300]);

    it('accepts float multiples within representation noise', function () {
        $model = new class extends BaseModel {
            #[MultipleOf(0.1)]
            public $value;
        };

        $result = validate(['value' => 0.3], $model);
        expect($result->value)->toBe(0.3);
    });

    it('reports an error for non-multiples', function (int|float $value) {
        $model = new class extends BaseModel {
            #[MultipleOf(3)]
            public $value;
        };

        try {
            validate(['value' => $value], $model);
            expect(false)->toBeTrue();
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['value' => ['Must be a multiple of 3']]);
        }
    })->with([7, 1, -2, 3.5]);

    it('reports an error for non-numeric values', function () {
        $model = new class extends BaseModel {
            #[MultipleOf(3)]
            public $value;
        };

        try {
            validate(['value' => 'x'], $model);
            expect(false)->toBeTrue();
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['value' => ['Must be a multiple of 3']]);
        }
    });
});

describe('MultipleOf with a zero divisor', function () {
    it('accepts zero for int and float divisors alike', function (int|float $divisor, int|float $value) {
        $model = match (true) {
            is_int($divisor) => new class extends BaseModel {
                #[MultipleOf(0)]
                public int|float $value;
            },
            default => new class extends BaseModel {
                #[MultipleOf(0.0)]
                public int|float $value;
            },
        };

        expect(validate(['value' => $value], $model)->value)->toEqual($value);
    })->with([[0, 0], [0, 0.0], [0.0, 0.0], [0.0, 0]]);

    it('rejects every non-zero value', function (int|float $value) {
        $model = new class extends BaseModel {
            #[MultipleOf(0.0)]
            public int|float $value;
        };

        expect(fn () => validate(['value' => $value], $model))->toThrow(ValidationException::class);
    })->with([1, -1, 0.3, PHP_INT_MIN]);
});
