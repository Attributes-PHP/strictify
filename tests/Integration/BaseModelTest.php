<?php

declare(strict_types=1);

namespace Attributes\Strictify\Tests\Integration;

use Attributes\Strictify\BaseModel;
use Attributes\Strictify\Exceptions\MaxDepthException;
use Attributes\Strictify\Exceptions\ValidationException;
use Attributes\Strictify\Fields\Alias;
use Attributes\Strictify\Fields\Constraints\DateTime;
use Attributes\Strictify\Fields\Sequence;
use Attributes\Strictify\ModelConfigs;
use Attributes\Strictify\Tests\Models\Enums\EnumBasicTwoValues;
use Attributes\Strictify\Tests\Models\Enums\EnumIntTwoValues;
use Attributes\Strictify\Tests\Models\Enums\EnumStrTwoValues;
use ValueError;

use function Attributes\Strictify\validate;

it('BaseModel has all required methods', function () {
    $model = new class extends BaseModel {};

    expect(method_exists($model, 'beforeValidation'))->toBeTrue();
    expect(method_exists($model, 'afterValidation'))->toBeTrue();
    expect(method_exists($model, 'toDict'))->toBeTrue();
});

it('toDict returns public properties as array', function () {
    $model = new class extends BaseModel {
        public string $name;
        public int $age;
    };

    validate(['name' => 'John', 'age' => 30], $model);
    expect($model->toDict())->toBe(['name' => 'John', 'age' => 30]);
});

it('toDict uses property names by default and resolved field names with useAlias for the Alias attribute', function () {
    $model = new class extends BaseModel {
        #[Alias('user_name')]
        public string $name;
    };

    validate(['user_name' => 'John'], $model);
    expect($model->toDict())->toBe(['name' => 'John']);
    expect($model->toDict(useAlias: true))->toBe(['user_name' => 'John']);
});

it('toDict uses property names by default and resolved field names with useAlias for the aliasGenerator', function () {
    $model = new
        #[ModelConfigs(aliasGenerator: 'snake')]
        class extends BaseModel {
            public string $firstName;
            public string $lastName;
        };

    validate(['first_name' => 'John', 'last_name' => 'Doe'], $model);
    expect($model->toDict())->toBe(['firstName' => 'John', 'lastName' => 'Doe']);
    expect($model->toDict(useAlias: true))->toBe(['first_name' => 'John', 'last_name' => 'Doe']);
});

it('toDict with useAlias applies both Alias and aliasGenerator', function () {
    $model = new
        #[ModelConfigs(aliasGenerator: 'snake')]
        class extends BaseModel {
            public string $firstName;
            #[Alias('last')]
            public string $lastName;
        };

    validate(['first_name' => 'John', 'last' => 'Doe'], $model);
    expect($model->toDict())->toBe(['firstName' => 'John', 'lastName' => 'Doe']);
    expect($model->toDict(useAlias: true))->toBe(['first_name' => 'John', 'last' => 'Doe']);
});

it('toDict(useAlias: true) round-trips through validate with aliases', function () {
    $model = new
        #[ModelConfigs(aliasGenerator: 'snake')]
        class extends BaseModel {
            public string $firstName;
            #[Alias('last')]
            public string $lastName;
        };

    validate(['first_name' => 'John', 'last' => 'Doe'], $model);
    $dict = $model->toDict(useAlias: true);
    expect($dict)->toBe(['first_name' => 'John', 'last' => 'Doe']);

    $model2 = new
        #[ModelConfigs(aliasGenerator: 'snake')]
        class extends BaseModel {
            public string $firstName;
            #[Alias('last')]
            public string $lastName;
        };

    validate($dict, $model2);
    expect($model2->firstName)->toBe('John');
    expect($model2->lastName)->toBe('Doe');
});

it('toDict skips uninitialized properties', function () {
    $model = new class extends BaseModel {
        public string $name = 'default';
        public ?int $age = null;
        public string $hello;
    };

    expect($model->toDict())->toBe(['name' => 'default', 'age' => null]);

    // an uninitialized property in the middle is skipped, the later ones are kept
    $midway = new class extends BaseModel {
        public int $a;
        public string $b = 'x';
    };

    expect($midway->toDict())->toBe(['b' => 'x']);
});

it('toDict skips private/protected properties', function () {
    $model = new class extends BaseModel {
        public bool $public = true;
        private bool $private = false;
        protected bool $protected = false;
    };

    expect($model->toDict())->toBe(['public' => true]);
});

describe('toDict nulls', function () {
    it('keeps null values by default and drops them with includeNulls: false', function () {
        $model = new class extends BaseModel {
            public ?string $nick = null;
            public string $name = 'andre';
        };

        expect($model->toDict())->toBe(['nick' => null, 'name' => 'andre']);
        expect($model->toDict(includeNulls: false))->toBe(['name' => 'andre']);
        // the fourth positional argument is $includeNulls
        expect($model->toDict(false, false, 'json', false))->toBe(['name' => 'andre']);
        // php mode drops them too
        expect($model->toDict(mode: 'php', includeNulls: false))->toBe(['name' => 'andre']);
    });

    it('drops nulls of nested models under both key styles', function () {
        $inner = new class extends BaseModel {
            public ?string $note = null;

            #[Alias('public_label')]
            public string $label = 'x';
        };

        $model = new class extends BaseModel {
            public BaseModel $inner;

            public ?int $age = null;
        };
        $model->inner = $inner;

        expect($model->toDict())->toBe(['inner' => ['note' => null, 'label' => 'x'], 'age' => null]);
        expect($model->toDict(includeNulls: false))->toBe(['inner' => ['label' => 'x']]);
        expect($model->toDict(includeNulls: false, useAlias: true))->toBe(['inner' => ['public_label' => 'x']]);
    });

    it('drops a null dynamic property stored by extra: allow', function () {
        $model = new
            #[\AllowDynamicProperties]
            #[ModelConfigs(extra: 'allow')]
            class extends BaseModel {
                public string $name;
            };

        $result = validate(['name' => 'John', 'junk' => null], $model);

        expect($result->toDict())->toBe(['name' => 'John', 'junk' => null]);
        expect($result->toDict(includeNulls: false))->toBe(['name' => 'John']);
    });

    it('keeps null elements of an array, so a list keeps its shape', function () {
        $model = new class extends BaseModel {
            public array $tags = ['a', null, 'b'];
        };

        expect($model->toDict(includeNulls: false))->toBe(['tags' => ['a', null, 'b']]);
    });
});

it('toDict round-trips through validate', function () {
    $model = new class extends BaseModel {
        public string $name;
        public int $age;
    };

    validate(['name' => 'John', 'age' => 30], $model);
    $dict = $model->toDict();

    $model2 = new class extends BaseModel {
        public string $name;
        public int $age;
    };

    validate($dict, $model2);
    expect($model2->name)->toBe('John');
    expect($model2->age)->toBe(30);
});

describe('toDict converts DateTime to ISO 8601 string', function () {
    it('default', function () {
        $model = new class extends BaseModel {
            public string $name;
            #[DateTime]
            public ?\DateTime $birthday;
        };

        validate(['name' => 'John', 'birthday' => '1994-01-01T09:00:00+00:00'], $model);
        expect($model->toDict())->toBe(['name' => 'John', 'birthday' => '1994-01-01T09:00:00+00:00']);
    });

    it('Europe/London', function () {
        $model = new class extends BaseModel {
            public string $name;
            #[DateTime(timezone: 'Europe/London')]
            public ?\DateTime $birthday;
        };

        validate(['name' => 'John', 'birthday' => '1994-01-01T09:00:00+00:00'], $model);
        expect($model->toDict())->toBe(['name' => 'John', 'birthday' => '1994-01-01T09:00:00+00:00']);
    });

    it('Europe/Madrid', function () {
        $model = new class extends BaseModel {
            public string $name;
            #[DateTime(timezone: 'Europe/Madrid')]
            public ?\DateTime $birthday;
        };

        validate(['name' => 'John', 'birthday' => '1994-01-01T09:00:00+00:00'], $model);
        // Europe/Madrid is UTC+1 in January
        expect($model->toDict())->toBe(['name' => 'John', 'birthday' => '1994-01-01T10:00:00+01:00']);
    });
});

it('toDict DateTime output round-trips through validate', function () {
    $model = new class extends BaseModel {
        public ?\DateTime $birthday;
    };

    validate(['birthday' => '2000-06-15T12:30:00+02:00'], $model);
    $dict = $model->toDict();

    $model2 = new class extends BaseModel {
        public ?\DateTime $birthday;
    };

    validate($dict, $model2);
    expect($model2->birthday)->toBeInstanceOf(\DateTime::class);
    expect($model2->birthday->format('Y-m-d\\TH:i:sP'))->toBe('2000-06-15T12:30:00+02:00');
});

it('toDict supports nested models', function () {
    class User extends BaseModel
    {
        #[Alias('fullName')]
        public string $name;
        #[DateTime(timezone: 'Europe/Madrid', format: 'Y-m-d')]
        public ?string $dateAdded;
    }

    $model = new
        #[ModelConfigs(aliasGenerator: 'snake')]
        class extends BaseModel {
            public User $user;
            #[DateTime(timezone: 'Europe/London')]
            public ?\DateTime $timestamp;
        };

    $expectedResult = [
        'user' => [
            'fullName' => 'Andre',
            'dateAdded' => '2025-10-10',
        ],
        'timestamp' => '1994-01-01T09:00:00+00:00',
    ];
    validate($expectedResult, $model);
    expect($model->toDict())->toBe([
        'user' => [
            'name' => 'Andre',
            'dateAdded' => '2025-10-10',
        ],
        'timestamp' => '1994-01-01T09:00:00+00:00',
    ]);
    // the nested User has no aliasGenerator of its own, so useAlias keeps
    // its raw property names (only the #[Alias] on $name applies)
    expect($model->toDict(useAlias: true))->toBe([
        'user' => [
            'fullName' => 'Andre',
            'dateAdded' => '2025-10-10',
        ],
        'timestamp' => '1994-01-01T09:00:00+00:00',
    ]);
});

it('nested models use their own aliasGenerator with useAlias: true', function () {
    #[ModelConfigs(aliasGenerator: 'camel')]
    class CamelAddress extends BaseModel
    {
        public string $postCode;
    }

    $model = new
        #[ModelConfigs(aliasGenerator: 'snake')]
        class extends BaseModel {
            public CamelAddress $address;
        };

    // Root uses snake, nested CamelAddress uses camel (postCode stays postCode)
    $input = ['address' => ['postCode' => 'M00']];
    validate($input, $model);
    expect($model->address->postCode)->toBe('M00');
    expect($model->toDict())->toBe(['address' => ['postCode' => 'M00']]);
    expect($model->toDict(useAlias: true))->toBe(['address' => ['postCode' => 'M00']]);
});

it('toDict uses DateTime constraint format and timezone', function () {
    $model = new class extends BaseModel {
        #[DateTime(format: 'Y-m-d', timezone: 'Europe/Madrid')]
        public ?\DateTime $birthday;
    };

    validate(['birthday' => '1994-01-01'], $model);
    // Europe/Madrid is UTC+1 in January, format Y-m-d
    expect($model->toDict())->toBe(['birthday' => '1994-01-01']);
});

it('toDict uses DateTime constraint timezone with default format', function () {
    $model = new class extends BaseModel {
        #[DateTime(timezone: 'Europe/Madrid')]
        public ?\DateTime $ts;
    };

    // 1994-01-01 09:00 UTC = 1994-01-01 10:00 Europe/Madrid (UTC+1)
    validate(['ts' => '1994-01-01T09:00:00+00:00'], $model);
    expect($model->toDict())->toBe(['ts' => '1994-01-01T10:00:00+01:00']);
});

it('toDict does not mutate the original DateTime when applying constraint timezone', function () {
    $model = new class extends BaseModel {
        #[DateTime(timezone: 'Europe/Madrid')]
        public ?\DateTime $ts;
    };

    validate(['ts' => '1994-01-01T09:00:00+00:00'], $model);
    $model->toDict();
    // Original object timezone must still be +00:00
    expect($model->ts->getTimezone()->getName())->toBe('+00:00');
});

it('toDict applies the constraint timezone to an immutable DateTime', function () {
    $model = new class extends BaseModel {
        #[DateTime(timezone: 'Europe/Madrid')]
        public ?\DateTimeImmutable $ts = null;
    };

    // 1994-01-01 09:00 UTC = 1994-01-01 10:00 Europe/Madrid (UTC+1)
    $model->ts = new \DateTimeImmutable('1994-01-01T09:00:00+00:00');

    expect($model->toDict())->toBe(['ts' => '1994-01-01T10:00:00+01:00']);
    expect($model->ts->getTimezone()->getName())->toBe('+00:00');
});

it('toDict applies the constraint format to the dates of a list', function () {
    $model = new class extends BaseModel {
        #[DateTime('Y-m-d')]
        public array $dates = [];
    };

    $model->dates = [new \DateTime('1994-01-01 09:00:00'), new \DateTime('2024-02-29 10:00:00')];

    expect($model->toDict())->toBe(['dates' => ['1994-01-01', '2024-02-29']]);
});

it('DateTime format constraint enforces exact format on DateTime-typed property', function () {
    $model = new class extends BaseModel {
        #[DateTime(format: 'Y-m-d')]
        public ?\DateTime $d;
    };

    // Exact format match passes
    validate(['d' => '1994-01-01'], $model);
    expect($model->d)->toBeInstanceOf(\DateTime::class);
    expect($model->toDict())->toBe(['d' => '1994-01-01']);
});

it('DateTime format constraint rejects non-matching strings on DateTime-typed property', function () {
    $model = new class extends BaseModel {
        #[DateTime(format: 'Y-m-d')]
        public ?\DateTime $d;
    };

    validate(['d' => '1994-01-01T09:00:00+00:00'], $model);
})->throws(ValidationException::class);

it('DateTime format constraint rejects wrong date format on DateTime-typed property', function () {
    $model = new class extends BaseModel {
        #[DateTime(format: 'Y-m-d')]
        public ?\DateTime $d;
    };

    validate(['d' => '01/01/1994'], $model);
})->throws(ValidationException::class);

describe('toDict mode argument', function () {
    it('json mode (default) serializes enums to their value and DateTime to a string', function () {
        $model = new class extends BaseModel {
            public EnumStrTwoValues $str;
            public EnumIntTwoValues $int;
            public EnumBasicTwoValues $pure;
            public ?\DateTime $birthday;
        };

        validate([
            'str' => EnumStrTwoValues::Two,
            'int' => EnumIntTwoValues::Two,
            'pure' => EnumBasicTwoValues::Two,
            'birthday' => '1994-01-01T09:00:00+00:00',
        ], $model);

        $expected = [
            'str' => 'two',
            'int' => 2,
            'pure' => 'Two',
            'birthday' => '1994-01-01T09:00:00+00:00',
        ];
        expect($model->toDict())->toBe($expected);
        expect($model->toDict(mode: 'json'))->toBe($expected);
    });

    it('php mode keeps DateTime and enums as-is', function () {
        $model = new class extends BaseModel {
            public EnumStrTwoValues $str;
            public EnumIntTwoValues $int;
            public EnumBasicTwoValues $pure;
            public ?\DateTime $birthday;
        };

        validate([
            'str' => EnumStrTwoValues::Two,
            'int' => EnumIntTwoValues::Two,
            'pure' => EnumBasicTwoValues::Two,
            'birthday' => '1994-01-01T09:00:00+00:00',
        ], $model);

        $dict = $model->toDict(mode: 'php');
        expect($dict['str'])->toBe(EnumStrTwoValues::Two);
        expect($dict['int'])->toBe(EnumIntTwoValues::Two);
        expect($dict['pure'])->toBe(EnumBasicTwoValues::Two);
        expect($dict['birthday'])->toBe($model->birthday);
    });

    it('mode propagates into nested models and arrays', function () {
        class Profile extends BaseModel
        {
            public EnumStrTwoValues $level;
        }

        $model = new class extends BaseModel {
            public Profile $profile;
            #[Sequence(of: EnumIntTwoValues::class)]
            public array $scores;
        };

        validate(['profile' => ['level' => 'one'], 'scores' => [1, 2]], $model);

        expect($model->toDict(mode: 'json'))->toBe(['profile' => ['level' => 'one'], 'scores' => [1, 2]]);

        $dict = $model->toDict(mode: 'php');
        expect($dict['profile'])->toBe(['level' => EnumStrTwoValues::One]);
        expect($dict['scores'])->toBe([EnumIntTwoValues::One, EnumIntTwoValues::Two]);
    });

    it('php mode ignores DateTime constraint format and timezone, returning the object as-is', function () {
        $model = new class extends BaseModel {
            #[DateTime(format: 'Y-m-d', timezone: 'Europe/Madrid')]
            public ?\DateTime $birthday;
        };

        validate(['birthday' => '1994-01-01'], $model);

        expect($model->toDict())->toBe(['birthday' => '1994-01-01']);
        expect($model->toDict(mode: 'php')['birthday'])->toBe($model->birthday);
    });

    it('mode composes with useAlias: keys follow aliases, values follow the mode', function () {
        $model = new class extends BaseModel {
            #[Alias('user_name')]
            public string $name;
            public EnumStrTwoValues $level;
        };

        validate(['user_name' => 'John', 'level' => 'two'], $model);

        expect($model->toDict(useAlias: true))->toBe(['user_name' => 'John', 'level' => 'two']);
        expect($model->toDict(useAlias: true, mode: 'php'))->toBe([
            'user_name' => 'John',
            'level' => EnumStrTwoValues::Two,
        ]);
    });

    it('json mode uses the JsonSerializable form and recurses into it', function () {
        $inner = new class extends BaseModel {
            #[Alias('user_name')]
            public string $name;
            public EnumStrTwoValues $level;
        };
        $inner->name = 'John';
        $inner->level = EnumStrTwoValues::Two;

        $model = new class extends BaseModel {
            public mixed $payload;
        };
        $model->payload = new class($inner) implements \JsonSerializable {
            public function __construct(
                private readonly BaseModel $inner,
            ) {}

            public function jsonSerialize(): mixed
            {
                return [
                    'model' => $this->inner,
                    'when' => new \DateTime('1994-01-01T09:00:00+00:00'),
                    'level' => EnumStrTwoValues::One,
                ];
            }
        };

        expect($model->toDict())->toBe([
            'payload' => [
                'model' => ['name' => 'John', 'level' => 'two'],
                'when' => '1994-01-01T09:00:00+00:00',
                'level' => 'one',
            ],
        ]);
        expect($model->toDict(mode: 'php')['payload'])->toBe($model->payload);
    });

    it('json mode recurses plain objects through their public properties', function () {
        $model = new class extends BaseModel {
            public mixed $data;
        };

        $inner = new \stdClass;
        $inner->label = 'x';

        $model->data = new \stdClass;
        $model->data->inner = $inner;
        $model->data->level = EnumStrTwoValues::One;

        expect($model->toDict())->toBe(['data' => ['inner' => ['label' => 'x'], 'level' => 'one']]);
        expect(json_encode($model->toDict()))->toBe('{"data":{"inner":{"label":"x"},"level":"one"}}');
        expect($model->toDict(mode: 'php')['data'])->toBe($model->data);
    });

    it('json mode renders Stringable values as their string', function () {
        $model = new class extends BaseModel {
            public mixed $value;
        };

        $model->value = new class {
            public function __toString(): string
            {
                return 'rendered';
            }
        };

        expect($model->toDict())->toBe(['value' => 'rendered']);
        expect($model->toDict(mode: 'php')['value'])->toBe($model->value);
    });

    it('rejects the values json_encode cannot represent in json mode', function (mixed $value, string $reason) {
        $model = new class extends BaseModel {
            public mixed $value;
        };
        $model->value = $value;

        expect($model->toDict(...))->toThrow(ValueError::class, $reason);
    })->with([
        'nan' => [NAN, 'NAN is not representable'],
        'inf' => [INF, 'INF is not representable'],
        'negative inf' => [-INF, '-INF is not representable'],
        'resource' => [fopen('php://memory', 'r'), 'a resource is not representable'],
        'closure' => [static fn (): int => 1, 'a closure is not representable'],
    ]);

    it('keeps NAN, resources and closures as-is in php mode', function () {
        $model = new class extends BaseModel {
            public mixed $nan;
            public mixed $resource;
            public mixed $closure;
        };

        $resource = fopen('php://memory', 'r');
        $closure = static fn (): int => 1;

        $model->nan = NAN;
        $model->resource = $resource;
        $model->closure = $closure;

        $dict = $model->toDict(mode: 'php');

        expect(is_nan($dict['nan']))->toBeTrue()
            ->and($dict['resource'])
            ->toBe($resource)
            ->and($dict['closure'])
            ->toBe($closure);

        fclose($resource);
    });

    it('throws MaxDepthException when the graph contains a cycle', function () {
        $model = new class extends BaseModel {
            public mixed $child = null;
        };

        $model->child = $model;

        expect($model->toDict(...))->toThrow(MaxDepthException::class, 'Maximum serialization nesting depth');
        expect(fn () => $model->toDict(mode: 'php'))->toThrow(MaxDepthException::class);
    });

    it('rejects an unknown mode', function () {
        $model = new class extends BaseModel {
            public string $name;
        };

        validate(['name' => 'John'], $model);
        $model->toDict(mode: 'yaml');
    })->throws(ValueError::class, 'must be "json" or "php"');
});
