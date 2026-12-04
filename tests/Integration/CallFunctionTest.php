<?php

declare(strict_types=1);

namespace Attributes\Strictify\Tests\Integration;

use ArrayAccess;
use ArrayObject;
use Attributes\Strictify\BaseModel;
use Attributes\Strictify\Exceptions\CallException;
use Attributes\Strictify\Exceptions\ValidationException;
use Attributes\Strictify\Fields\Alias;
use Attributes\Strictify\Fields\Sequence;
use Attributes\Strictify\ModelConfigs;
use Attributes\Strictify\Type;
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

function call_function_takes_variadic(string ...$values): array
{
    return $values;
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

function call_function_dependency_then_model(stdClass $service, CallFunctionUser $user): string
{
    return $service->name.'>'.$user->name;
}

function call_function_throws(): string
{
    throw new Error('callable failure');
}

describe('call function model hydration', function () {
    it('hydrates a model parameter from the params array', function () {
        $result = call('Attributes\Strictify\Tests\Integration\call_function_takes_model', [
            'name' => 'Andre',
            'age' => 30,
        ]);
        expect($result)->toBe('Andre');
    });

    it('accepts a closure as the callable', function () {
        $result = call(fn (CallFunctionUser $user): string => $user->name, ['name' => 'Andre', 'age' => 30]);
        expect($result)->toBe('Andre');
    });

    it('returns the callable return value', function () {
        $rawData = ['name' => 'Andre', 'age' => 30];
        expect(call('Attributes\Strictify\Tests\Integration\call_function_returns_model', $rawData))
            ->toEqual(validate(
                $rawData,
                new CallFunctionUser,
            ));
    });

    it('coerces scalars in loose mode like validate', function () {
        $result = call('Attributes\Strictify\Tests\Integration\call_function_takes_loose_user', ['age' => '30']);
        expect($result)->toBe(30);
    });

    it('is strict by default like validate', function () {
        call('Attributes\Strictify\Tests\Integration\call_function_takes_strict_user', ['age' => '30']);
    })->throws(ValidationException::class);

    it('reports field errors through ValidationException like validate', function () {
        try {
            call('Attributes\Strictify\Tests\Integration\call_function_takes_strict_user', ['age' => '30']);
            expect(false)->toBeTrue();
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe([
                'age' => ['Must be integer'],
            ]);
        }
    });

    it('resolves the Alias attribute like validate', function () {
        $result = call('Attributes\Strictify\Tests\Integration\call_function_takes_alias_user', [
            'user_name' => 'Andre',
        ]);
        expect($result)->toBe('Andre');
    });

    it('validates array type hints like validate', function () {
        $result = call('Attributes\Strictify\Tests\Integration\call_function_takes_tags_user', ['tags' => ['a', 'b']]);
        expect($result)->toBe(['a', 'b']);

        try {
            call('Attributes\Strictify\Tests\Integration\call_function_takes_tags_user', ['tags' => ['a', 1]]);
            expect(false)->toBeTrue();
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe([
                'tags.1' => ['Must be string'],
            ]);
        }
    });

    it('runs the model hooks like validate', function () {
        $result = call('Attributes\Strictify\Tests\Integration\call_function_takes_hooks_user', ['name' => 'ignored']);
        expect($result)->toBe('hooked-validated');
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
            ['name' => 'Andre', 'age' => 30],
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

    it('stops consuming positional dependencies at the first unfilled optional parameter', function () {
        $fn = function (string $a, string $b = 'd', string $c = 'e'): string {
            return $a.$b.$c;
        };

        // 'c' would match by name, but the run stops at $b: no positional
        // dependency is left and $b is optional
        expect(call($fn, [], ['A', 'c' => 'C']))->toBe('Ade');
    });

    it('treats a union-typed parameter as a dependency, not a model', function () {
        $fn = function (string|int $value): string {
            return is_string($value) ? 'str' : 'int';
        };

        expect(call($fn, [], ['v']))->toBe('str');
        expect(call($fn, [], [7]))->toBe('int');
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
            ['name' => 'Andre', 'age' => 30],
        );
        expect($result)->toBe('static:Andre');
    });

    it('accepts an array callable', function () {
        $result = call([new CallFunctionGreeter, 'hi'], ['name' => 'Andre', 'age' => 30]);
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
    it('hydrates multiple model parameters from the same params array', function () {
        $result = call(
            'Attributes\\Strictify\\Tests\\Integration\\call_function_takes_two_models',
            ['name' => 'Andre', 'age' => 30, 'user_name' => 'Gil'],
        );
        expect($result)->toBe('Andre/Gil');
    });

    it('hydrates a model parameter that is not the first one', function () {
        $service = new stdClass;
        $service->name = 'svc';

        $result = call(
            'Attributes\\Strictify\\Tests\\Integration\\call_function_dependency_then_model',
            ['name' => 'Andre', 'age' => 30],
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
