<?php

declare(strict_types=1);

namespace Attributes\Strictify\Tests\Integration\Constraints;

use Attributes\Strictify\BaseModel;
use Attributes\Strictify\CallConfigs;
use Attributes\Strictify\Depends;
use Attributes\Strictify\Exceptions\ValidationException;
use Attributes\Strictify\Fields\Alias;
use Attributes\Strictify\Fields\Constraint;
use Attributes\Strictify\Fields\Dependency;
use Closure;
use RuntimeException;

use function Attributes\Strictify\call;
use function Attributes\Strictify\validate;

#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class ResolvesConstraintValue implements Constraint, Dependency
{
    public static int $resolutions = 0;
    public static ?string $fieldName = null;
    public static mixed $validated = null;
    public static mixed $resolved = 'resolved';
    public static array $calls = [];

    public function setFieldName(string $fieldName): void
    {
        self::$fieldName = $fieldName;
        self::$calls[] = ['setFieldName', $fieldName];
    }

    public function resolve(): mixed
    {
        self::$resolutions++;
        self::$calls[] = ['resolve'];

        return self::$resolved;
    }

    public function validate(mixed $value): bool
    {
        self::$validated = $value;
        self::$calls[] = ['validate', $value];

        return $value === 'resolved';
    }

    public function message(): string
    {
        return 'Invalid resolved value';
    }
}

#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class ResolvesValue implements Dependency
{
    public static ?string $fieldName = null;
    public static mixed $resolved = 'resolved';
    public static array $calls = [];

    public function setFieldName(string $fieldName): void
    {
        self::$fieldName = $fieldName;
        self::$calls[] = ['setFieldName', $fieldName];
    }

    public function resolve(): mixed
    {
        self::$calls[] = ['resolve'];

        return self::$resolved;
    }
}

#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class ResolvesDependencyArguments implements Dependency
{
    public static array $arguments = [];
    public static ?string $fieldName = null;

    public function setFieldName(string $fieldName): void
    {
        self::$fieldName = $fieldName;
    }

    #[CallConfigs(strict: false)]
    public function resolve(Closure $factory, #[Depends] int $count): mixed
    {
        self::$arguments = [$factory, $count];

        return 'resolved';
    }
}

#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class ThrowingDependencyValue implements Dependency
{
    public function setFieldName(string $fieldName): void {}

    public function resolve(): mixed
    {
        throw new RuntimeException('dependency resolution failure');
    }
}

#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class ThrowingFieldNameDependency implements Dependency
{
    public function setFieldName(string $fieldName): void
    {
        throw new RuntimeException('field name failure');
    }

    public function resolve(): mixed
    {
        return 'resolved';
    }
}

final class DependencyChildModel extends BaseModel
{
    public string $name;
}

describe('Dependency constraints', function () {
    beforeEach(function () {
        ResolvesConstraintValue::$resolutions = 0;
        ResolvesConstraintValue::$fieldName = null;
        ResolvesConstraintValue::$validated = null;
        ResolvesConstraintValue::$resolved = 'resolved';
        ResolvesConstraintValue::$calls = [];
        ResolvesValue::$fieldName = null;
        ResolvesValue::$resolved = 'resolved';
        ResolvesValue::$calls = [];
        ResolvesDependencyArguments::$arguments = [];
        ResolvesDependencyArguments::$fieldName = null;
    });

    it('enforces setFieldName and leaves the resolve signature undeclared', function () {
        $reflection = new \ReflectionClass(Dependency::class);
        $setter = $reflection->getMethod('setFieldName');
        $resolve = new \ReflectionMethod(ResolvesDependencyArguments::class, 'resolve');

        expect($reflection->isInterface())->toBeTrue()
            ->and($reflection->getMethods())
            ->toHaveCount(1)
            ->and($setter->isAbstract())
            ->toBeTrue()
            ->and($setter->getNumberOfRequiredParameters())
            ->toBe(1)
            ->and($setter->getParameters()[0]->getName())
            ->toBe('fieldName')
            ->and($setter->getParameters()[0]->getType()->__toString())
            ->toBe('string')
            ->and($setter->getReturnType()->__toString())
            ->toBe('void')
            ->and($reflection->hasMethod('resolve'))
            ->toBeFalse()
            ->and($resolve->getNumberOfRequiredParameters())
            ->toBe(2)
            ->and($resolve->getParameters()[0]->getType()->__toString())
            ->toBe(Closure::class)
            ->and($resolve->getParameters()[1]->getType()->__toString())
            ->toBe('int');
    });

    it('sets the resolved model alias before resolving and validating the returned value', function () {
        $model = new class extends BaseModel {
            #[Alias('model_alias'), ResolvesConstraintValue]
            public mixed $value;
        };

        validate([], $model);

        expect($model->value)->toBe('resolved')
            ->and(ResolvesConstraintValue::$resolutions)
            ->toBe(1)
            ->and(ResolvesConstraintValue::$fieldName)
            ->toBe('model_alias')
            ->and(ResolvesConstraintValue::$validated)
            ->toBe('resolved')
            ->and(ResolvesConstraintValue::$calls)
            ->toBe([
                ['setFieldName', 'model_alias'],
                ['resolve'],
                ['validate',     'resolved'],
            ]);
    });

    it('allows a dependency attribute without a custom constraint', function () {
        $model = new class extends BaseModel {
            #[ResolvesValue]
            public string $value;
        };

        validate([], $model);

        expect((new \ReflectionClass(ResolvesValue::class))->implementsInterface(Constraint::class))->toBeFalse()
            ->and($model->value)
            ->toBe('resolved')
            ->and(ResolvesValue::$fieldName)
            ->toBe('value')
            ->and(ResolvesValue::$calls)
            ->toBe([['setFieldName', 'value'], ['resolve']]);
    });

    it('provides missing model values and overrides defaults', function () {
        $missing = new class extends BaseModel {
            #[ResolvesValue]
            public string $value;
        };
        $default = new class extends BaseModel {
            #[ResolvesValue]
            public string $value = 'default';
        };

        validate([], $missing);
        validate([], $default);

        expect($missing->value)->toBe('resolved')->and($default->value)->toBe('resolved');
    });

    it('provides missing call values and overrides defaults', function () {
        expect(call(fn (#[ResolvesValue] string $value): string => $value, []))->toBe('resolved')
            ->and(call(fn (#[ResolvesValue] string $value = 'default'): string => $value, []))
            ->toBe('resolved');
    });

    it('provides model parameter values before hydration', function () {
        $child = new DependencyChildModel;
        $child->name = 'provided';
        ResolvesValue::$resolved = $child;

        $call = fn (#[ResolvesValue] DependencyChildModel $child): string => $child->name;

        expect(call($call, []))->toBe('provided')
            ->and(call($call, ['child' => ['name' => 'from-payload']]))
            ->toBe('from-payload');
    });

    it('sets the resolved call alias', function () {
        $result = call(
            fn (#[Alias('parameter_alias'), ResolvesValue] string $value): string => $value,
            [],
        );

        expect($result)->toBe('resolved')
            ->and(ResolvesValue::$fieldName)
            ->toBe('parameter_alias')
            ->and(ResolvesValue::$calls)
            ->toBe([['setFieldName', 'parameter_alias'], ['resolve']]);
    });

    it('validates the native type of the resolved value', function () {
        ResolvesValue::$resolved = 42;
        $model = new class extends BaseModel {
            #[ResolvesValue]
            public string $value;
        };

        try {
            validate([], $model);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toHaveKey('value');
        }

        expect(fn () => call(
            fn (#[ResolvesValue] string $value): string => $value,
            [],
        ))
            ->toThrow(ValidationException::class);
    });

    it('resolves dependencies as is and follows the resolver CallConfigs', function () {
        $factory = fn (): int => 42;

        $result = call(
            fn (#[Alias('constraint_alias'), ResolvesDependencyArguments] mixed $value): mixed => $value,
            [],
            [
                'factory' => $factory,
                'count' => fn (): string => '42',
            ],
        );

        expect($result)->toBe('resolved')
            ->and(ResolvesDependencyArguments::$fieldName)
            ->toBe('constraint_alias')
            ->and(ResolvesDependencyArguments::$arguments[0])
            ->toBe($factory)
            ->and(ResolvesDependencyArguments::$arguments[1])
            ->toBe(42);
    });

    it('reports a custom constraint failure of the resolved value', function () {
        ResolvesConstraintValue::$resolved = 'invalid';
        $model = new class extends BaseModel {
            #[ResolvesConstraintValue]
            public string $value;
        };

        try {
            validate([], $model);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['value' => ['Invalid resolved value']]);
        }

        expect(ResolvesConstraintValue::$fieldName)->toBe('value')
            ->and(ResolvesConstraintValue::$validated)
            ->toBe('invalid');
    });

    it('propagates exceptions thrown by resolve()', function () {
        $model = new class extends BaseModel {
            #[ThrowingDependencyValue]
            public string $value;
        };

        expect(fn () => validate([], $model))
            ->toThrow(RuntimeException::class, 'dependency resolution failure');
    });

    it('lets the payload win over a dependency attribute on a model property', function () {
        $model = new class extends BaseModel {
            #[ResolvesValue]
            public string $value;
        };

        validate(['value' => 'payload'], $model);

        expect($model->value)->toBe('payload')
            ->and(ResolvesValue::$calls)
            ->toBeEmpty()
            ->and(ResolvesValue::$fieldName)
            ->toBeNull();
    });

    it('lets the payload win over a dependency attribute on a call parameter', function () {
        $result = call(
            fn (#[Alias('parameter_alias'), ResolvesValue] string $value): string => $value,
            ['parameter_alias' => 'payload'],
        );

        expect($result)->toBe('payload')->and(ResolvesValue::$calls)->toBeEmpty();
    });

    it('runs the constraint half against the payload when the payload wins', function () {
        $model = new class extends BaseModel {
            #[ResolvesConstraintValue]
            public string $value;
        };

        expect(fn () => validate(['value' => 'payload'], $model))
            ->toThrow(ValidationException::class);

        expect(ResolvesConstraintValue::$calls)->toBe([['validate', 'payload']]);
    });

    it('propagates exceptions thrown by setFieldName()', function () {
        $model = new class extends BaseModel {
            #[ThrowingFieldNameDependency]
            public string $value;
        };

        expect(fn () => validate([], $model))
            ->toThrow(RuntimeException::class, 'field name failure');
    });
});
