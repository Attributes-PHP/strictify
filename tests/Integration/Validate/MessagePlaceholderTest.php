<?php

declare(strict_types=1);

namespace Attributes\Strictify\Tests\Integration\Validate;

use Attributes\Strictify\BaseModel;
use Attributes\Strictify\Exceptions\ValidationException;
use Attributes\Strictify\Fields\Constraints\Between;
use Attributes\Strictify\Fields\Constraints\Min;
use Attributes\Strictify\Fields\ErrorMessage;
use Attributes\Strictify\Fields\Sensitive;
use Attributes\Strictify\Tests\Models\Enums\EnumBasicTwoValues;

use function Attributes\Strictify\validate;

describe('error message placeholders', function () {
    it('renders {field} in the required message', function () {
        $model = new class extends BaseModel {
            #[ErrorMessage(required: '{field} is missing')]
            public int $age;
        };

        try {
            validate([], $model);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['age' => ['age is missing']]);
        }
    });

    it('renders {value} in a custom constraint message', function () {
        $model = new class extends BaseModel {
            #[Min(10)]
            #[ErrorMessage(min: 'too small: {value}')]
            public int $n;
        };

        try {
            validate(['n' => 3], $model);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['n' => ['too small: 3']]);
        }
    });

    it('renders {expected} in a custom constraint message', function () {
        $model = new class extends BaseModel {
            #[Between(5, 10)]
            #[ErrorMessage(between: 'pick {expected}')]
            public int $n;
        };

        try {
            validate(['n' => 3], $model);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['n' => ['pick 5 and 10']]);
        }
    });

    it('masks {value} of sensitive fields', function () {
        $model = new class extends BaseModel {
            #[Sensitive]
            #[ErrorMessage(type: 'bad value {value}')]
            public string $password;
        };

        try {
            validate(['password' => 42], $model);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['password' => ['bad value ***']]);
        }
    });

    it('renders enum cases in {expected} of the type message', function () {
        $model = new class extends BaseModel {
            public EnumBasicTwoValues $role;
        };

        try {
            validate(['role' => 'admin'], $model);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['role' => ["Must be 'One' or 'Two'"]]);
        }
    });

    it('renders the received value type in {value} of the type message', function () {
        $model = new class extends BaseModel {
            #[ErrorMessage(type: 'expected {expected}, got {value}')]
            public string $name;
        };

        try {
            validate(['name' => 42], $model);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['name' => ['expected string, got 42']]);
        }
    });
});
