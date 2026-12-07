<?php

declare(strict_types=1);

namespace Attributes\Strictify\Tests\Integration\Validate\TypeHint;

use Attributes\Strictify\BaseModel;
use Attributes\Strictify\Exceptions\ValidationException;
use Attributes\Strictify\Internal\Coercion;
use Attributes\Strictify\Internal\Masks;
use Attributes\Strictify\ModelConfigs;
use Attributes\Strictify\Tests\Models\Enums\EnumBasicTwoValues;
use Attributes\Strictify\Tests\Models\Enums\EnumIntTwoValues;
use Attributes\Strictify\Tests\Models\Enums\EnumStrTwoValues;
use DateTime;
use DateTimeInterface;

use function Attributes\Strictify\validate;

describe('type-hint validation (loose mode)', function () {
    describe('scalar types', function () {
        it('accepts valid string values', function ($value) {
            $model = new
                #[ModelConfigs(strict: false)]
                class extends BaseModel {
                    public string $value;
                };

            $result = validate(['value' => $value], $model);
            expect($result->value)->toBeString();
        })->with('valid string loose');

        it('rejects invalid string values', function ($value) {
            $model = new
                #[ModelConfigs(strict: false)]
                class extends BaseModel {
                    public string $value;
                };

            validate(['value' => $value], $model);
        })->with('invalid string loose')
            ->throws(ValidationException::class);

        it('accepts valid integer values', function ($value) {
            $model = new
                #[ModelConfigs(strict: false)]
                class extends BaseModel {
                    public int $value;
                };

            $result = validate(['value' => $value], $model);
            expect($result->value)->toBeInt();
        })->with('valid integer loose');

        it('rejects invalid integer values', function ($value) {
            $model = new
                #[ModelConfigs(strict: false)]
                class extends BaseModel {
                    public int $value;
                };

            validate(['value' => $value], $model);
        })->with('invalid integer loose')
            ->throws(ValidationException::class);

        it('accepts valid float values', function ($value) {
            $model = new
                #[ModelConfigs(strict: false)]
                class extends BaseModel {
                    public float $value;
                };

            $result = validate(['value' => $value], $model);
            expect($result->value)->toBeFloat();
        })->with('valid float loose');

        it('rejects invalid float values', function ($value) {
            $model = new
                #[ModelConfigs(strict: false)]
                class extends BaseModel {
                    public float $value;
                };

            validate(['value' => $value], $model);
        })->with('invalid float loose')
            ->throws(ValidationException::class);

        it('accepts valid bool values', function ($value) {
            $model = new
                #[ModelConfigs(strict: false)]
                class extends BaseModel {
                    public bool $value;
                };

            $result = validate(['value' => $value], $model);
            expect($result->value)->toBeBool();
        })->with('valid bool loose');

        it('rejects invalid bool values', function ($value) {
            $model = new
                #[ModelConfigs(strict: false)]
                class extends BaseModel {
                    public bool $value;
                };

            validate(['value' => $value], $model);
        })->with('invalid bool loose')
            ->throws(ValidationException::class);

        it('accepts valid array values', function ($value) {
            $model = new
                #[ModelConfigs(strict: false)]
                class extends BaseModel {
                    public array $value;
                };

            $result = validate(['value' => $value], $model);
            expect($result->value)->toBeArray();
        })->with('valid array loose');

        it('rejects invalid array values', function ($value) {
            $model = new
                #[ModelConfigs(strict: false)]
                class extends BaseModel {
                    public array $value;
                };

            validate(['value' => $value], $model);
        })->with('invalid array loose')
            ->throws(ValidationException::class);

        it('accepts valid object values', function ($value) {
            $model = new
                #[ModelConfigs(strict: false)]
                class extends BaseModel {
                    public object $value;
                };

            $result = validate(['value' => $value], $model);
            expect($result->value)->toBeObject();
        })->with('valid object loose');

        it('rejects invalid object values', function ($value) {
            $model = new
                #[ModelConfigs(strict: false)]
                class extends BaseModel {
                    public object $value;
                };

            validate(['value' => $value], $model);
        })->with('invalid object loose')
            ->throws(ValidationException::class);
    });

    describe('loose coercion values', function () {
        it('coerces numeric strings, integral floats and bools to the exact int value', function (
            mixed $value,
            int $expected,
        ) {
            $model = new
                #[ModelConfigs(strict: false)]
                class extends BaseModel {
                    public int $value;
                };

            expect(validate(['value' => $value], $model)->value)->toBe($expected);
        })->with([
            ['42', 42],
            ['-7', -7],
            [42.0, 42],
            [true, 1],
        ]);

        it('coerces ints and numeric strings to the exact float value', function (mixed $value, float $expected) {
            $model = new
                #[ModelConfigs(strict: false)]
                class extends BaseModel {
                    public float $value;
                };

            expect(validate(['value' => $value], $model)->value)->toBe($expected);
        })->with([
            [1, 1.0],
            ['1.5', 1.5],
            [2.5, 2.5],
            ['2', 2.0],
            [2.0, 2.0],
        ]);

        it('coerces scalars to the exact string value', function (mixed $value, string $expected) {
            $model = new
                #[ModelConfigs(strict: false)]
                class extends BaseModel {
                    public string $value;
                };

            expect(validate(['value' => $value], $model)->value)->toBe($expected);
        })->with([
            [42, '42'],
            [1.5, '1.5'],
            'true' => [true, 'true'],
            'false' => [false, 'false'],
            'null' => [null, ''],
            ['2.5', '2.5'],
        ]);

        it('coerces the engine boolean spellings to the exact bool value', function (mixed $value, bool $expected) {
            $model = new
                #[ModelConfigs(strict: false)]
                class extends BaseModel {
                    public bool $value;
                };

            expect(validate(['value' => $value], $model)->value)->toBe($expected);
        })->with([
            'true' => ['true', true],
            'TRUE' => ['TRUE', true],
            'yes' => ['yes', true],
            'on' => ['on', true],
            'ON' => ['ON', true],
            '1' => ['1', true],
            't' => ['t', true],
            'T' => ['T', true],
            'y' => ['y', true],
            'int one' => [1, true],
            'float one' => [1.0, true],
            'false' => ['false', false],
            'no' => ['no', false],
            'off' => ['off', false],
            'OFF' => ['OFF', false],
            '0' => ['0', false],
            'f' => ['f', false],
            'n' => ['n', false],
            'int zero' => [0, false],
            'float zero' => [0.0, false],
        ]);

        it('rejects a non-numeric string for an int hint', function () {
            $model = new
                #[ModelConfigs(strict: false)]
                class extends BaseModel {
                    public int $value;
                };

            try {
                validate(['value' => 'abc'], $model);
                expect(false)->toBeTrue();
            } catch (ValidationException $e) {
                expect($e->getErrors())->toBe(['value' => ['Must be integer']]);
            }
        });

        it('rejects values that cannot coerce to bool', function (mixed $value) {
            $model = new
                #[ModelConfigs(strict: false)]
                class extends BaseModel {
                    public bool $value;
                };

            try {
                validate(['value' => $value], $model);
                expect(false)->toBeTrue();
            } catch (ValidationException $e) {
                expect($e->getErrors())->toBe(['value' => ['Must be boolean']]);
            }
        })->with([
            'maybe' => ['maybe'],
            'two string' => ['2'],
            'two int' => [2],
            'two point five' => [2.5],
        ]);

        it('coerces a union of basic types in the fixed int, float, string, bool order', function () {
            $model = new
                #[ModelConfigs(strict: false)]
                class extends BaseModel {
                    public int|bool $code;
                };

            expect(validate(['code' => '1'], $model)->code)->toBe(1);
            expect(validate(['code' => 'true'], $model)->code)->toBeTrue();
        });

        it('coerces an integral float to int within the engine int range only', function () {
            $model = new
                #[ModelConfigs(strict: false)]
                class extends BaseModel {
                    public int $value;
                };

            expect(validate(['value' => 2.0], $model)->value)->toBe(2);

            try {
                validate(['value' => 9.223_372_036_854_776E+18], $model);
                expect(false)->toBeTrue();
            } catch (ValidationException $e) {
                expect($e->getErrors())->toBe(['value' => ['Must be integer']]);
            }

            $negative = validate(['value' => -9.223_372_036_854_775E+18], $model)->value;
            expect($negative)->toBeInt()->toBeLessThan(0);
        });

        it('rejects floats outside the engine int range', function (float $value) {
            expect(Coercion::verifyScalar($value, Masks::INT, false))->toBeNull();
        })->with([
            [9.223_372_036_854_776E+18], // 2^63, out of range
            [-9.5E+18],
            [INF],
            [NAN],
        ])->skip(
            extension_loaded('attributes-strictify'),
            'Coercion is not part of the extension API, only of the pure-PHP library',
        );

        it('accepts the largest in-range float as int', function () {
            expect(Coercion::verifyScalar(9.0E+18, Masks::INT, false))->toBe(9_000_000_000_000_000_000);
        })->skip(
            extension_loaded('attributes-strictify'),
            'Coercion is not part of the extension API, only of the pure-PHP library',
        );
    });

    describe('DateTime types', function () {
        it('accepts valid DateTime values', function ($value) {
            $model = new
                #[ModelConfigs(strict: false)]
                class extends BaseModel {
                    public DateTime $value;
                };

            $result = validate(['value' => $value], $model);
            expect($result->value)->toBeInstanceOf(DateTime::class);
        })->with('valid datetime loose');

        it('rejects invalid DateTime values', function ($value) {
            $model = new
                #[ModelConfigs(strict: false)]
                class extends BaseModel {
                    public DateTime $value;
                };

            validate(['value' => $value], $model);
        })->with('invalid datetime loose')
            ->throws(ValidationException::class);

        it('accepts valid DateTimeInterface values', function ($value) {
            $model = new
                #[ModelConfigs(strict: false)]
                class extends BaseModel {
                    public DateTimeInterface $value;
                };

            $result = validate(['value' => $value], $model);
            expect($result->value)->toBeInstanceOf(DateTimeInterface::class);
        })->with('valid datetime loose');

        it('rejects invalid DateTimeInterface values', function ($value) {
            $model = new
                #[ModelConfigs(strict: false)]
                class extends BaseModel {
                    public DateTimeInterface $value;
                };

            validate(['value' => $value], $model);
        })->with('invalid datetime loose')
            ->throws(ValidationException::class);
    });

    describe('DateTime string conversion', function () {
        it('converts valid date strings to DateTime objects', function () {
            $model = new
                #[ModelConfigs(strict: false)]
                class extends BaseModel {
                    public DateTime $value;
                };

            $result = validate(['value' => '2025-03-06T08:57:06+00:00'], $model);
            expect($result->value)->toBeInstanceOf(DateTime::class);
            expect($result->value->format('Y-m-d\TH:i:sP'))->toBe('2025-03-06T08:57:06+00:00');
        });

        it('converts valid date strings to DateTimeInterface', function () {
            $model = new
                #[ModelConfigs(strict: false)]
                class extends BaseModel {
                    public DateTimeInterface $value;
                };

            $result = validate(['value' => '2025-03-06T08:57:06+00:00'], $model);
            expect($result->value)->toBeInstanceOf(DateTimeInterface::class);
            expect($result->value->format('Y-m-d\TH:i:sP'))->toBe('2025-03-06T08:57:06+00:00');
        });

        it('preserves DateTime objects as-is', function () {
            $date = new DateTime('2025-03-06T08:57:06+00:00');
            $model = new
                #[ModelConfigs(strict: false)]
                class extends BaseModel {
                    public DateTime $value;
                };

            $result = validate(['value' => $date], $model);
            expect($result->value)->toBe($date);
        });
    });

    describe('mixed properties', function () {
        it('validates multiple properties with different type hints', function () {
            $model = new
                #[ModelConfigs(strict: false)]
                class extends BaseModel {
                    public string $name;

                    public int $age;

                    public float $score;

                    public bool $active;

                    public DateTime $createdAt;
                };

            $result = validate([
                'name' => 'John Doe',
                'age' => '30',
                'score' => '95.5',
                'active' => 1,
                'createdAt' => '2025-01-01T08:57:06Z',
            ], $model);

            expect($result->name)->toBe('John Doe');
            expect($result->age)->toBe(30);
            expect($result->score)->toBe(95.5);
            expect($result->active)->toBeTrue();
            expect($result->createdAt)->toBeInstanceOf(DateTime::class);
        });

        it('fails when any property has invalid type', function () {
            $model = new
                #[ModelConfigs(strict: false)]
                class extends BaseModel {
                    public string $name;

                    public int $age;
                };

            validate([
                'name' => 'John Doe',
                'age' => 'not a number',
            ], $model);
        })->throws(ValidationException::class);
    });

    describe('enum types', function () {
        it('accepts enum case instances in loose mode', function () {
            $model = new
                #[ModelConfigs(strict: false)]
                class extends BaseModel {
                    public EnumStrTwoValues $value;
                };

            $result = validate(['value' => EnumStrTwoValues::Two], $model);
            expect($result->value)->toBe(EnumStrTwoValues::Two);
        });

        it('coerces a string backing value to the enum case in loose mode', function () {
            $model = new
                #[ModelConfigs(strict: false)]
                class extends BaseModel {
                    public EnumStrTwoValues $value;
                };

            $result = validate(['value' => 'one'], $model);
            expect($result->value)->toBe(EnumStrTwoValues::One);
        });

        it('coerces an int backing value to the enum case in loose mode', function () {
            $model = new
                #[ModelConfigs(strict: false)]
                class extends BaseModel {
                    public EnumIntTwoValues $value;
                };

            $result = validate(['value' => 2], $model);
            expect($result->value)->toBe(EnumIntTwoValues::Two);
        });

        it('coerces a case name to a pure enum case in loose mode', function () {
            $model = new
                #[ModelConfigs(strict: false)]
                class extends BaseModel {
                    public EnumBasicTwoValues $value;
                };

            $result = validate(['value' => 'Two'], $model);
            expect($result->value)->toBe(EnumBasicTwoValues::Two);
        });

        it('rejects an unknown backing value in loose mode', function () {
            $model = new
                #[ModelConfigs(strict: false)]
                class extends BaseModel {
                    public EnumStrTwoValues $value;
                };

            validate(['value' => 'three'], $model);
        })->throws(ValidationException::class);

        it('rejects a scalar of the wrong backing type in loose mode', function () {
            $model = new
                #[ModelConfigs(strict: false)]
                class extends BaseModel {
                    public EnumStrTwoValues $value;
                };

            validate(['value' => 1], $model);
        })->throws(ValidationException::class);
    });
});
