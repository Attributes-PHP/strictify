<?php

declare(strict_types=1);

namespace Attributes\Strictify\Tests\Integration;

use Attributes\Strictify\BaseModel;
use Attributes\Strictify\CallConfigs;
use Attributes\Strictify\Container;
use Attributes\Strictify\Depends;
use Attributes\Strictify\Exceptions\InvalidBaseModelException;
use Attributes\Strictify\Exceptions\InvalidDependencyException;
use Attributes\Strictify\Exceptions\MaxDepthException;
use Attributes\Strictify\Exceptions\ValidationException;
use Attributes\Strictify\Fields\Alias;
use Attributes\Strictify\ModelConfigs;
use Closure;
use ReflectionFunction;
use ReflectionParameter;
use ReflectionProperty;

use function Attributes\Strictify\call;

it('marks a parameter and a property, and the useCache flag is readable', function () {
    $parameter = (new ReflectionFunction(fn (#[Depends(useCache: true)] int $value) => $value))->getParameters()[0];
    $property = (new ReflectionProperty(DependsMarkedModel::class, 'service'))->getAttributes(Depends::class);

    expect($parameter->getAttributes(Depends::class))->toHaveCount(1);
    expect($property)->toHaveCount(1);

    expect($parameter->getAttributes(Depends::class)[0]->newInstance()->useCache)->toBeTrue();
    expect($property[0]->newInstance()->useCache)->toBeFalse();
});

it('builds the definition of a marked parameter', function () {
    expect(call(fn (#[Depends] string $value): string => $value, [], ['value' => fn (): string => 'built']))->toBe(
        'built',
    );
});

it('builds the definition behind a parameter of a named function', function () {
    $target = __NAMESPACE__.'\\depends_named_target';

    expect(call($target, [], ['value' => fn (): string => 'built']))->toBe('named:built');
});

it('builds the definition behind a parameter of a method', function () {
    expect(call([new DependsTargets, 'marked'], [], ['value' => fn (): string => 'built']))->toBe('method:built');
});

it('builds the definition behind a parameter of a static method', function () {
    $target = DependsTargets::class.'::markedStatic';

    expect(call($target, [], ['value' => fn (): string => 'built']))->toBe('static:built');
});

it('injects the definition of an unmarked parameter as it is', function () {
    $factory = fn (): string => 'built';

    expect(call(fn (Closure $value): Closure => $value, [], ['value' => $factory]))->toBe($factory);
});

it('fails when a marked parameter holds a value it cannot build', function () {
    expect(fn () => call(fn (#[Depends] string $value): string => $value, [], ['value' => 'raw']))
        ->toThrow(InvalidDependencyException::class, 'needs a callable factory for "value", string given');
});

it('accepts a built value of the declared type', function () {
    expect(call(fn (#[Depends] int $value): int => $value, [], ['value' => fn (): int => 42]))->toBe(42);
});

it('checks the built value against the parameter type', function () {
    try {
        call(fn (#[Depends] int $value): int => $value, [], ['value' => fn (): string => 'oops']);
        expect(false)->toBeTrue();
    } catch (ValidationException $e) {
        expect($e->getErrors())->toBe(['value' => ['Must be integer']]);
    }
});

it('coerces a built value in loose mode', function () {
    $target = #[CallConfigs(strict: false)] fn (#[Depends] int $value): int => $value;

    expect(call($target, [], ['value' => fn (): string => '42']))->toBe(42);
});

it('still rejects a built value no arm can take in loose mode', function () {
    $target = #[CallConfigs(strict: false)] fn (#[Depends] int $value): int => $value;

    try {
        call($target, [], ['value' => fn (): string => 'oops']);
        expect(false)->toBeTrue();
    } catch (ValidationException $e) {
        expect($e->getErrors())->toBe(['value' => ['Must be integer']]);
    }
});

it('fails when a marked property holds a value it cannot build', function () {
    $container = new Container(['service' => 'raw']);

    expect(fn () => call(fn (DependsMarkedModel $model): DependsMarkedModel => $model, [['name' => 'x']], $container))
        ->toThrow(InvalidDependencyException::class, 'needs a callable factory for "service", string given');
});

it('checks a built property value against the property type', function () {
    $container = new Container(['service' => fn (): object => new \stdClass]);

    try {
        call(fn (DependsMarkedModel $model): DependsMarkedModel => $model, [['name' => 'x']], $container);
        expect(false)->toBeTrue();
    } catch (ValidationException $e) {
        expect($e->getErrors())->toBe(['model.service' => ['Must be '.DependsService::class]]);
    }
});

it('coerces the arms of a built value in a loose model', function () {
    $definitions = [
        'count' => fn (): string => '42',
        'enabled' => fn (): string => '1',
        'label' => fn (): int => 7,
        'ratio' => fn (): string => '1.5',
    ];

    $model = call(fn (DependsLooseModel $model): DependsLooseModel => $model, [['name' => 'x']], $definitions);

    expect([$model->count, $model->enabled, $model->label, $model->ratio])->toBe([42, true, '7', 1.5]);
});

it('builds the marked property the payload leaves out', function () {
    $container = new Container(['service' => fn (): DependsService => new DependsService(7)]);

    $model = call(fn (DependsMarkedModel $model): DependsMarkedModel => $model, [['name' => 'x']], $container);

    expect($model->service->value)->toBe(7);
});

it('lets the payload win over a marked property', function () {
    $container = new Container(['service' => fn (): DependsService => new DependsService(7)]);
    $payload = ['name' => 'x', 'service' => new DependsService(99)];

    $model = call(fn (DependsMarkedModel $model): DependsMarkedModel => $model, [$payload], $container);

    expect($model->service->value)->toBe(99);
});

it('builds the marked property from a definitions array', function () {
    $definitions = ['service' => fn (): DependsService => new DependsService(3)];

    $model = call(fn (DependsMarkedModel $model): DependsMarkedModel => $model, [['name' => 'x']], $definitions);

    expect($model->service->value)->toBe(3);
});

it('keeps an unmarked property of a model out of the definitions array', function () {
    $definitions = ['service' => fn (): DependsService => new DependsService(3)];

    expect(fn () => call(fn (DependsPlainModel $model): DependsPlainModel => $model, [['name' => 'x']], $definitions))
        ->toThrow(ValidationException::class);
});

it('builds a cached property once per run', function () {
    $calls = 0;
    $factory = function () use (&$calls): DependsService {
        return new DependsService(++$calls);
    };

    $models = call(
        fn (DependsCachedModel $one, DependsCachedModel $two): array => [$one, $two],
        [['name' => 'a'], ['name' => 'b']],
        ['service' => $factory],
    );

    expect([$models[0]->service->value, $models[1]->service->value])->toBe([1, 1]);
});

it('leaves a marker on a property outside the schema alone', function () {
    $container = new Container(['service' => fn (): DependsService => new DependsService(3)]);

    $model = call(fn (DependsHiddenModel $model): DependsHiddenModel => $model, [['name' => 'x']], $container);
    $static = new ReflectionProperty(DependsHiddenModel::class, 'static');

    expect([...$model->hidden(), $static->isInitialized()])->toBe([false, false, false]);
});

it('builds a field shared by two marked parameters once with the flag', function () {
    $calls = 0;
    $factory = function () use (&$calls): int {
        return ++$calls;
    };

    $target = fn (#[Depends(useCache: true)] int $one, #[Depends(useCache: true)]
        #[Alias('one')] int $two): array => [$one, $two];

    expect(call($target, [], ['one' => $factory]))->toBe([1, 1]);
});

it('builds a field for every marked parameter without the flag', function () {
    $calls = 0;
    $factory = function () use (&$calls): int {
        return ++$calls;
    };

    $target = fn (#[Depends] int $one, #[Depends]
        #[Alias('one')] int $two): array => [$one, $two];

    expect(call($target, [], ['one' => $factory]))->toBe([1, 2]);
});

it('reuses the value an unmarked point of the field built', function () {
    $calls = 0;
    $factory = function () use (&$calls): int {
        return ++$calls;
    };

    $target = fn (#[Depends] int $one, #[Depends(useCache: true)]
        #[Alias('one')] int $two): array => [$one, $two];

    expect(call($target, [], ['one' => $factory]))->toBe([1, 1]);
});

it('builds again in a later run with another factory', function () {
    $builds = 0;
    $factory = function () use (&$builds): string {
        return 'v'.++$builds;
    };
    $another = function () use (&$builds): string {
        return 'v'.++$builds;
    };

    $target = fn (#[Depends] string $name, #[Depends(useCache: true)]
        #[Alias('name')] string $cached): string => "{$name}/{$cached}";

    expect(call($target, [], ['name' => $factory]))->toBe('v1/v1');
    expect(call($target, [], ['name' => $another]))->toBe('v2/v2');
});

it('keeps the cached field for one run', function () {
    $calls = 0;
    $factory = function () use (&$calls): int {
        return ++$calls;
    };

    $target = fn (#[Depends(useCache: true)] int $one, #[Depends(useCache: true)]
        #[Alias('one')] int $two): array => [$one, $two];

    expect(call($target, [], ['one' => $factory]))->toBe([1, 1]);
    expect(call($target, [], ['one' => $factory]))->toBe([2, 2]);
});

it('drops the cached fields on demand', function () {
    $calls = 0;
    $factory = function () use (&$calls): int {
        return ++$calls;
    };

    expect(call(fn (#[Depends(useCache: true)] int $value): int => $value, [], ['value' => $factory]))->toBe(1);

    Depends::cacheClear();

    expect(call(fn (#[Depends(useCache: true)] int $value): int => $value, [], ['value' => $factory]))->toBe(2);
});

it('hands the container definition over for the marked point to build', function () {
    $factory = fn (): DependsService => new DependsService(1);
    $container = new Container(['service' => $factory]);

    expect($container->get('service', new ReflectionParameter(fn (DependsService $service) => $service, 0)))->toBe(
        $factory,
    );
});

it('resolves the parameters of a factory as definitions of the same source', function () {
    $definitions = [
        'value' => fn (string $name): string => "hello {$name}",
        'name' => 'andre',
    ];

    expect(call(fn (#[Depends] string $value): string => $value, [], $definitions))->toBe('hello andre');
});

it('resolves a factory parameter through its #[Alias]', function () {
    $container = new Container([
        'db.read' => 'replica',
        'value' => fn (#[Alias('db.read')] string $db): string => $db,
    ]);

    expect(call(fn (#[Depends] string $value): string => $value, [], $container))->toBe('replica');
});

it('keeps the declared default of a factory parameter without a definition', function () {
    $definitions = ['value' => fn (string $db = 'fallback'): string => $db];

    expect(call(fn (#[Depends] string $value): string => $value, [], $definitions))->toBe('fallback');
});

it('rejects a factory parameter taken by reference', function () {
    $definitions = ['value' => fn (string &$db): string => $db];

    expect(fn () => call(fn (#[Depends] string $value): string => $value, [], $definitions))
        ->toThrow(InvalidBaseModelException::class, 'cannot take $db by reference');
});

it('builds a marked argument of a factory before calling it', function () {
    $definitions = [
        'value' => fn (#[Depends] string $inner): string => "[{$inner}]",
        'inner' => fn (): string => 'deep',
    ];

    expect(call(fn (#[Depends] string $value): string => $value, [], $definitions))->toBe('[deep]');
});

it('stops a cyclic chain of factories with MaxDepthException', function () {
    $definitions = ['value' => fn (#[Depends] string $value): string => $value];

    expect(fn () => call(fn (#[Depends] string $value): string => $value, [], $definitions, 4))
        ->toThrow(MaxDepthException::class, 'Maximum dependency nesting depth of 4 exceeded');
});

function depends_named_target(#[Depends] string $value): string
{
    return "named:{$value}";
}

final class DependsTargets
{
    public function marked(#[Depends] string $value): string
    {
        return "method:{$value}";
    }

    public static function markedStatic(#[Depends] string $value): string
    {
        return "static:{$value}";
    }
}

final class DependsService
{
    public function __construct(
        public int $value,
    ) {}
}

final class DependsMarkedModel extends BaseModel
{
    public string $name;

    #[Depends]
    public DependsService $service;
}

final class DependsPlainModel extends BaseModel
{
    public string $name;

    public DependsService $service;
}

#[ModelConfigs(strict: false)]
final class DependsLooseModel extends BaseModel
{
    public string $name;

    #[Depends]
    public int $count;

    #[Depends]
    public bool $enabled;

    #[Depends]
    public string $label;

    #[Depends]
    public float $ratio;
}

final class DependsCachedModel extends BaseModel
{
    public string $name;

    #[Depends(useCache: true)]
    public DependsService $service;
}

final class DependsHiddenModel extends BaseModel
{
    public string $name;

    #[Depends]
    private DependsService $service;

    #[Depends]
    protected DependsService $protected;

    #[Depends]
    public static DependsService $static;

    public function hidden(): array
    {
        return [
            (new ReflectionProperty($this, 'service'))->isInitialized($this),
            (new ReflectionProperty($this, 'protected'))->isInitialized($this),
        ];
    }
}
