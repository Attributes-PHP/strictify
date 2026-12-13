<?php

declare(strict_types=1);

namespace Attributes\Strictify\Tests\Integration\Constraints;

use Attributes\Strictify\BaseModel;
use Attributes\Strictify\CallConfigs;
use Attributes\Strictify\Exceptions\ValidationException;
use Attributes\Strictify\Fields\ConfigAwareConstraint;
use Attributes\Strictify\ModelConfigs;
use RuntimeException;

use function Attributes\Strictify\call;
use function Attributes\Strictify\validate;

#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class TracksCalls implements ConfigAwareConstraint
{
    /** @var list<string> */
    public static array $calls = [];
    public static ModelConfigs|CallConfigs|null $configs = null;

    public function setConfigs(ModelConfigs|CallConfigs $configs): void
    {
        self::$calls[] = 'setConfigs';
        self::$configs = $configs;
    }

    public function validate(mixed $value): bool
    {
        self::$calls[] = 'validate';

        return $value === 'ok';
    }

    public function message(): string
    {
        self::$calls[] = 'message';

        return '{field} rejected by '.(self::$configs?->isStrict() ? 'strict' : 'loose').' validation';
    }
}

#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class RejectingConfigs implements ConfigAwareConstraint
{
    public function setConfigs(ModelConfigs|CallConfigs $configs): void
    {
        throw new RuntimeException('configs rejected');
    }

    public function validate(mixed $value): bool
    {
        return true;
    }

    public function message(): string
    {
        return 'unreachable';
    }
}

describe('ConfigAwareConstraint constraints', function () {
    beforeEach(function () {
        TracksCalls::$calls = [];
        TracksCalls::$configs = null;
    });

    it('calls setConfigs before validate() on the success path', function () {
        $model = new class extends BaseModel {
            #[TracksCalls]
            public string $value;
        };

        $result = validate(['value' => 'ok'], $model);

        expect($result->value)->toBe('ok');
        expect(TracksCalls::$calls)->toBe(['setConfigs', 'validate']);
        expect(TracksCalls::$configs)->toBeInstanceOf(ModelConfigs::class);
        expect(TracksCalls::$configs->isStrict())->toBeTrue();
    });

    it('calls setConfigs before validate() and message() on the failure path', function () {
        $model = new
            #[ModelConfigs(strict: false)]
            class extends BaseModel {
                #[TracksCalls]
                public string $value;
            };

        try {
            validate(['value' => 'nope'], $model);
            expect(false)->toBeTrue();
        } catch (ValidationException $e) {
            expect(TracksCalls::$calls)->toBe(['setConfigs', 'validate', 'message']);
            expect(TracksCalls::$configs)->toBeInstanceOf(ModelConfigs::class);
            expect(TracksCalls::$configs->isStrict())->toBeFalse();
            expect($e->getErrors())->toBe(['value' => ['value rejected by loose validation']]);
        }
    });

    it('propagates exceptions thrown by setConfigs', function () {
        $model = new class extends BaseModel {
            #[RejectingConfigs]
            public string $value;
        };

        expect(fn () => validate(['value' => 'ok'], $model))->toThrow(RuntimeException::class, 'configs rejected');
    });
});

describe('ConfigAwareConstraint constraints of a parameter', function () {
    beforeEach(function () {
        TracksCalls::$calls = [];
        TracksCalls::$configs = null;
    });

    it('calls setConfigs with the CallConfigs of the callable', function () {
        $greet =
            #[CallConfigs(strict: false, aliasGenerator: 'snake', strToLower: true)]
            fn (#[TracksCalls] string $value): string => $value;

        expect(call($greet, ['value' => 'OK']))->toBe('ok');

        expect(TracksCalls::$calls)->toBe(['setConfigs', 'validate']);
        expect(TracksCalls::$configs)->toBeInstanceOf(CallConfigs::class);
        expect(TracksCalls::$configs->getAliasGenerator())->toBe('snake');
        expect(TracksCalls::$configs->isStrToLower())->toBeTrue();
        expect(TracksCalls::$configs->isStrict())->toBeFalse();
    });

    it('calls setConfigs with the CallConfigs before message() on the failure path', function () {
        $greet = #[CallConfigs] fn (#[TracksCalls] string $value): string => $value;

        try {
            call($greet, ['value' => 'nope']);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect(TracksCalls::$calls)->toBe(['setConfigs', 'validate', 'message']);
            expect(TracksCalls::$configs)->toBeInstanceOf(CallConfigs::class);
            expect(TracksCalls::$configs->isStrict())->toBeTrue();
            expect($e->getErrors())->toBe(['value' => ['value rejected by strict validation']]);
        }
    });

    it('propagates exceptions thrown by setConfigs of a parameter', function () {
        $greet = #[CallConfigs] fn (#[RejectingConfigs] string $value): string => $value;

        expect(fn () => call($greet, ['value' => 'ok']))->toThrow(RuntimeException::class, 'configs rejected');
    });
});
