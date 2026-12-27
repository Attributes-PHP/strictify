<?php

declare(strict_types=1);

namespace Attributes\Strictify\Tests\Integration;

use ArrayObject;
use Attributes\Strictify\BaseModel;
use Attributes\Strictify\Container;
use Attributes\Strictify\Depends;
use Attributes\Strictify\ErrorTranslator;
use Attributes\Strictify\Exceptions\CallException;
use Attributes\Strictify\Exceptions\InvalidBaseModelException;
use Attributes\Strictify\Exceptions\ValidationException;
use Attributes\Strictify\Fields\Alias;
use Attributes\Strictify\Fields\Sensitive;
use Attributes\Strictify\Fields\Sequence;
use Attributes\Strictify\ModelConfigs;
use Attributes\Strictify\Tests\Models\LazyHydrationModel;
use Attributes\Strictify\Type;
use Closure;
use Error;
use ReflectionFunction;
use ReflectionParameter;
use ReflectionProperty;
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

class CallFunctionLazyContainer extends Container
{
    public array $constructed = [];

    public function get(string|int $id, ReflectionParameter|ReflectionProperty $reflection): mixed
    {
        $this->constructed[] = $id;

        $service = new stdClass;
        $service->name = "service-{$id}";

        return $service;
    }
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

/*
 * CallFunctionMissing and CallFunctionMissingUnion are deliberately never
 * declared: a type hint naming a class that does not exist can never be
 * satisfied, so call() reports it.
 */
function call_function_depends_factory(): int
{
    return 20;
}

function call_function_named(CallFunctionUser $user): string
{
    return $user->name;
}

function call_function_named_missing(CallFunctionMissing $notFound): string
{
    return 'unreachable';
}

describe('call function model hydration', function () {
    it('hydrates a model parameter from a positional params entry', function () {
        $result = call(fn (CallFunctionUser $user): string => $user->name, [
            ['name' => 'Andre', 'age' => 30],
        ]);
        expect($result)->toBe('Andre');
    });

    it('hydrates a model parameter from a params entry named after it', function () {
        $result = call(fn (CallFunctionUser $user): string => $user->name, [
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

    it('returns the callable return value', function () {
        $rawData = ['name' => 'Andre', 'age' => 30];
        expect(call(fn (CallFunctionUser $user): CallFunctionUser => $user, ['user' => $rawData]))
            ->toEqual(validate(
                $rawData,
                new CallFunctionUser,
            ));
    });

    it('coerces scalars in loose mode like validate', function () {
        $result = call(fn (CallFunctionLooseUser $user): int => $user->age, ['user' => [
            'age' => '30',
        ]]);
        expect($result)->toBe(30);
    });

    it('is strict by default like validate', function () {
        call(fn (CallFunctionStrictUser $user): int => $user->age, ['user' => ['age' => '30']]);
    })->throws(ValidationException::class);

    it('reports field errors through ValidationException like validate', function () {
        try {
            call(fn (CallFunctionStrictUser $user): int => $user->age, ['user' => ['age' => '30']]);
            expect(false)->toBeTrue();
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe([
                'user.age' => ['Must be integer'],
            ]);
        }
    });

    it('resolves the Alias attribute like validate', function () {
        $result = call(fn (CallFunctionAliasUser $user): string => $user->name, [
            'user' => ['user_name' => 'Andre'],
        ]);
        expect($result)->toBe('Andre');
    });

    it('validates array type hints like validate', function () {
        $result = call(fn (CallFunctionTagsUser $user): array => $user->tags, [
            'user' => ['tags' => ['a', 'b']],
        ]);
        expect($result)->toBe(['a', 'b']);

        try {
            call(fn (CallFunctionTagsUser $user): array => $user->tags, [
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
        $result = call(fn (CallFunctionHooksUser $user): string => $user->name, ['user' => [
            'name' => 'ignored',
        ]]);
        expect($result)->toBe('hooked-validated');
    });

    it('reports a positional params entry that is neither an array nor a model', function () {
        try {
            call(fn (CallFunctionUser $user): string => $user->name, [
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
        $result = call(
            fn (#[Alias('form')] CallFunctionUser $contactUsData): string => $contactUsData->name,
            [
                'form' => ['name' => 'Andre', 'age' => 30],
            ],
        );
        expect($result)->toBe('Andre');
    });

    it('reports model errors under the alias path', function () {
        try {
            call(
                fn (#[Alias('form')] CallFunctionUser $contactUsData): string => $contactUsData->name,
                [
                    'form' => ['name' => 'Andre', 'age' => 'old'],
                ],
            );
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe([
                'form.age' => ['Must be integer'],
            ]);
        }
    });

    it('reports a model parameter with no source under its alias', function () {
        try {
            call(fn (#[Alias('form')] CallFunctionUser $contactUsData): string => $contactUsData->name, []);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe([
                'form' => ['Must be Attributes\Strictify\Tests\Integration\CallFunctionUser'],
            ]);
        }
    });

    it('takes a dependency from the params entry its Alias names', function () {
        $result = call(
            fn (#[Alias('logger')] stdClass $service): string => $service->name,
            ['logger' => service('aliased')],
        );
        expect($result)->toBe('aliased');
    });

    it('composes the dot path of a nested model under the alias', function () {
        try {
            call(
                fn (#[Alias('payload')] CallFunctionNestedUser $data): string => $data->user->name,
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
        call(
            fn (#[Alias('')] string $value): string => $value,
            ['value' => 'x'],
        );
    })->throws(
        InvalidBaseModelException::class,
        'The #[Alias] name of parameter $value of',
    );

    it('rejects an alias name that is not a string', function () {
        call(
            fn (#[Alias(7)] string $value): string => $value,
            ['value' => 'x'],
        );
    })->throws(
        InvalidBaseModelException::class,
        'The #[Alias] name of parameter $value of',
    );
});

describe('call function type hints', function () {
    it('reports a type-hint class that does not exist', function () {
        $fn = fn (CallFunctionMissing $notFound): string => 'unreachable';
        $name = (new ReflectionFunction($fn))->getName();

        try {
            call($fn, [
                'notFound' => ['x' => 1],
            ]);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe([
                'notFound' => [
                    'The type hint class Attributes\Strictify\Tests\Integration\CallFunctionMissing of parameter $notFound of '
                        .$name
                        .'() does not exist.',
                ],
            ]);
        }
    });

    it('reports a type-hint class that does not exist with no params at all', function () {
        $fn = fn (CallFunctionMissing $notFound): string => 'unreachable';
        $name = (new ReflectionFunction($fn))->getName();

        try {
            call($fn, []);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe([
                'notFound' => [
                    'The type hint class Attributes\Strictify\Tests\Integration\CallFunctionMissing of parameter $notFound of '
                        .$name
                        .'() does not exist.',
                ],
            ]);
        }
    });

    it('keeps a sensitive parameter out of the missing class error', function () {
        $fn = fn (#[\SensitiveParameter] CallFunctionMissing $notFound): string => 'unreachable';
        $name = (new ReflectionFunction($fn))->getName();

        try {
            call($fn, []);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe([
                'notFound' => [
                    'The type hint class Attributes\Strictify\Tests\Integration\CallFunctionMissing of parameter 1 of '
                        .$name
                        .'() does not exist.',
                ],
            ]);
        }
    });

    it('hydrates a model class the run has not loaded yet', function () {
        expect(class_exists(LazyHydrationModel::class, false))->toBeFalse();

        $result = call(fn (LazyHydrationModel $user): string => $user->name, [
            'user' => ['name' => 'Andre'],
        ]);
        expect($result)->toBe('Andre');
    });

    it('keeps null legal for a nullable hint to a class that does not exist', function () {
        $fn = fn (?CallFunctionMissing $value = null): string => $value === null ? 'null' : 'set';

        expect(call($fn, ['value' => null]))->toBe('null');
    });

    it('reports a nullable hint to a class that does not exist once a value is supplied', function () {
        $fn = fn (?CallFunctionMissing $value = null): string => $value === null ? 'null' : 'set';
        $name = (new ReflectionFunction($fn))->getName();

        try {
            call($fn, ['value' => [
                'x' => 1,
            ]]);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe([
                'value' => [
                    'The type hint class Attributes\Strictify\Tests\Integration\CallFunctionMissing of parameter $value of '
                        .$name
                        .'() does not exist.',
                ],
            ]);
        }
    });

    it('reports every class of a union hint that does not exist', function () {
        $fn = fn (CallFunctionMissing|CallFunctionMissingUnion $notFound): string => 'unreachable';
        $name = (new ReflectionFunction($fn))->getName();

        try {
            call($fn, [['x' => 1]]);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            $messages = $e->getErrors()['notFound'];
            sort($messages);

            expect($messages)->toBe([
                'The type hint class Attributes\Strictify\Tests\Integration\CallFunctionMissing of parameter $notFound of '
                    .$name
                    .'() does not exist.',
                'The type hint class Attributes\Strictify\Tests\Integration\CallFunctionMissingUnion of parameter $notFound of '
                    .$name
                    .'() does not exist.',
            ]);
        }
    });

    it('reports every class of an intersection hint that does not exist', function () {
        $fn = fn (CallFunctionMissing&CallFunctionMissingUnion $notFound): string => 'unreachable';
        $name = (new ReflectionFunction($fn))->getName();

        try {
            call($fn, [['x' => 1]]);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            $messages = $e->getErrors()['notFound'];
            sort($messages);

            expect($messages)->toBe([
                'The type hint class Attributes\Strictify\Tests\Integration\CallFunctionMissing of parameter $notFound of '
                    .$name
                    .'() does not exist.',
                'The type hint class Attributes\Strictify\Tests\Integration\CallFunctionMissingUnion of parameter $notFound of '
                    .$name
                    .'() does not exist.',
            ]);
        }
    });

    it('reports every class of a DNF hint that does not exist', function () {
        $fn = fn ((CallFunctionMissing&CallFunctionMissingUnion)|null $notFound): string => 'unreachable';
        $name = (new ReflectionFunction($fn))->getName();

        try {
            call($fn, [['x' => 1]]);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            $messages = $e->getErrors()['notFound'];
            sort($messages);

            expect($messages)->toBe([
                'The type hint class Attributes\Strictify\Tests\Integration\CallFunctionMissing of parameter $notFound of '
                    .$name
                    .'() does not exist.',
                'The type hint class Attributes\Strictify\Tests\Integration\CallFunctionMissingUnion of parameter $notFound of '
                    .$name
                    .'() does not exist.',
            ]);
        }
    });

    it('hydrates the only model arm of a union hint', function () {
        $result = call(fn (CallFunctionUser|CallFunctionMissingUnion $value): string => $value->name, [
            ['name' => 'Andre', 'age' => 30],
        ]);

        expect($result)->toBe('Andre');
    });

    it('passes a value of another arm of a union hint through', function () {
        $fn = fn (CallFunctionUser|int $value): string => is_int($value) ? 'int:'.$value : $value->name;

        expect(call($fn, ['value' => 7]))->toBe('int:7');
    });

    it('keeps a missing class arm harmless when another arm accepts the value', function () {
        $fn = fn (CallFunctionMissing|int $value): string => is_int($value) ? 'int:'.$value : 'set';

        expect(call($fn, ['value' => 5]))->toBe('int:5');
    });

    it('keeps missing class arms harmless when a builtin arm of the union accepts the value', function () {
        $fn = fn (CallFunctionMissing|CallFunctionMissingUnion|int $value): string => is_int($value)
            ? 'int:'.$value
            : 'set';

        expect(call($fn, ['value' => 5]))->toBe('int:5');
    });
});

describe('call function dependencies', function () {
    it('matches dependencies by parameter name', function () {
        $first = new stdClass;
        $first->name = 'one';
        $second = new stdClass;
        $second->name = 'two';

        $result = call(
            fn (stdClass $first, stdClass $second): string => $first->name.'+'.$second->name,
            [],
            [
                'second' => $second,
                'first' => $first,
            ],
        );
        expect($result)->toBe('one+two');
    });

    it('falls back to positional dependencies in order', function () {
        $fn = fn (string $first, int $second): string => $first.$second;

        expect(call($fn, [], ['x', 7]))->toBe('x7');
    });

    it('feeds internal functions positionally', function () {
        expect(call('str_repeat', [], ['x', 3]))->toBe('xxx');
    });

    it('hydrates models and injects dependencies in the same call', function () {
        $service = new stdClass;
        $service->name = 'svc';

        $result = call(
            fn (CallFunctionUser $user, stdClass $service): string => $user->name.' from '.$service->name,
            ['user' => ['name' => 'Andre', 'age' => 30]],
            [
                'service' => $service,
            ],
        );
        expect($result)->toBe('Andre from svc');
    });

    it('applies the declared default when a dependency is missing', function () {
        $fn = fn (string $first, string $second = 'default'): string => $first.$second;

        expect(call($fn, [], ['first' => 'x']))->toBe('xdefault');
    });

    it('reports a required dependency missing from the call as a field error', function () {
        try {
            call(
                fn (stdClass $first, stdClass $second): string => $first->name.'+'.$second->name,
                [],
                ['first' => new stdClass],
            );
            expect(false)->toBeTrue('ValidationException expected');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['second' => ['Field is required']]);
        }
    });

    it('reports a missing parameter of a closure as a field error', function () {
        try {
            call(fn (int $id) => $id, []);
            expect(false)->toBeTrue('ValidationException expected');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['id' => ['Field is required']]);
        }
    });

    it('translates the required error of a missing parameter through the catalogue', function () {
        // @mago-ignore lint:prefer-arrow-function
        ErrorTranslator::set(function (?string $key, string $message): ?string {
            return $key === 'required' ? 'O campo é obrigatório' : null;
        });

        try {
            call(fn (int $id) => $id, []);
            expect(false)->toBeTrue('ValidationException expected');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['id' => ['O campo é obrigatório']]);
        } finally {
            ErrorTranslator::set(fn (?string $key, string $message): ?string => null);
        }
    });

    it('passes the leftover positional dependencies to a variadic target', function () {
        $fn = fn (string ...$values): array => $values;

        expect(call($fn, [], ['a', 'b', 'c']))->toBe(['a', 'b', 'c']);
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
            fn (CallFunctionUser $user, int $id = 0): string => $id > 0 ? $user->name.'#'.$id : $user->name,
            ['user' => ['name' => 'Andre', 'age' => 30], 1 => 30],
            ['unused' => true],
        );
        expect($result)->toBe('Andre#30');
    });

    it('takes the raw data of a model from a named dependency', function () {
        $result = call(
            fn (CallFunctionUser $user, int $id = 0): string => $id > 0 ? $user->name.'#'.$id : $user->name,
            [],
            ['unused' => true, 'user' => ['name' => 'Andre', 'age' => 30]],
        );
        expect($result)->toBe('Andre');
    });

    it('builds the callable definition of a marked parameter', function () {
        $result = call(
            fn (CallFunctionUser $user, #[Depends] int $id = 0): string => $id > 0 ? $user->name.'#'.$id : $user->name,
            [['name' => 'Andre', 'age' => 30]],
            ['id' => static fn (): int => 20],
        );
        expect($result)->toBe('Andre#20');
    });

    it('builds a first-class callable definition of a marked parameter', function () {
        $result = call(
            fn (CallFunctionUser $user, #[Depends] int $id = 0): string => $id > 0 ? $user->name.'#'.$id : $user->name,
            [['name' => 'Andre', 'age' => 30]],
            ['id' => call_function_depends_factory(...)],
        );
        expect($result)->toBe('Andre#20');
    });

    it('injects an untagged closure dependency as the value itself', function () {
        $factory = static fn (): int => 20;

        $result = call(
            fn (Closure $factory): Closure => $factory,
            [],
            ['factory' => $factory],
        );
        expect($result)->toBe($factory);
    });

    it('injects a non-closure dependency value as it is', function () {
        $result = call(
            fn (CallFunctionUser $user, int $id = 0): string => $id > 0 ? $user->name.'#'.$id : $user->name,
            [['name' => 'Andre', 'age' => 30]],
            ['id' => 7],
        );
        expect($result)->toBe('Andre#7');
    });

    it('reports the model type when a model parameter has no source', function () {
        try {
            call(
                fn (CallFunctionUser $user, int $id = 0): string => $id > 0 ? $user->name.'#'.$id : $user->name,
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

describe('call function Container dependencies', function () {
    it('matches dependencies by parameter name on a Container', function () {
        $result = call(
            fn (stdClass $first, stdClass $second): string => $first->name.'+'.$second->name,
            [],
            new Container([
                'second' => service('two'),
                'first' => service('one'),
            ]),
        );
        expect($result)->toBe('one+two');
    });

    it('falls back to positional entries of a Container', function () {
        $result = call(
            fn (string $first, int $second): string => $first.$second,
            [],
            new Container(['x', 7]),
        );
        expect($result)->toBe('x7');
    });

    it('passes the leftover positional entries of a Container to a variadic target', function () {
        $result = call(
            fn (string ...$values): array => $values,
            [],
            new Container(['a', 'b', 'c']),
        );
        expect($result)->toBe(['a', 'b', 'c']);
    });

    it('constructs only the dependencies the call consumes', function () {
        $container = new CallFunctionLazyContainer(['logger' => service('logger'), 'db' => service('db')]);

        $result = call(fn (stdClass $logger): string => $logger->name, [], $container);
        expect($result)->toBe('service-logger');
        expect($container->constructed)->toBe(['logger']);
    });

    it('propagates a container exception', function () {
        $container = new class extends Container {
            public function has(string|int $id, ReflectionParameter|ReflectionProperty $reflection): bool
            {
                return true;
            }

            public function get(string|int $id, ReflectionParameter|ReflectionProperty $reflection): mixed
            {
                throw new Error('container failure');
            }
        };

        call(fn (stdClass $logger): string => $logger->name, [], $container);
    })->throws(Error::class, 'container failure');

    it('throws a TypeError when the dependencies are not an array or Container', function ($dependencies) {
        call(fn (string $first, int $second): string => $first.$second, [], $dependencies);
    })->with([
        42,
        new stdClass,
        'deps',
        new ArrayObject([]),
    ])->throws(TypeError::class);
});

describe('call function callable variants', function () {
    it('accepts a function name string', function () {
        $result = call(
            'Attributes\\Strictify\\Tests\\Integration\\call_function_named',
            ['user' => ['name' => 'Andre', 'age' => 30]],
        );
        expect($result)->toBe('Andre');
    });

    it('names a non-anonymous callable in its errors', function () {
        try {
            call('Attributes\\Strictify\\Tests\\Integration\\call_function_named_missing', [
                'notFound' => ['x' => 1],
            ]);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe([
                'notFound' => [
                    'The type hint class Attributes\Strictify\Tests\Integration\CallFunctionMissing of parameter $notFound of Attributes\Strictify\Tests\Integration\call_function_named_missing() does not exist.',
                ],
            ]);
        }
    });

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
            fn (CallFunctionUser $user, CallFunctionAliasUser $aliasUser): string => $user->name.'/'.$aliasUser->name,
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
            fn (stdClass $service, CallFunctionUser $user): string => $service->name.'>'.$user->name,
            ['user' => ['name' => 'Andre', 'age' => 30]],
            ['service' => $service],
        );
        expect($result)->toBe('svc>Andre');
    });

    it('propagates an exception thrown by the callable', function () {
        call(fn (): string => throw new Error('callable failure'), []);
    })->throws(Error::class, 'callable failure');

    it('reports a missing argument of an internal function under the parameter name', function () {
        try {
            call('str_repeat', [], ['x']);
            expect(false)->toBeTrue('ValidationException expected');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['times' => ['Field is required']]);
        }
    });
});

describe('call function sensitive parameters', function () {
    it('passes the real value to a #[SensitiveParameter] parameter', function () {
        $secret = str_repeat('s', 8);

        $result = call(
            fn (string $user, #[\SensitiveParameter] string $password): string => $user.':'.strlen($password),
            [],
            ['user' => 'andre', 'password' => $secret],
        );

        expect($result)->toBe('andre:8');
    });

    it('redacts #[SensitiveParameter] arguments in traces of callables invoked via call()', function () {
        $secret = str_repeat('s', 8);
        $trace = null;

        try {
            call(
                function (string $user, #[\SensitiveParameter] string $password) use (&$trace): void {
                    $trace = debug_backtrace();

                    throw new Error('sensitive failure');
                },
                [],
                ['user' => 'andre', 'password' => $secret],
            );
            expect(false)->toBeTrue('Error expected');
        } catch (Error $e) {
            expect($e->getMessage())->toBe('sensitive failure');

            // Backtrace captured inside the callable: the sensitive arg is
            // replaced by SensitiveParameterValue, the other arg is intact
            $args = $trace[0]['args'];
            expect($args[0])->toBe('andre');
            expect($args[1])->toBeInstanceOf(\SensitiveParameterValue::class);

            // The exception trace must not leak the secret either
            expect($e->getTraceAsString())->not->toContain($secret);
        }
    });

    it('reports a missing sensitive dependency positionally, without the parameter name', function () {
        $fn = fn (string $user, #[\SensitiveParameter] string $password): string => $user;
        $name = (new ReflectionFunction($fn))->getName();

        try {
            call($fn, [], ['user' => 'andre']);
            expect(false)->toBeTrue('CallException expected');
        } catch (CallException $e) {
            expect($e->getMessage())->toBe(
                'No value provided for parameter 2 of '.$name.'().',
            );
            expect($e->getMessage())->not->toContain('password');
        }
    });

    it('reports a missing #[Sensitive] dependency positionally too', function () {
        // @mago-ignore lint:sensitive-parameter
        $fn = fn (string $user, #[Sensitive] string $password): string => $user;
        $name = (new ReflectionFunction($fn))->getName();

        try {
            call($fn, [], ['user' => 'andre']);
            expect(false)->toBeTrue('CallException expected');
        } catch (CallException $e) {
            expect($e->getMessage())->toBe(
                'No value provided for parameter 2 of '.$name.'().',
            );
            expect($e->getMessage())->not->toContain('password');
        }
    });

    it('reports a missing non-sensitive dependency under the parameter name', function () {
        try {
            call(
                fn (stdClass $first, stdClass $second): string => $first->name.'+'.$second->name,
                [],
                ['first' => new stdClass],
            );
            expect(false)->toBeTrue('ValidationException expected');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['second' => ['Field is required']]);
        }
    });
});

function service(string $name): stdClass
{
    $service = new stdClass;
    $service->name = $name;

    return $service;
}
