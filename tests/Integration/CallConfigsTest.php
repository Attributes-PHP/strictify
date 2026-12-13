<?php

declare(strict_types=1);

namespace Attributes\Strictify\Tests\Integration;

use Attributes\Strictify\BaseModel;
use Attributes\Strictify\CallConfigs;
use Attributes\Strictify\Exceptions\InvalidBaseModelException;
use Attributes\Strictify\Exceptions\ValidationException;
use Attributes\Strictify\Fields\Alias;
use Attributes\Strictify\Fields\Constraints\Size;
use Attributes\Strictify\ModelConfigs;
use Error;
use ValueError;

use function Attributes\Strictify\call;

#[ModelConfigs(strict: true)]
class CallConfigsStrictModel extends BaseModel
{
    public int $age;
}

class CallConfigsService
{
    #[CallConfigs(strict: false)]
    public function loose(int $age): int
    {
        return $age;
    }

    public function strict(int $age): int
    {
        return $age;
    }
}

#[ModelConfigs(strict: false)]
class CallConfigsAnnotatedClass
{
    public function method(int $age): int
    {
        return $age;
    }
}

describe('call() follows the #[CallConfigs] of the callable', function () {
    it('coerces a scalar parameter in loose mode', function () {
        expect(call(#[CallConfigs(strict: false)] fn (int $age): int => $age, ['age' => '30']))->toBe(30);
        // @mago-ignore lint:no-boolean-flag-parameter
        expect(call(#[CallConfigs(strict: false)] fn (bool $flag): bool => $flag, ['flag' => 'yes']))->toBeTrue();
    });

    it('is strict by default, like validate()', function () {
        try {
            call(fn (int $age): int => $age, ['age' => '30']);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['age' => ['Must be integer']]);
        }
    });

    it('rejects a loose value under an explicit strict: true', function () {
        expect(fn () => call(#[CallConfigs(strict: true)] fn (int $age): int => $age, ['age' => '30']))
            ->toThrow(ValidationException::class);
    });

    it('reports the error under the parameter alias', function () {
        try {
            call(
                #[CallConfigs(strict: false)] fn (#[Alias('form')] int $age): int => $age,
                ['form' => 'oops'],
            );
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['form' => ['Must be integer']]);
        }
    });

    it('coerces a dependency value', function () {
        expect(call(#[CallConfigs(strict: false)] fn (int $age): int => $age, [], ['age' => '30']))->toBe(30);
    });

    it('coerces the leftover entries of a variadic parameter', function () {
        expect(call(#[CallConfigs(strict: false)] fn (int ...$numbers): array => $numbers, ['1', '2']))->toBe([1, 2]);
    });

    it('accepts null for a nullable hint in loose mode', function () {
        expect(call(#[CallConfigs(strict: false)] fn (?int $age): ?int => $age, ['age' => null]))->toBeNull();
    });

    it('keeps the model parameters on their own ModelConfigs', function () {
        expect(fn () => call(#[CallConfigs(strict: false)] fn (CallConfigsStrictModel $user): int => $user->age, [
            'user' => ['age' => '30'],
        ]))
            ->toThrow(ValidationException::class);
    });

    it('reads the attribute of a method', function () {
        expect(call([new CallConfigsService, 'loose'], ['age' => '30']))->toBe(30);
    });

    it('does not inherit the ModelConfigs of the class of a method', function () {
        expect(fn () => call([new CallConfigsAnnotatedClass, 'method'], ['age' => '30']))
            ->toThrow(ValidationException::class);
    });

    it('keeps a method without the attribute strict', function () {
        expect(fn () => call([new CallConfigsService, 'strict'], ['age' => '30']))
            ->toThrow(ValidationException::class);
    });

    it('reports a malformed option of a callable attribute', function () {
        expect(fn () => call(#[CallConfigs(strict: 1)] fn (int $age): int => $age, ['age' => 30]))
            ->toThrow(InvalidBaseModelException::class);
    });

    it('rejects an option of ModelConfigs', function () {
        expect(fn () => call(#[CallConfigs(extra: 'forbid')] fn (int $age): int => $age, ['age' => 30]))
            ->toThrow(Error::class, 'Unknown named parameter $extra');
    });
});

describe('CallConfigs string normalizations', function () {
    it('lowercases a string parameter', function () {
        expect(call(#[CallConfigs(strToLower: true)] fn (string $name): string => $name, ['name' => 'ANDRE']))
            ->toBe('andre');
    });

    it('uppercases a string parameter', function () {
        expect(call(#[CallConfigs(strToUpper: true)] fn (string $name): string => $name, ['name' => 'andre']))
            ->toBe('ANDRE');
    });

    it('strips the whitespace of a string parameter', function () {
        expect(call(#[CallConfigs(stripWhitespace: true)] fn (string $name): string => $name, ['name' => " Andre \n"]))
            ->toBe('Andre');
    });

    it('leaves a string bound for a non-string hint to the type check', function () {
        expect(fn () => call(#[CallConfigs(strToUpper: true)] fn (int $age): int => $age, ['age' => '30']))
            ->toThrow(ValidationException::class);
    });

    it('runs the constraints of the parameter on the normalized value', function () {
        $trimmed = #[CallConfigs(stripWhitespace: true)] fn (#[Size(min: 5)] string $name): string => $name;

        expect(call($trimmed, ['name' => ' Andre ']))->toBe('Andre');

        try {
            call($trimmed, ['name' => ' Al ']);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['name' => ['Must have a size of at least 5']]);
        }
    });
});

describe('CallConfigs aliasGenerator', function () {
    it('derives the field name of a parameter from each generator', function () {
        expect(call(#[CallConfigs(aliasGenerator: 'pascal')] fn (string $firstName): string => $firstName, [
            'FirstName' => 'Andre',
        ]))
            ->toBe('Andre');

        expect(call(#[CallConfigs(aliasGenerator: 'camel')] fn (string $firstName): string => $firstName, [
            'firstName' => 'Andre',
        ]))
            ->toBe('Andre');

        expect(call(#[CallConfigs(aliasGenerator: 'snake')] fn (string $firstName): string => $firstName, [
            'first_name' => 'Andre',
        ]))
            ->toBe('Andre');

        expect(call(#[CallConfigs(aliasGenerator: 'kebab')] fn (string $firstName): string => $firstName, [
            'first-name' => 'Andre',
        ]))
            ->toBe('Andre');
    });

    it('reports a missing parameter under the generated field name', function () {
        try {
            call(#[CallConfigs(aliasGenerator: 'snake')] fn (string $firstName): string => $firstName, [
                'firstName' => 'Andre',
            ]);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['first_name' => ['Field is required']]);
        }
    });

    it('reports a type error under the generated field name', function () {
        try {
            call(#[CallConfigs(aliasGenerator: 'snake')] fn (int $firstAge): int => $firstAge, [
                'first_age' => 'oops',
            ]);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['first_age' => ['Must be integer']]);
        }
    });

    it('prefers the Alias of a parameter over the generator', function () {
        expect(call(
            #[CallConfigs(aliasGenerator: 'snake')] fn (#[Alias('form')] string $firstName): string => $firstName,
            [
                'form' => 'Andre',
            ],
        ))
            ->toBe('Andre');
    });

    it('reports a malformed generator of the attribute', function () {
        expect(fn () => call(#[CallConfigs(aliasGenerator: 'invalid')] fn (string $name): string => $name, [
            'name' => 'a',
        ]))
            ->toThrow(InvalidBaseModelException::class);
    });
});

describe('CallConfigs attribute', function () {
    it('exposes the declared options through its getters', function () {
        $configs = new CallConfigs(
            aliasGenerator: 'SNAKE',
            strToLower: true,
            strToUpper: true,
            stripWhitespace: true,
            strict: false,
        );

        expect($configs->getAliasGenerator())->toBe('snake');
        expect($configs->isStrToLower())->toBeTrue();
        expect($configs->isStrToUpper())->toBeTrue();
        expect($configs->isStripWhitespace())->toBeTrue();
        expect($configs->isStrict())->toBeFalse();
    });

    it('defaults every option', function () {
        $configs = new CallConfigs;

        expect($configs->getAliasGenerator())->toBeNull();
        expect($configs->isStrToLower())->toBeFalse();
        expect($configs->isStrToUpper())->toBeFalse();
        expect($configs->isStripWhitespace())->toBeFalse();
        expect($configs->isStrict())->toBeTrue();
    });

    it('rejects an unknown alias generator', function () {
        new CallConfigs(aliasGenerator: 'bogus');
    })->throws(ValueError::class, 'pascal, camel, snake, kebab');
});
