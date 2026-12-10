<?php

declare(strict_types=1);

namespace Attributes\Strictify\Tests\Integration;

use ArrayAccess;
use ArrayObject;
use Attributes\Strictify\BaseModel;
use Attributes\Strictify\Depends;
use Attributes\Strictify\Exceptions\CallException;
use Attributes\Strictify\Exceptions\InvalidBaseModelException;
use Attributes\Strictify\Exceptions\ValidationException;
use Attributes\Strictify\Fields\Alias;
use Attributes\Strictify\Fields\Sequence;
use Attributes\Strictify\ModelConfigs;
use Attributes\Strictify\Tests\Models\LazyHydrationModel;
use Attributes\Strictify\Type;
use Closure;
use Error;
use stdClass;
use TypeError;

use function Attributes\Strictify\call;
use function Attributes\Strictify\validate;

class CallFunctionUser extends BaseModel
{
    public int $age;

    public string $name;
}

#[ModelConfigs(strict: false)]
class CallFunctionLooseUser extends BaseModel
{
    public int $age;
}

class CallFunctionStrictUser extends BaseModel
{
    public int $age;
}

class CallFunctionAliasUser extends BaseModel
{
    #[Alias('user_name')]
    public string $name;
}

class CallFunctionNestedUser extends BaseModel
{
    public CallFunctionUser $user;
}

class CallFunctionTagsUser extends BaseModel
{
    #[Sequence(Type::string)]
    public array $tags;
}

class CallFunctionHooksUser extends BaseModel
{
    public string $name;

    protected function beforeValidation(array $rawData, ModelConfigs $configs): array
    {
        $rawData['name'] = 'hooked';

        return $rawData;
    }

    protected function afterValidation(array $rawData, ModelConfigs $configs): void
    {
        $this->name .= '-validated';
    }
}

class CallFunctionLazyContainer implements ArrayAccess
{
    public array $constructed = [];

    public function offsetExists(mixed $offset): bool
    {
        return in_array($offset, ['logger', 'db'], true);
    }

    public function offsetGet(mixed $offset): mixed
    {
        $this->constructed[] = $offset;

        $service = new stdClass;
        $service->name = "service-{$offset}";

        return $service;
    }

    public function offsetSet(mixed $offset, mixed $value): void {}

    public function offsetUnset(mixed $offset): void {}
}

function call_function_takes_model(CallFunctionUser $user): string
{
    return $user->name;
}

function call_function_returns_model(CallFunctionUser $user): CallFunctionUser
{
    return $user;
}

function call_function_takes_loose_user(CallFunctionLooseUser $user): int
{
    return $user->age;
}

function call_function_takes_strict_user(CallFunctionStrictUser $user): int
{
    return $user->age;
}

function call_function_takes_alias_user(CallFunctionAliasUser $user): string
{
    return $user->name;
}

function call_function_takes_tags_user(CallFunctionTagsUser $user): array
{
    return $user->tags;
}

function call_function_takes_hooks_user(CallFunctionHooksUser $user): string
{
    return $user->name;
}

function call_function_takes_model_and_dependency(CallFunctionUser $user, stdClass $service): string
{
    return $user->name.' from '.$service->name;
}

function call_function_takes_two_dependencies(stdClass $first, stdClass $second): string
{
    return $first->name.'+'.$second->name;
}

function call_function_takes_positional(string $first, int $second): string
{
    return $first.$second;
}

function call_function_takes_optional(string $first, string $second = 'default'): string
{
    return $first.$second;
}

function call_function_takes_optional_id(CallFunctionUser $user, int $id = 0): string
{
    return $id > 0 ? $user->name.'#'.$id : $user->name;
}

function call_function_takes_variadic(string ...$values): array
{
    return $values;
}

function call_function_takes_closure(Closure $factory): Closure
{
    return $factory;
}

#[Depends]
function call_function_depends_factory(): int
{
    return 20;
}

function call_function_takes_service(stdClass $logger): string
{
    return $logger->name;
}

class CallFunctionGreeter
{
    public static function hello(CallFunctionUser $user): string
    {
        return 'static:'.$user->name;
    }

    public function hi(CallFunctionUser $user): string
    {
        return 'method:'.$user->name;
    }
}

class CallFunctionInvokable
{
    public function __invoke(string $name): string
    {
        return 'yo '.$name;
    }
}

function call_function_takes_two_models(CallFunctionUser $user, CallFunctionAliasUser $aliasUser): string
{
    return $user->name.'/'.$aliasUser->name;
}

function call_function_takes_aliased_model(#[Alias('form')] CallFunctionUser $contactUsData): string
{
    return $contactUsData->name;
}

function call_function_takes_aliased_nested(#[Alias('payload')] CallFunctionNestedUser $data): string
{
    return $data->user->name;
}

function call_function_takes_aliased_dependency(#[Alias('logger')] stdClass $service): string
{
    return $service->name;
}

/*
 * CallFunctionMissing and CallFunctionMissingUnion are deliberately never
 * declared: a type hint naming a class that does not exist can never be
 * satisfied, so call() reports it.
 */
function call_function_takes_missing_class(CallFunctionMissing $notFound): string
{
    return 'unreachable';
}

function call_function_takes_missing_union(CallFunctionMissing|CallFunctionMissingUnion $notFound): string
{
    return 'unreachable';
}

function call_function_takes_missing_intersection(CallFunctionMissing&CallFunctionMissingUnion $notFound): string
{
    return 'unreachable';
}

function call_function_takes_missing_dnf((CallFunctionMissing&CallFunctionMissingUnion)|null $notFound): string
{
    return 'unreachable';
}

function call_function_takes_model_union(CallFunctionUser|CallFunctionMissingUnion $value): string
{
    return $value->name;
}

function call_function_takes_missing_or_int(CallFunctionMissing|int $value): string
{
    return is_int($value) ? 'int:'.$value : 'set';
}

function call_function_takes_two_missing_or_int(CallFunctionMissing|CallFunctionMissingUnion|int $value): string
{
    return is_int($value) ? 'int:'.$value : 'set';
}

function call_function_takes_model_or_int(CallFunctionUser|int $value): string
{
    return is_int($value) ? 'int:'.$value : $value->name;
}

function call_function_takes_missing_class_sensitive(#[\SensitiveParameter] CallFunctionMissing $notFound): string
{
    return 'unreachable';
}

function call_function_takes_lazy_model(LazyHydrationModel $user): string
{
    return $user->name;
}

function call_function_takes_nullable_missing(?CallFunctionMissing $value = null): string
{
    return $value === null ? 'null' : 'set';
}

function call_function_dependency_then_model(stdClass $service, CallFunctionUser $user): string
{
    return $service->name.'>'.$user->name;
}

function call_function_throws(): string
{
    throw new Error('callable failure');
}

describe('call function model hydration', function () {
    it('hydrates a model parameter from a positional params entry', function () {
        $result = call('Attributes\Strictify\Tests\Integration\call_function_takes_model', [
            ['name' => 'Andre', 'age' => 30],
        ]);
        expect($result)->toBe('Andre');
    });

    it('hydrates a model parameter from a params entry named after it', function () {
        $result = call('Attributes\Strictify\Tests\Integration\call_function_takes_model', [
            'user' => ['name' => 'Andre', 'age' => 30],
        ]);
        expect($result)->toBe('Andre');
    });

    it('accepts an already built model instance', function () {
        $user = new CallFunctionUser;
        $user->name = 'Andre';
        $user->age = 30;

        expect(call(fn (CallFunctionUser $user): string => $user->name, ['user' => $user]))->toBe('Andre');
    });

    it('accepts a closure as the callable', function () {
        $result = call(fn (CallFunctionUser $user): string => $user->name, ['user' => [
            'name' => 'Andre',
            'age' => 30,
        ]]);
        expect($result)->toBe('Andre');
    });

    it('returns the callable return value', function () {
        $rawData = ['name' => 'Andre', 'age' => 30];
        expect(call('Attributes\Strictify\Tests\Integration\call_function_returns_model', ['user' => $rawData]))
            ->toEqual(validate(
                $rawData,
                new CallFunctionUser,
            ));
    });

    it('coerces scalars in loose mode like validate', function () {
        $result = call('Attributes\Strictify\Tests\Integration\call_function_takes_loose_user', ['user' => [
            'age' => '30',
        ]]);
        expect($result)->toBe(30);
    });

    it('is strict by default like validate', function () {
        call('Attributes\Strictify\Tests\Integration\call_function_takes_strict_user', ['user' => ['age' => '30']]);
    })->throws(ValidationException::class);

    it('reports field errors through ValidationException like validate', function () {
        try {
            call('Attributes\Strictify\Tests\Integration\call_function_takes_strict_user', ['user' => ['age' => '30']]);
            expect(false)->toBeTrue();
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe([
                'user.age' => ['Must be integer'],
            ]);
        }
    });

    it('resolves the Alias attribute like validate', function () {
        $result = call('Attributes\Strictify\Tests\Integration\call_function_takes_alias_user', [
            'user' => ['user_name' => 'Andre'],
        ]);
        expect($result)->toBe('Andre');
    });

    it('validates array type hints like validate', function () {
        $result = call('Attributes\Strictify\Tests\Integration\call_function_takes_tags_user', [
            'user' => ['tags' => ['a', 'b']],
        ]);
        expect($result)->toBe(['a', 'b']);

        try {
            call('Attributes\Strictify\Tests\Integration\call_function_takes_tags_user', [
                'user' => ['tags' => ['a', 1]],
            ]);
            expect(false)->toBeTrue();
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe([
                'user.tags.1' => ['Must be string'],
            ]);
        }
    });

    it('runs the model hooks like validate', function () {
        $result = call('Attributes\Strictify\Tests\Integration\call_function_takes_hooks_user', ['user' => [
            'name' => 'ignored',
        ]]);
        expect($result)->toBe('hooked-validated');
    });

    it('reports a positional params entry that is neither an array nor a model', function () {
        try {
            call('Attributes\Strictify\Tests\Integration\call_function_takes_model', [
                30,
                ['name' => 'Andre', 'age' => 30],
            ]);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe([
                'user' => ['Must be Attributes\Strictify\Tests\Integration\CallFunctionUser'],
            ]);
        }
    });
});

describe('call function parameter aliases', function () {
    it('hydrates a model parameter from the params entry its Alias names', function () {
        $result = call('Attributes\Strictify\Tests\Integration\call_function_takes_aliased_model', [
            'form' => ['name' => 'Andre', 'age' => 30],
        ]);
        expect($result)->toBe('Andre');
    });

    it('reports model errors under the alias path', function () {
        try {
            call('Attributes\Strictify\Tests\Integration\call_function_takes_aliased_model', [
                'form' => ['name' => 'Andre', 'age' => 'old'],
            ]);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe([
                'form.age' => ['Must be integer'],
            ]);
        }
    });

    it('reports a model parameter with no source under its alias', function () {
        try {
            call('Attributes\Strictify\Tests\Integration\call_function_takes_aliased_model', []);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe([
                'form' => ['Must be Attributes\Strictify\Tests\Integration\CallFunctionUser'],
            ]);
        }
    });

    it('takes a dependency from the params entry its Alias names', function () {
        $result = call(
            'Attributes\Strictify\Tests\Integration\call_function_takes_aliased_dependency',
            ['logger' => service('aliased')],
        );
        expect($result)->toBe('aliased');
    });

    it('composes the dot path of a nested model under the alias', function () {
        try {
            call(
                'Attributes\Strictify\Tests\Integration\call_function_takes_aliased_nested',
                ['payload' => ['user' => ['name' => 'Andre', 'age' => 'old']]],
            );
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe([
                'payload.user.age' => ['Must be integer'],
            ]);
        }
    });

    it('rejects an empty alias name', function () {
        $fn = fn (#[Alias('')] string $value): string => $value;

        call($fn, ['value' => 'x']);
    })->throws(
        InvalidBaseModelException::class,
        'The #[Alias] name of parameter $value of',
    );

    it('rejects an alias name that is not a string', function () {
        $fn = fn (#[Alias(7)] string $value): string => $value;

        call($fn, ['value' => 'x']);
    })->throws(
        InvalidBaseModelException::class,
        'The #[Alias] name of parameter $value of',
    );
});

describe('call function type hints', function () {
    it('reports a type-hint class that does not exist', function () {
        try {
            call('Attributes\Strictify\Tests\Integration\call_function_takes_missing_class', [
                'notFound' => ['x' => 1],
            ]);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe([
                'notFound' => [
                    'The type hint class Attributes\Strictify\Tests\Integration\CallFunctionMissing of parameter $notFound of Attributes\Strictify\Tests\Integration\call_function_takes_missing_class() does not exist.',
                ],
            ]);
        }
    });

    it('reports a type-hint class that does not exist with no params at all', function () {
        try {
            call('Attributes\Strictify\Tests\Integration\call_function_takes_missing_class', []);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe([
                'notFound' => [
                    'The type hint class Attributes\Strictify\Tests\Integration\CallFunctionMissing of parameter $notFound of Attributes\Strictify\Tests\Integration\call_function_takes_missing_class() does not exist.',
                ],
            ]);
        }
    });

    it('keeps a sensitive parameter out of the missing class error', function () {
        try {
            call('Attributes\Strictify\Tests\Integration\call_function_takes_missing_class_sensitive', []);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe([
                'notFound' => [
                    'The type hint class Attributes\Strictify\Tests\Integration\CallFunctionMissing of parameter 1 of Attributes\Strictify\Tests\Integration\call_function_takes_missing_class_sensitive() does not exist.',
                ],
            ]);
        }
    });

    it('hydrates a model class the run has not loaded yet', function () {
        expect(class_exists(LazyHydrationModel::class, false))->toBeFalse();

        $result = call('Attributes\Strictify\Tests\Integration\call_function_takes_lazy_model', [
            'user' => ['name' => 'Andre'],
        ]);
        expect($result)->toBe('Andre');
    });

    it('keeps null legal for a nullable hint to a class that does not exist', function () {
        expect(call('Attributes\Strictify\Tests\Integration\call_function_takes_nullable_missing', ['value' => null]))
            ->toBe('null');
    });

    it('reports a nullable hint to a class that does not exist once a value is supplied', function () {
        try {
            call('Attributes\\Strictify\\Tests\\Integration\\call_function_takes_nullable_missing', ['value' => [
                'x' => 1,
            ]]);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe([
                'value' => [
                    'The type hint class Attributes\\Strictify\\Tests\\Integration\\CallFunctionMissing of parameter $value of Attributes\\Strictify\\Tests\\Integration\\call_function_takes_nullable_missing() does not exist.',
                ],
            ]);
        }
    });

    it('reports every class of a union hint that does not exist', function () {
        try {
            call('Attributes\\Strictify\\Tests\\Integration\\call_function_takes_missing_union', [['x' => 1]]);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            $messages = $e->getErrors()['notFound'];
            sort($messages);

            expect($messages)->toBe([
                'The type hint class Attributes\\Strictify\\Tests\\Integration\\CallFunctionMissing of parameter $notFound of Attributes\\Strictify\\Tests\\Integration\\call_function_takes_missing_union() does not exist.',
                'The type hint class Attributes\\Strictify\\Tests\\Integration\\CallFunctionMissingUnion of parameter $notFound of Attributes\\Strictify\\Tests\\Integration\\call_function_takes_missing_union() does not exist.',
            ]);
        }
    });

    it('reports every class of an intersection hint that does not exist', function () {
        try {
            call('Attributes\\Strictify\\Tests\\Integration\\call_function_takes_missing_intersection', [['x' => 1]]);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            $messages = $e->getErrors()['notFound'];
            sort($messages);

            expect($messages)->toBe([
                'The type hint class Attributes\\Strictify\\Tests\\Integration\\CallFunctionMissing of parameter $notFound of Attributes\\Strictify\\Tests\\Integration\\call_function_takes_missing_intersection() does not exist.',
                'The type hint class Attributes\\Strictify\\Tests\\Integration\\CallFunctionMissingUnion of parameter $notFound of Attributes\\Strictify\\Tests\\Integration\\call_function_takes_missing_intersection() does not exist.',
            ]);
        }
    });

    it('reports every class of a DNF hint that does not exist', function () {
        try {
            call('Attributes\\Strictify\\Tests\\Integration\\call_function_takes_missing_dnf', [['x' => 1]]);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            $messages = $e->getErrors()['notFound'];
            sort($messages);

            expect($messages)->toBe([
                'The type hint class Attributes\\Strictify\\Tests\\Integration\\CallFunctionMissing of parameter $notFound of Attributes\\Strictify\\Tests\\Integration\\call_function_takes_missing_dnf() does not exist.',
                'The type hint class Attributes\\Strictify\\Tests\\Integration\\CallFunctionMissingUnion of parameter $notFound of Attributes\\Strictify\\Tests\\Integration\\call_function_takes_missing_dnf() does not exist.',
            ]);
        }
    });

    it('hydrates the only model arm of a union hint', function () {
        $result = call('Attributes\\Strictify\\Tests\\Integration\\call_function_takes_model_union', [
            ['name' => 'Andre', 'age' => 30],
        ]);

        expect($result)->toBe('Andre');
    });

    it('passes a value of another arm of a union hint through', function () {
        expect(call('Attributes\\Strictify\\Tests\\Integration\\call_function_takes_model_or_int', [
            'value' => 7,
        ]))->toBe(
            'int:7',
        );
    });

    it('keeps a missing class arm harmless when another arm accepts the value', function () {
        expect(call('Attributes\\Strictify\\Tests\\Integration\\call_function_takes_missing_or_int', [
            'value' => 5,
        ]))->toBe(
            'int:5',
        );
    });

    it('keeps missing class arms harmless when a builtin arm of the union accepts the value', function () {
        expect(call('Attributes\\Strictify\\Tests\\Integration\\call_function_takes_two_missing_or_int', [
            'value' => 5,
        ]))->toBe(
            'int:5',
        );
    });
});

describe('call function dependencies', function () {
    it('matches dependencies by parameter name', function () {
        $first = new stdClass;
        $first->name = 'one';
        $second = new stdClass;
        $second->name = 'two';

        $result = call(
            'Attributes\Strictify\Tests\Integration\call_function_takes_two_dependencies',
            [],
            [
                'second' => $second,
                'first' => $first,
            ],
        );
        expect($result)->toBe('one+two');
    });

    it('falls back to positional dependencies in order', function () {
        $result = call('Attributes\Strictify\Tests\Integration\call_function_takes_positional', [], ['x', 7]);
        expect($result)->toBe('x7');
    });

    it('feeds internal functions positionally', function () {
        expect(call('str_repeat', [], ['x', 3]))->toBe('xxx');
    });

    it('hydrates models and injects dependencies in the same call', function () {
        $service = new stdClass;
        $service->name = 'svc';

        $result = call(
            'Attributes\Strictify\Tests\Integration\call_function_takes_model_and_dependency',
            ['user' => ['name' => 'Andre', 'age' => 30]],
            [
                'service' => $service,
            ],
        );
        expect($result)->toBe('Andre from svc');
    });

    it('applies the declared default when a dependency is missing', function () {
        $result = call('Attributes\Strictify\Tests\Integration\call_function_takes_optional', [], ['first' => 'x']);
        expect($result)->toBe('xdefault');
    });

    it('throws a CallException when a required dependency is missing', function () {
        call(
            'Attributes\Strictify\Tests\Integration\call_function_takes_two_dependencies',
            [],
            ['first' => new stdClass],
        );
    })->throws(
        CallException::class,
        'No value provided for parameter $second of Attributes\Strictify\Tests\Integration\call_function_takes_two_dependencies().',
    );

    it('passes the leftover positional dependencies to a variadic target', function () {
        $result = call('Attributes\Strictify\Tests\Integration\call_function_takes_variadic', [], ['a', 'b', 'c']);
        expect($result)->toBe(['a', 'b', 'c']);
    });

    it('honours a named dependency after an unfilled optional parameter', function () {
        $fn = fn (string $a, string $b = 'd', string $c = 'e'): string => $a.$b.$c;

        // No positional dependency is left for $b, so it keeps its default
        // and $c is passed by name
        expect(call($fn, [], ['A', 'c' => 'C']))->toBe('AdC');
    });

    it('treats a union-typed parameter as a dependency, not a model', function () {
        $fn = fn (string|int $value): string => is_string($value) ? 'str' : 'int';

        expect(call($fn, [], ['v']))->toBe('str');
        expect(call($fn, [], [7]))->toBe('int');
    });
});

describe('call function params and dependency resolution', function () {
    it('mixes a named params entry with a positional one', function () {
        $result = call(
            'Attributes\Strictify\Tests\Integration\call_function_takes_optional_id',
            ['user' => ['name' => 'Andre', 'age' => 30], 1 => 30],
            ['unused' => true],
        );
        expect($result)->toBe('Andre#30');
    });

    it('takes the raw data of a model from a named dependency', function () {
        $result = call(
            'Attributes\Strictify\Tests\Integration\call_function_takes_optional_id',
            [],
            ['unused' => true, 'user' => ['name' => 'Andre', 'age' => 30]],
        );
        expect($result)->toBe('Andre');
    });

    it('calls a closure dependency tagged with #[Depends] and injects the result', function () {
        $result = call(
            'Attributes\Strictify\Tests\Integration\call_function_takes_optional_id',
            [['name' => 'Andre', 'age' => 30]],
            ['id' => #[Depends] static fn (): int => 20],
        );
        expect($result)->toBe('Andre#20');
    });

    it('treats a closure built from a #[Depends] function as a factory', function () {
        $result = call(
            'Attributes\Strictify\Tests\Integration\call_function_takes_optional_id',
            [['name' => 'Andre', 'age' => 30]],
            ['id' => call_function_depends_factory(...)],
        );
        expect($result)->toBe('Andre#20');
    });

    it('injects an untagged closure dependency as the value itself', function () {
        $factory = static fn (): int => 20;

        $result = call(
            'Attributes\Strictify\Tests\Integration\call_function_takes_closure',
            [],
            ['factory' => $factory],
        );
        expect($result)->toBe($factory);
    });

    it('injects a non-closure dependency value as it is', function () {
        $result = call(
            'Attributes\Strictify\Tests\Integration\call_function_takes_optional_id',
            [['name' => 'Andre', 'age' => 30]],
            ['id' => 7],
        );
        expect($result)->toBe('Andre#7');
    });

    it('reports the model type when a model parameter has no source', function () {
        try {
            call(
                'Attributes\Strictify\Tests\Integration\call_function_takes_optional_id',
                [],
                ['id' => 20],
            );
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe([
                'user' => ['Must be Attributes\Strictify\Tests\Integration\CallFunctionUser'],
            ]);
        }
    });
});

describe('call function ArrayAccess dependencies', function () {
    it('matches dependencies by parameter name on an ArrayObject', function () {
        $result = call(
            'Attributes\Strictify\Tests\Integration\call_function_takes_two_dependencies',
            [],
            new ArrayObject([
                'second' => service('two'),
                'first' => service('one'),
            ]),
        );
        expect($result)->toBe('one+two');
    });

    it('falls back to positional entries of an ArrayObject', function () {
        $result = call(
            'Attributes\Strictify\Tests\Integration\call_function_takes_positional',
            [],
            new ArrayObject(['x', 7]),
        );
        expect($result)->toBe('x7');
    });

    it('passes the leftover positional entries of an ArrayObject to a variadic target', function () {
        $result = call(
            'Attributes\Strictify\Tests\Integration\call_function_takes_variadic',
            [],
            new ArrayObject(['a', 'b', 'c']),
        );
        expect($result)->toBe(['a', 'b', 'c']);
    });

    it('constructs only the dependencies the call consumes', function () {
        $container = new CallFunctionLazyContainer;

        $result = call('Attributes\Strictify\Tests\Integration\call_function_takes_service', [], $container);
        expect($result)->toBe('service-logger');
        expect($container->constructed)->toBe(['logger']);
    });

    it('propagates a container exception', function () {
        $container = new class implements ArrayAccess {
            public function offsetExists(mixed $offset): bool
            {
                return true;
            }

            public function offsetGet(mixed $offset): mixed
            {
                throw new Error('container failure');
            }

            public function offsetSet(mixed $offset, mixed $value): void {}

            public function offsetUnset(mixed $offset): void {}
        };

        call('Attributes\Strictify\Tests\Integration\call_function_takes_service', [], $container);
    })->throws(Error::class, 'container failure');

    it('throws a TypeError when the dependencies are not an array or ArrayAccess', function ($dependencies) {
        call('Attributes\Strictify\Tests\Integration\call_function_takes_positional', [], $dependencies);
    })->with([
        42,
        new stdClass,
        'deps',
    ])->throws(TypeError::class);
});

describe('call function callable variants', function () {
    it('accepts a static method string', function () {
        $result = call(
            'Attributes\\Strictify\\Tests\\Integration\\CallFunctionGreeter::hello',
            ['user' => ['name' => 'Andre', 'age' => 30]],
        );
        expect($result)->toBe('static:Andre');
    });

    it('accepts an array callable', function () {
        $result = call([new CallFunctionGreeter, 'hi'], ['user' => ['name' => 'Andre', 'age' => 30]]);
        expect($result)->toBe('method:Andre');
    });

    it('accepts a first-class callable', function () {
        expect(call(str_repeat(...), [], ['x', 3]))->toBe('xxx');
    });

    it('accepts an invokable object', function () {
        expect(call(new CallFunctionInvokable, [], ['bob']))->toBe('yo bob');
    });

    it('throws a TypeError for an unknown function name', function () {
        call('Attributes\\Strictify\\Tests\\Integration\\does_not_exist', []);
    })->throws(TypeError::class);
});

describe('call function argument building', function () {
    it('hydrates each model parameter from its own params entry', function () {
        $result = call(
            'Attributes\\Strictify\\Tests\\Integration\\call_function_takes_two_models',
            [
                'user' => ['name' => 'Andre', 'age' => 30],
                'aliasUser' => ['user_name' => 'Gil'],
            ],
        );
        expect($result)->toBe('Andre/Gil');
    });

    it('hydrates a model parameter that is not the first one', function () {
        $service = new stdClass;
        $service->name = 'svc';

        $result = call(
            'Attributes\\Strictify\\Tests\\Integration\\call_function_dependency_then_model',
            ['user' => ['name' => 'Andre', 'age' => 30]],
            ['service' => $service],
        );
        expect($result)->toBe('svc>Andre');
    });

    it('propagates an exception thrown by the callable', function () {
        call('Attributes\\Strictify\\Tests\\Integration\\call_function_throws', []);
    })->throws(Error::class, 'callable failure');

    it('names the parameter of an internal function that misses a required argument', function () {
        call('str_repeat', [], ['x']);
    })->throws(CallException::class, 'No value provided for parameter $times of str_repeat().');
});

describe('call function sensitive parameters', function () {
    it('passes the real value to a #[SensitiveParameter] parameter', function () {
        $secret = str_repeat('s', 8);

        $result = call(
            'Attributes\\Strictify\\Tests\\Integration\\call_function_sensitive_echo',
            [],
            ['user' => 'andre', 'password' => $secret],
        );

        expect($result)->toBe('andre:8');
    });

    it('redacts #[SensitiveParameter] arguments in traces of callables invoked via call()', function () {
        $secret = str_repeat('s', 8);
        SensitiveCallRecorder::$backtrace = null;

        try {
            call(
                'Attributes\\Strictify\\Tests\\Integration\\call_function_sensitive_throws',
                [],
                ['user' => 'andre', 'password' => $secret],
            );
            expect(false)->toBeTrue('Error expected');
        } catch (Error $e) {
            expect($e->getMessage())->toBe('sensitive failure');

            // Backtrace captured inside the callable: the sensitive arg is
            // replaced by SensitiveParameterValue, the other arg is intact
            $args = SensitiveCallRecorder::$backtrace[0]['args'];
            expect($args[0])->toBe('andre');
            expect($args[1])->toBeInstanceOf(\SensitiveParameterValue::class);

            // The exception trace must not leak the secret either
            expect($e->getTraceAsString())->not->toContain($secret);
        }
    });

    it('reports a missing sensitive dependency positionally, without the parameter name', function () {
        try {
            call(
                'Attributes\\Strictify\\Tests\\Integration\\call_function_sensitive_required',
                [],
                ['user' => 'andre'],
            );
            expect(false)->toBeTrue('CallException expected');
        } catch (CallException $e) {
            expect($e->getMessage())->toBe(
                'No value provided for parameter 2 of Attributes\\Strictify\\Tests\\Integration\\call_function_sensitive_required().',
            );
            expect($e->getMessage())->not->toContain('password');
        }
    });

    it('still names non-sensitive parameters in the missing-dependency error', function () {
        call(
            'Attributes\\Strictify\\Tests\\Integration\\call_function_takes_two_dependencies',
            [],
            ['first' => new stdClass],
        );
    })->throws(
        CallException::class,
        'No value provided for parameter $second of Attributes\\Strictify\\Tests\\Integration\\call_function_takes_two_dependencies().',
    );
});

function call_function_sensitive_echo(string $user, #[\SensitiveParameter] string $password): string
{
    return $user.':'.strlen($password);
}

class SensitiveCallRecorder
{
    public static ?array $backtrace = null;
}

function call_function_sensitive_throws(string $user, #[\SensitiveParameter] string $password): void
{
    SensitiveCallRecorder::$backtrace = debug_backtrace();

    throw new Error('sensitive failure');
}

function call_function_sensitive_required(string $user, #[\SensitiveParameter] string $password): string
{
    return $user;
}

function service(string $name): stdClass
{
    $service = new stdClass;
    $service->name = $name;

    return $service;
}
