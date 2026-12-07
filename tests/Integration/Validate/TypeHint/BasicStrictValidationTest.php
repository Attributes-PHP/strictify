<?php

declare(strict_types=1);

namespace Attributes\Strictify\Tests\Integration\Validate\TypeHint;

use Attributes\Strictify\BaseModel;
use Attributes\Strictify\Exceptions\ValidationException;
use Attributes\Strictify\Fields\Sequence;
use Attributes\Strictify\Fields\Union;
use Attributes\Strictify\ModelConfigs;
use Attributes\Strictify\Tests\Models\Enums\EnumBasicTwoValues;
use Attributes\Strictify\Tests\Models\Enums\EnumIntTwoValues;
use Attributes\Strictify\Tests\Models\Enums\EnumStrOneValue;
use Attributes\Strictify\Tests\Models\Enums\EnumStrTwoValues;
use Attributes\Strictify\Type;
use DateTime;
use DateTimeInterface;
use stdClass;

use function Attributes\Strictify\validate;

describe('type-hint validation (strict mode)', function () {
    describe('scalar types', function () {
        it('accepts valid string values in strict mode', function ($value) {
            $model = new
                #[ModelConfigs(strict: true)]
                class extends BaseModel {
                    public string $value;
                };

            $result = validate(['value' => $value], $model);
            expect($result->value)->toBeString();
        })->with('valid string strict');

        it('rejects invalid string values in strict mode', function ($value) {
            $model = new
                #[ModelConfigs(strict: true)]
                class extends BaseModel {
                    public string $value;
                };

            validate(['value' => $value], $model);
        })->with('invalid string strict')
            ->throws(ValidationException::class);

        it('accepts valid integer values in strict mode', function ($value) {
            $model = new
                #[ModelConfigs(strict: true)]
                class extends BaseModel {
                    public int $value;
                };

            $result = validate(['value' => $value], $model);
            expect($result->value)->toBeInt();
        })->with('valid integer strict');

        it('rejects invalid integer values in strict mode', function ($value) {
            $model = new
                #[ModelConfigs(strict: true)]
                class extends BaseModel {
                    public int $value;
                };

            validate(['value' => $value], $model);
        })->with('invalid integer strict')
            ->throws(ValidationException::class);

        it('accepts valid float values in strict mode', function ($value) {
            $model = new
                #[ModelConfigs(strict: true)]
                class extends BaseModel {
                    public float $value;
                };

            $result = validate(['value' => $value], $model);
            expect($result->value)->toBeFloat();
        })->with('valid float strict');

        it('rejects invalid float values in strict mode', function ($value) {
            $model = new
                #[ModelConfigs(strict: true)]
                class extends BaseModel {
                    public float $value;
                };

            validate(['value' => $value], $model);
        })->with('invalid float strict')
            ->throws(ValidationException::class);

        it('accepts valid bool values in strict mode', function ($value) {
            $model = new
                #[ModelConfigs(strict: true)]
                class extends BaseModel {
                    public bool $value;
                };

            $result = validate(['value' => $value], $model);
            expect($result->value)->toBeBool();
        })->with('valid bool strict');

        it('rejects invalid bool values in strict mode', function ($value) {
            $model = new
                #[ModelConfigs(strict: true)]
                class extends BaseModel {
                    public bool $value;
                };

            validate(['value' => $value], $model);
        })->with('invalid bool strict')
            ->throws(ValidationException::class);

        it('accepts valid array values in strict mode', function ($value) {
            $model = new
                #[ModelConfigs(strict: true)]
                class extends BaseModel {
                    public array $value;
                };

            $result = validate(['value' => $value], $model);
            expect($result->value)->toBeArray();
        })->with('valid array strict');

        it('rejects invalid array values in strict mode', function ($value) {
            $model = new
                #[ModelConfigs(strict: true)]
                class extends BaseModel {
                    public array $value;
                };

            validate(['value' => $value], $model);
        })->with('invalid array strict')
            ->throws(ValidationException::class);

        it('accepts valid object values in strict mode', function ($value) {
            $model = new
                #[ModelConfigs(strict: true)]
                class extends BaseModel {
                    public object $value;
                };

            $result = validate(['value' => $value], $model);
            expect($result->value)->toBeObject();
        })->with('valid object strict');

        it('rejects invalid object values in strict mode', function ($value) {
            $model = new
                #[ModelConfigs(strict: true)]
                class extends BaseModel {
                    public object $value;
                };

            validate(['value' => $value], $model);
        })->with('invalid object strict')
            ->throws(ValidationException::class);
    });

    describe('DateTime types', function () {
        it('accepts valid DateTime values in strict mode', function ($value) {
            $model = new
                #[ModelConfigs(strict: true)]
                class extends BaseModel {
                    public DateTime $value;
                };

            $result = validate(['value' => $value], $model);
            expect($result->value)->toBeInstanceOf(DateTime::class);
        })->with('valid datetime strict');

        it('rejects invalid DateTime values in strict mode', function ($value) {
            $model = new
                #[ModelConfigs(strict: true)]
                class extends BaseModel {
                    public DateTime $value;
                };

            validate(['value' => $value], $model);
        })->with('invalid datetime strict')
            ->throws(ValidationException::class);

        it('accepts valid DateTimeInterface values in strict mode', function ($value) {
            $model = new
                #[ModelConfigs(strict: true)]
                class extends BaseModel {
                    public DateTimeInterface $value;
                };

            $result = validate(['value' => $value], $model);
            expect($result->value)->toBeInstanceOf(DateTimeInterface::class);
        })->with('valid datetime strict');

        it('rejects invalid DateTimeInterface values in strict mode', function ($value) {
            $model = new
                #[ModelConfigs(strict: true)]
                class extends BaseModel {
                    public DateTimeInterface $value;
                };

            validate(['value' => $value], $model);
        })->with('invalid datetime strict')
            ->throws(ValidationException::class);
    });

    describe('enum types', function () {
        it('accepts enum case instances in strict mode', function () {
            $model = new
                #[ModelConfigs(strict: true)]
                class extends BaseModel {
                    public EnumStrTwoValues $value;
                };

            $result = validate(['value' => EnumStrTwoValues::Two], $model);
            expect($result->value)->toBe(EnumStrTwoValues::Two);
        });

        it('coerces a string backing value to the enum case in strict mode', function () {
            $model = new
                #[ModelConfigs(strict: true)]
                class extends BaseModel {
                    public EnumStrTwoValues $value;
                };

            $result = validate(['value' => 'one'], $model);
            expect($result->value)->toBe(EnumStrTwoValues::One);
        });

        it('coerces an int backing value to the enum case in strict mode', function () {
            $model = new
                #[ModelConfigs(strict: true)]
                class extends BaseModel {
                    public EnumIntTwoValues $value;
                };

            $result = validate(['value' => 2], $model);
            expect($result->value)->toBe(EnumIntTwoValues::Two);
        });

        it('coerces a case name to a pure enum case in strict mode', function () {
            $model = new
                #[ModelConfigs(strict: true)]
                class extends BaseModel {
                    public EnumBasicTwoValues $value;
                };

            $result = validate(['value' => 'Two'], $model);
            expect($result->value)->toBe(EnumBasicTwoValues::Two);
        });

        it('rejects an unknown backing value in strict mode', function () {
            $model = new
                #[ModelConfigs(strict: true)]
                class extends BaseModel {
                    public EnumStrTwoValues $value;
                };

            validate(['value' => 'three'], $model);
        })->throws(ValidationException::class);

        it('rejects a scalar of the wrong backing type in strict mode', function () {
            $model = new
                #[ModelConfigs(strict: true)]
                class extends BaseModel {
                    public EnumStrTwoValues $value;
                };

            validate(['value' => 1], $model);
        })->throws(ValidationException::class);

        it('rejects an unknown pure-enum case name with the case list', function () {
            $model = new
                #[ModelConfigs(strict: true)]
                class extends BaseModel {
                    public EnumBasicTwoValues $value;
                };

            try {
                validate(['value' => 'one'], $model); // case names are case-sensitive
                expect(false)->toBeTrue();
            } catch (ValidationException $e) {
                expect($e->getErrors())->toBe(['value' => ["Must be 'One' or 'Two'"]]);
            }
        });

        it('renders the case list when a string-backed enum value is rejected', function (mixed $value) {
            $model = new
                #[ModelConfigs(strict: true)]
                class extends BaseModel {
                    public EnumStrTwoValues $value;
                };

            try {
                validate(['value' => $value], $model);
                expect(false)->toBeTrue();
            } catch (ValidationException $e) {
                expect($e->getErrors())->toBe(['value' => ["Must be 'one' or 'two'"]]);
            }
        })->with([
            'unknown backing value' => ['three'],
            'wrong backing type' => [1],
        ]);

        it('rejects a string for an int-backed enum', function () {
            $model = new
                #[ModelConfigs(strict: true)]
                class extends BaseModel {
                    public EnumIntTwoValues $value;
                };

            try {
                validate(['value' => '1'], $model);
                expect(false)->toBeTrue();
            } catch (ValidationException $e) {
                expect($e->getErrors())->toBe(['value' => ['Must be 1 or 2']]);
            }
        });

        it('accepts null for a nullable enum property', function () {
            $model = new
                #[ModelConfigs(strict: true)]
                class extends BaseModel {
                    public ?EnumStrTwoValues $value;
                };

            expect(validate(['value' => null], $model)->value)->toBeNull();
        });

        it('handles unions of multiple enums', function () {
            $model = new
                #[ModelConfigs(strict: true)]
                class extends BaseModel {
                    public EnumStrOneValue|EnumStrTwoValues $value;
                };

            expect(validate(['value' => 'two'], $model)->value)->toBe(EnumStrTwoValues::Two);

            try {
                validate(['value' => 'nope'], $model);
                expect(false)->toBeTrue();
            } catch (ValidationException $e) {
                expect($e->getErrors())->toBe(['value' => ["Must be 'one', 'one' or 'two'"]]);
            }
        });

        it('coerces backing values of enum elements inside a Sequence', function () {
            $model = new
                #[ModelConfigs(strict: true)]
                class extends BaseModel {
                    #[Sequence(of: EnumStrTwoValues::class)]
                    public array $items;
                };

            expect(validate(['items' => ['one', 'two', EnumStrTwoValues::One]], $model)->items)
                ->toBe([EnumStrTwoValues::One, EnumStrTwoValues::Two, EnumStrTwoValues::One]);

            try {
                validate(['items' => ['three']], $model);
                expect(false)->toBeTrue();
            } catch (ValidationException $e) {
                expect($e->getErrors())->toBe(['items.0' => ['Must be '.EnumStrTwoValues::class]]);
            }
        });

        it('coerces enum arms of a Sequence of union', function () {
            $model = new
                #[ModelConfigs(strict: true)]
                class extends BaseModel {
                    #[Sequence(of: new Union(Type::int, EnumStrTwoValues::class))]
                    public array $items;
                };

            expect(validate(['items' => [3, 'one']], $model)->items)
                ->toBe([3, EnumStrTwoValues::One]);
        });
    });

    describe('type error message rendering', function () {
        it('renders basic, nullable, class and enum hints', function (
            BaseModel $model,
            mixed $value,
            string $expected,
        ) {
            try {
                validate(['value' => $value], $model);
                expect(false)->toBeTrue();
            } catch (ValidationException $e) {
                expect($e->getErrors())->toBe(['value' => [$expected]]);
            }
        })->with([
            'int' => [new
                #[ModelConfigs(strict: true)]
                class extends BaseModel {
                    public int $value;
                }, 'x', 'Must be integer'],
            'nullable int' => [new
                #[ModelConfigs(strict: true)]
                class extends BaseModel {
                    public ?int $value;
                }, [], 'Must be integer or null'],
            'string or int' => [new
                #[ModelConfigs(strict: true)]
                class extends BaseModel {
                    public string|int $value;
                }, [], 'Must be integer or string'],
            'three basic types' => [new
                #[ModelConfigs(strict: true)]
                class extends BaseModel {
                    public string|int|bool $value;
                }, [], 'Must be integer, string or boolean'],
            'class type' => [new
                #[ModelConfigs(strict: true)]
                class extends BaseModel {
                    public stdClass $value;
                }, [], 'Must be stdClass'],
            'string-backed enum alone' => [new
                #[ModelConfigs(strict: true)]
                class extends BaseModel {
                    public EnumStrTwoValues $value;
                }, 'x', "Must be 'one' or 'two'"],
            'enum and class' => [new
                #[ModelConfigs(strict: true)]
                class extends BaseModel {
                    public EnumBasicTwoValues|stdClass $value;
                }, 'x', "Must be 'One', 'Two' or stdClass"],
            'int or string-backed enum' => [new
                #[ModelConfigs(strict: true)]
                class extends BaseModel {
                    public int|EnumStrTwoValues $value;
                }, [], "Must be integer, 'one' or 'two'"],
        ]);
    });
});
