<?php

declare(strict_types=1);

namespace Attributes\Strictify\Tests\Integration;

use Attributes\Strictify\BaseModel;
use Attributes\Strictify\Exceptions\InvalidBaseModelException;
use Attributes\Strictify\Exceptions\ValidationException;
use Attributes\Strictify\Fields\Alias;
use Attributes\Strictify\Fields\Constraint;
use Attributes\Strictify\Fields\Constraints\Between;
use Attributes\Strictify\Fields\Constraints\In;
use Attributes\Strictify\Fields\Constraints\Positive;
use Attributes\Strictify\Fields\Constraints\Size;
use Attributes\Strictify\Fields\Sensitive;
use ReflectionFunction;
use RuntimeException;

use function Attributes\Strictify\call;

#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class RejectsWord implements Constraint
{
    public function validate(mixed $value): bool
    {
        return $value !== 'word';
    }

    public function message(): string
    {
        return 'Must not be {value}';
    }
}

#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class RejectsMinor implements Constraint
{
    public function validate(mixed $value): bool
    {
        return ! $value instanceof CallFunctionConstraintUser || $value->age >= 18;
    }

    public function message(): string
    {
        return 'Must be an adult';
    }
}

#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class RejectsEveryValue implements Constraint
{
    public function validate(mixed $value): bool
    {
        throw new RuntimeException('constraint failure');
    }

    public function message(): string
    {
        return 'unreachable';
    }
}

class CallFunctionConstraintUser extends BaseModel
{
    public int $age;
}

describe('call function parameter constraints', function () {
    it('rejects a value that fails the constraint of the parameter', function () {
        try {
            call(
                fn (#[Positive] int $n): int => $n,
                ['n' => -5],
            );
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe([
                'n' => ['Must be a positive number'],
            ]);
        }
    });

    it('passes a value that satisfies the constraints of the parameter', function () {
        $result = call(
            fn (#[Between(18, 99)] int $age): int => $age,
            ['age' => 30],
        );

        expect($result)->toBe(30);
    });

    it('reports every failing constraint under the alias of the parameter', function () {
        try {
            call(
                fn (#[Alias('input'), Size(min: 5), In('a', 'b')] string $name): string => $name,
                ['input' => 'AB'],
            );
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe([
                'input' => ['Must have a size of at least 5', "Must be one of: 'a', 'b'"],
            ]);
        }
    });

    it('validates a value taken from the dependencies', function () {
        try {
            call(fn (#[Positive] int $n): int => $n, [], ['n' => -5]);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe([
                'n' => ['Must be a positive number'],
            ]);
        }
    });

    it('validates every leftover entry of a variadic parameter', function () {
        $fn = fn (#[In(1, 2)] int ...$nums): array => $nums;

        expect(call($fn, [1, 2]))->toBe([1, 2]);

        try {
            call($fn, [1, 2, 3]);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe([
                'nums' => ['Must be one of: 1, 2'],
            ]);
        }
    });

    it('applies a userland constraint', function () {
        try {
            call(
                fn (#[RejectsWord] string $value): string => $value,
                ['value' => 'word'],
            );
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe([
                'value' => ["Must not be 'word'"],
            ]);
        }
    });

    it('applies the constraint of the parameter to the hydrated model', function () {
        try {
            call(
                fn (#[RejectsMinor] CallFunctionConstraintUser $user): int => $user->age,
                ['user' => ['age' => 15]],
            );
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe([
                'user' => ['Must be an adult'],
            ]);
        }
    });

    it('rejects malformed constraint arguments naming the parameter', function () {
        $fn = fn (#[Between(99, 18)] int $age): int => $age;
        $name = (new ReflectionFunction($fn))->getName();

        try {
            call($fn, ['age' => 30]);
            expect(false)->toBeTrue('expected an InvalidBaseModelException');
        } catch (InvalidBaseModelException $e) {
            expect($e->getMessage())->toBe(
                'Attribute "Attributes\Strictify\Fields\Constraints\Between" on parameter $age of '
                .$name
                .'(): $min (99) must be less than or equal to $max (18).',
            );
        }
    });

    it('redacts a sensitive parameter value in a constraint message', function () {
        try {
            // @mago-ignore lint:no-literal-password
            call(
                fn (#[\SensitiveParameter, RejectsWord] string $password): string => $password,
                ['password' => 'word'],
            );
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe([
                'password' => ['Must not be ***'],
            ]);
        }
    });

    it('redacts a #[Sensitive] parameter value in a constraint message', function () {
        try {
            // @mago-ignore lint:no-literal-password
            // @mago-ignore lint:sensitive-parameter
            call(
                fn (#[Sensitive, RejectsWord] string $password): string => $password,
                ['password' => 'word'],
            );
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe([
                'password' => ['Must not be ***'],
            ]);
        }
    });

    it('propagates an exception thrown by a constraint', function () {
        call(
            fn (#[RejectsEveryValue] string $value): string => $value,
            ['value' => 'anything'],
        );
    })->throws(RuntimeException::class, 'constraint failure');
});
