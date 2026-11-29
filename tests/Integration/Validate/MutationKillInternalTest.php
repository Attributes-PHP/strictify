<?php

declare(strict_types=1);

namespace Attributes\Strictify\Tests\Integration\Validate;

use Attributes\Strictify\BaseModel;
use Attributes\Strictify\Exceptions\CallException;
use Attributes\Strictify\Exceptions\ValidationException;
use Attributes\Strictify\Exceptions\InvalidBaseModelException;
use Attributes\Strictify\Fields\Constraints\Min;
use Attributes\Strictify\Fields\ErrorMessage;
use Attributes\Strictify\Fields\Sequence;
use Attributes\Strictify\Fields\Union;
use Attributes\Strictify\ModelConfigs;
use Attributes\Strictify\Tests\Models\CountableClass;
use Attributes\Strictify\Tests\Models\IterableCountableClass;
use Attributes\Strictify\Tests\Models\Interfaces\CountableInterface;
use Attributes\Strictify\Tests\Models\Interfaces\IterableInterface;
use Attributes\Strictify\Type;

use function Attributes\Strictify\call;
use function Attributes\Strictify\validate;

/*
 * Tests targeting escaped mutants in the internal engine: loose-mode
 * coercion boundaries, call() argument resolution, {value} rendering in
 * error messages, toDict() with uninitialized properties, case-insensitive
 * ModelConfigs options and intersection type hints.
 */

describe('loose coercion boundaries', function () {
    it('rejects a non-numeric string for an int hint', function () {
        $model = new #[ModelConfigs(strict: false)] class extends BaseModel {
            public int $n;
        };

        try {
            validate(['n' => 'abc'], $model);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['n' => ['Must be integer']]);
        }
    });

    it('keeps a numeric string a float for a float hint', function () {
        $model = new #[ModelConfigs(strict: false)] class extends BaseModel {
            public float $f;
        };

        expect(validate(['f' => '2'], $model)->f)->toBe(2.0);
        expect(validate(['f' => 2.0], $model)->f)->toBe(2.0);
    });

    it('keeps a float-string a string for a string hint', function () {
        $model = new #[ModelConfigs(strict: false)] class extends BaseModel {
            public string $s;
        };

        expect(validate(['s' => '2.5'], $model)->s)->toBe('2.5');
    });

    it('coerces an integral float to int within range only', function () {
        $model = new #[ModelConfigs(strict: false)] class extends BaseModel {
            public int $n;
        };

        expect(validate(['n' => 2.0], $model)->n)->toBe(2);

        try {
            validate(['n' => 9.223372036854776E+18], $model);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['n' => ['Must be integer']]);
        }

        $negative = validate(['n' => -9.223372036854775E+18], $model)->n;
        expect($negative)->toBeInt()->toBeLessThan(0);
    });

    it('coerces bool-ish strings case-insensitively', function (string $input, ?bool $expected) {
        $model = new #[ModelConfigs(strict: false)] class extends BaseModel {
            public bool $b;
        };

        if ($expected === null) {
            try {
                validate(['b' => $input], $model);
                expect(false)->toBeTrue('expected a ValidationException');
            } catch (ValidationException $e) {
                expect($e->getErrors())->toBe(['b' => ['Must be boolean']]);
            }

            return;
        }

        expect(validate(['b' => $input], $model)->b)->toBe($expected);
    })->with([
        'one' => ['1', true],
        'zero' => ['0', false],
        't' => ['t', true],
        'T uppercase' => ['T', true],
        'f' => ['f', false],
        'y' => ['y', true],
        'n' => ['n', false],
        'on' => ['on', true],
        'ON uppercase' => ['ON', true],
        'off' => ['off', false],
        'yes' => ['yes', true],
        'YES uppercase' => ['YES', true],
        'no' => ['no', false],
        'true' => ['true', true],
        'TRUE uppercase' => ['TRUE', true],
        'false' => ['false', false],
        'two is not boolish' => ['2', null],
        'maybe is not boolish' => ['maybe', null],
    ]);
});

describe('call() argument resolution', function () {
    it('stops consuming dependencies at the first unfilled optional parameter', function () {
        $fn = function (string $a, string $b = 'd', string $c = 'e'): string {
            return $a.$b.$c;
        };

        // 'c' would match by name, but the run stops at $b (no positional
        // dependency left and $b is optional)
        expect(call($fn, [], ['A', 'c' => 'C']))->toBe('Ade');
    });

    it('treats a union-typed parameter as a dependency, not a model', function () {
        $fn = function (string|int $x): string {
            return is_string($x) ? 'str' : 'int';
        };

        expect(call($fn, [], ['v']))->toBe('str');
        expect(call($fn, [], [7]))->toBe('int');
    });

    it('collects variadic parameters from positional dependencies', function () {
        $fn = function (string ...$rest): string {
            return implode(',', $rest);
        };

        expect(call($fn, [], ['a', 'b', 'c']))->toBe('a,b,c');
    });

    it('reports a missing required parameter by name', function () {
        $fn = function (string $needed): string {
            return $needed;
        };

        call($fn, [], []);
    })->throws(CallException::class, 'No value provided for parameter $needed');
});

describe('value rendering in error messages', function () {
    it('renders NAN, INF, -INF and shortest round-trip floats', function (mixed $input, string $rendered) {
        $model = new class extends BaseModel {
            #[ErrorMessage(type: 'bad {value} for {field}')]
            public int $n;
        };

        try {
            validate(['n' => $input], $model);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['n' => ['bad '.$rendered.' for n']]);
        }
    })->with([
        'nan' => [NAN, 'NAN'],
        'inf' => [INF, 'INF'],
        'negative inf' => [-INF, '-INF'],
        'third' => [1 / 3, '0.3333333333333333'],
        'needs 17 digits' => [0.1 + 0.2, '0.30000000000000004'],
        'one half' => [0.5, '0.5'],
    ]);
});

describe('toDict with uninitialized properties', function () {
    it('skips the uninitialized property but keeps the later ones', function () {
        $model = new KillToDictModel;

        expect($model->toDict())->toBe(['b' => 'x']);
    });
});

describe('model configs option casing', function () {
    it('accepts an uppercase alias generator', function () {
        $model = new #[ModelConfigs(aliasGenerator: 'SNAKE')] class extends BaseModel {
            public string $firstName;
        };

        expect(validate(['first_name' => 'ada'], $model)->firstName)->toBe('ada');
    });

    it('accepts an uppercase extra mode', function () {
        $model = new #[ModelConfigs(extra: 'FORBID')] class extends BaseModel {
            public int $x;
        };

        try {
            validate(['x' => 1, 'zzz' => 2], $model);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['zzz' => ['Extra inputs are not permitted']]);
        }
    });
});

describe('type hint edge branches', function () {
    it('rejects a non-array value on an untyped property with a sequence attribute', function () {
        $model = new class extends BaseModel {
            #[Sequence(of: Type::int)]
            public $v;
        };

        try {
            validate(['v' => 'x'], $model);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['v' => ['Must be array']]);
        }
    });

    it('rejects a non-array value on a mixed property with a sequence attribute', function () {
        $model = new class extends BaseModel {
            #[Sequence(of: Type::int)]
            public mixed $v;
        };

        try {
            validate(['v' => 42], $model);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['v' => ['Must be array']]);
        }
    });

    it('validates an intersection type hint and renders mixed as expected', function () {
        $model = new class extends BaseModel {
            public CountableInterface&IterableInterface $v;
        };

        expect(validate(['v' => new IterableCountableClass], $model)->v)
            ->toBeInstanceOf(IterableCountableClass::class);

        try {
            validate(['v' => new CountableClass], $model);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['v' => ['Must be mixed']]);
        }
    });

    it('validates a class union hint against both arms', function () {
        $model = new class extends BaseModel {
            public CountableInterface|IterableInterface $v;
        };

        expect(validate(['v' => new IterableCountableClass], $model)->v)
            ->toBeInstanceOf(IterableCountableClass::class);
        expect(validate(['v' => new CountableClass], $model)->v)
            ->toBeInstanceOf(CountableClass::class);

        try {
            validate(['v' => new \stdClass], $model);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toHaveKey('v');
        }
    });
});

describe('misc internal branches', function () {
    it('renders an empty union arm list as mixed', function () {
        expect((new Union)->armsExpected())->toBe('mixed');
    });

    it('wraps a constraint constructor type error with code 0', function () {
        $model = new class extends BaseModel {
            #[Min('fifteen')]
            public int $n;
        };

        try {
            validate(['n' => 5], $model);
            expect(false)->toBeTrue('expected an InvalidBaseModelException');
        } catch (InvalidBaseModelException $e) {
            expect($e->getCode())->toBe(0);
            expect($e->getMessage())->toContain('must be of type int|float, string given');
            expect($e->getPrevious())->toBeInstanceOf(\TypeError::class);
        }
    });
});

class KillToDictModel extends BaseModel
{
    public int $a;

    public string $b = 'x';
}
