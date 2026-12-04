<?php

declare(strict_types=1);

namespace Attributes\Strictify\Tests\Integration\Validate;

use Attributes\Strictify\BaseModel;
use Attributes\Strictify\ErrorTranslator;
use Attributes\Strictify\Exceptions\InvalidBaseModelException;
use Attributes\Strictify\Exceptions\ValidationException;
use Attributes\Strictify\Fields\Constraints\Regex;
use Attributes\Strictify\ModelConfigs;
use DateTime;

use function Attributes\Strictify\validate;

class OptionsInnerModel extends BaseModel
{
    public string $street;
}

#[ModelConfigs(extra: 'forbid')]
class OptionsForbidInnerModel extends BaseModel
{
    public string $street;
}

#[ModelConfigs(extra: 'allow')]
class OptionsAllowParentModel extends BaseModel
{
    public int $count;
    public string $label;
    public string $firstName;
}

class OptionsPlainInnerModel extends BaseModel
{
    public int $count;
    public string $label;
    public string $firstName;
}

#[ModelConfigs(strict: false, strToLower: true, aliasGenerator: 'snake')]
class OptionsConfigParentModel extends BaseModel
{
    public int $count;
    public string $label;
    public string $firstName;
}

class OptionsConfigChildModel extends OptionsConfigParentModel {}

#[ModelConfigs(strict: true)]
class OptionsStrictChildModel extends OptionsConfigParentModel {}

#[\AllowDynamicProperties]
class OptionsDynamicInnerModel extends BaseModel
{
    public string $street;
}

afterEach(function () {
    ErrorTranslator::set(fn (?string $key, string $message): ?string => null);
});

describe('ModelConfigs extra option', function () {
    it('ignores unknown keys by default (null extra resolves to ignore without #[AllowDynamicProperties])', function () {
        $model = new class extends BaseModel {
            public string $name;
        };

        $result = validate(['name' => 'John', 'junk' => 1], $model);
        expect($result->name)->toBe('John')
            ->and(property_exists($result, 'junk'))
            ->toBeFalse();
    });

    it('resolves a null extra to allow and stores unknown keys for classes with #[AllowDynamicProperties]', function () {
        $model = new
            #[\AllowDynamicProperties]
            class extends BaseModel {
                public string $name;
            };

        $result = validate(['name' => 'John', 'junk' => 1, 'tags' => ['a']], $model);
        expect($result->name)->toBe('John')
            ->and($result->junk)
            ->toBe(1)
            ->and($result->tags)
            ->toBe(['a']);
    });

    it('lets an explicit extra=ignore win over #[AllowDynamicProperties]', function () {
        $model = new
            #[\AllowDynamicProperties]
            #[ModelConfigs(extra: 'ignore')]
            class extends BaseModel {
                public string $name;
            };

        $result = validate(['name' => 'John', 'junk' => 1], $model);
        expect($result->name)->toBe('John')
            ->and(property_exists($result, 'junk'))
            ->toBeFalse();
    });

    it('stores unknown keys as dynamic properties with extra=allow', function () {
        $model = new
            #[\AllowDynamicProperties]
            #[ModelConfigs(extra: 'allow')]
            class extends BaseModel {
                public string $name;
            };

        $result = validate(['name' => 'John', 'junk' => 1], $model);
        expect($result->name)->toBe('John')
            ->and($result->junk)
            ->toBe(1)
            ->and($result->toDict())
            ->toBe(['name' => 'John', 'junk' => 1]);
    });

    it('does not store integer keys or declared property names with extra=allow', function () {
        $model = new
            #[\AllowDynamicProperties]
            #[ModelConfigs(extra: 'allow', aliasGenerator: 'snake')]
            class extends BaseModel {
                public string $firstName;
            };

        $result = validate(['first_name' => 'John', 'firstName' => 'Doe', 5 => 'x', 'junk' => 1], $model);
        expect($result->firstName)->toBe('John')
            ->and($result->junk)
            ->toBe(1)
            ->and(property_exists($result, '5'))
            ->toBeFalse()
            // a dynamic property keeps its own name: it has no alias to resolve
            ->and($result->toDict(useAlias: true))
            ->toBe(['first_name' => 'John', 'junk' => 1]);
    });

    it('exposes the resolved extra to hooks via getExtra()', function () {
        $allowed = new
            #[\AllowDynamicProperties]
            class extends BaseModel {
                public string $name;

                public ?string $seenExtra = null;

                protected function beforeValidation(array $rawData, ModelConfigs $configs): array
                {
                    $this->seenExtra = $configs->getExtra();

                    return $rawData;
                }
            };

        validate(['name' => 'John', 'junk' => 1], $allowed);
        expect($allowed->seenExtra)->toBe('allow');

        $ignored = new class extends BaseModel {
            public string $name;

            public ?string $seenExtra = null;

            protected function beforeValidation(array $rawData, ModelConfigs $configs): array
            {
                $this->seenExtra = $configs->getExtra();

                return $rawData;
            }
        };

        validate(['name' => 'John', 'junk' => 1], $ignored);
        expect($ignored->seenExtra)->toBe('ignore');
    });

    it('resolves a null extra against each nested model class own #[AllowDynamicProperties] flag', function () {
        $model = new class extends BaseModel {
            public string $name;

            public OptionsDynamicInnerModel $addr;
        };

        $result = validate(['name' => 'J', 'addr' => ['street' => 's', 'zip' => '1']], $model);
        expect($result->addr->street)->toBe('s')
            ->and($result->addr->zip)
            ->toBe('1');
    });

    it(
        'resolves null extra to ignore in a nested model without #[AllowDynamicProperties], even when the root allows dynamic properties',
        function () {
            $model = new
                #[\AllowDynamicProperties]
                class extends BaseModel {
                    public string $name;

                    public OptionsInnerModel $addr;
                };

            $result = validate(['name' => 'J', 'junk' => 1, 'addr' => ['street' => 's', 'zip' => '1']], $model);
            expect($result->junk)->toBe(1)
                ->and(property_exists($result->addr, 'zip'))
                ->toBeFalse();
        },
    );

    it('reports every unknown key with extra=forbid', function () {
        $model = new
            #[ModelConfigs(extra: 'forbid')]
            class extends BaseModel {
                public string $name;
            };

        try {
            validate(['name' => 'John', 'junk' => 1, 'extra2' => 2], $model);
            expect(false)->toBeTrue();
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe([
                'junk' => ['Extra inputs are not permitted'],
                'extra2' => ['Extra inputs are not permitted'],
            ]);
        }
    });

    it('reports integer keys with extra=forbid', function () {
        $model = new
            #[ModelConfigs(extra: 'forbid')]
            class extends BaseModel {
                public string $name;
            };

        try {
            validate(['name' => 'John', 5 => 'x'], $model);
            expect(false)->toBeTrue();
        } catch (ValidationException $e) {
            $errors = $e->getErrors();
            expect($errors)->toHaveCount(1)
                ->and((string) array_key_first($errors))
                ->toBe('5')
                ->and(array_values($errors)[0])
                ->toBe(['Extra inputs are not permitted']);
        }
    });

    it('treats generated alias keys as known with extra=forbid', function () {
        $model = new
            #[ModelConfigs(extra: 'forbid', aliasGenerator: 'snake')]
            class extends BaseModel {
                public string $firstName;
            };

        $result = validate(['first_name' => 'John'], $model);
        expect($result->firstName)->toBe('John');

        try {
            validate(['first_name' => 'John', 'lastName' => 'Doe'], $model);
            expect(false)->toBeTrue();
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['lastName' => ['Extra inputs are not permitted']]);
        }
    });

    it('reports nested unknown keys under dot paths when the nested model forbids extra too', function () {
        $model = new
            #[ModelConfigs(extra: 'forbid')]
            class extends BaseModel {
                public string $name;

                public OptionsForbidInnerModel $addr;
            };

        try {
            validate(['name' => 'J', 'addr' => ['street' => 's', 'zip' => '1'], 'top' => 1], $model);
            expect(false)->toBeTrue();
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe([
                'addr.zip' => ['Extra inputs are not permitted'],
                'top' => ['Extra inputs are not permitted'],
            ]);
        }
    });

    it('does not report nested unknown keys when only the root sets extra=forbid', function () {
        $model = new
            #[ModelConfigs(extra: 'forbid')]
            class extends BaseModel {
                public string $name;

                public OptionsInnerModel $addr;
            };

        try {
            validate(['name' => 'J', 'addr' => ['street' => 's', 'zip' => '1'], 'top' => 1], $model);
            expect(false)->toBeTrue();
        } catch (ValidationException $e) {
            // the nested model resolves its own configs: null extra -> ignore
            expect($e->getErrors())->toBe(['top' => ['Extra inputs are not permitted']]);
        }
    });

    it('reports only the first unknown key with extra=forbid and stopAtFirstError', function () {
        $model = new
            #[ModelConfigs(extra: 'forbid', stopAtFirstError: true)]
            class extends BaseModel {
                public string $name;
            };

        try {
            validate(['name' => 'J', 'a' => 1, 'b' => 2], $model);
            expect(false)->toBeTrue();
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['a' => ['Extra inputs are not permitted']]);
        }
    });

    it('treats #[Alias] names as known and the property name as extra with extra=forbid', function () {
        $model = new
            #[ModelConfigs(extra: 'forbid')]
            class extends BaseModel {
                #[\Attributes\Strictify\Fields\Alias('user_name')]
                public string $name;
            };

        $result = validate(['user_name' => 'John'], $model);
        expect($result->name)->toBe('John');

        try {
            validate(['user_name' => 'John', 'name' => 'Doe'], $model);
            expect(false)->toBeTrue();
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['name' => ['Extra inputs are not permitted']]);
        }
    });

    it('does not report missing keys of default-valued properties with extra=forbid', function () {
        $model = new
            #[ModelConfigs(extra: 'forbid')]
            class extends BaseModel {
                public string $name = 'anon';
            };

        $result = validate([], $model);
        expect($result->name)->toBe('anon');

        try {
            validate(['junk' => 1], $model);
            expect(false)->toBeTrue();
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['junk' => ['Extra inputs are not permitted']]);
        }
    });

    it('throws InvalidBaseModelException for an invalid extra value', function () {
        $model = new
            #[ModelConfigs(extra: 'invalid')]
            class extends BaseModel {
                public string $name;
            };

        validate(['name' => 'John'], $model);
    })->throws(InvalidBaseModelException::class, 'ignore, forbid, allow');

    it('translates the extra error with the "extra" key', function () {
        ErrorTranslator::set(
            fn (?string $key, string $message): ?string => $key === 'extra'
                ? 'Campo extra não permitido: {field}'
                : null,
        );

        $model = new
            #[ModelConfigs(extra: 'forbid')]
            class extends BaseModel {
                public string $name;
            };

        try {
            validate(['name' => 'John', 'junk' => 1], $model);
            expect(false)->toBeTrue();
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['junk' => ['Campo extra não permitido: junk']]);
        }
    });
});

describe('ModelConfigs string normalization options', function () {
    it('lowercases string values with strToLower', function () {
        $model = new
            #[ModelConfigs(strToLower: true)]
            class extends BaseModel {
                public string $name;
            };

        expect(validate(['name' => 'JOHN Doe'], $model)->name)->toBe('john doe');
    });

    it('uppercases string values with strToUpper, winning over strToLower', function () {
        $model = new
            #[ModelConfigs(strToUpper: true)]
            class extends BaseModel {
                public string $name;
            };

        expect(validate(['name' => 'john'], $model)->name)->toBe('JOHN');

        $both = new
            #[ModelConfigs(strToLower: true, strToUpper: true)]
            class extends BaseModel {
                public string $name;
            };

        expect(validate(['name' => 'John'], $both)->name)->toBe('JOHN');
    });

    it('trims string values with stripWhitespace', function () {
        $model = new
            #[ModelConfigs(stripWhitespace: true)]
            class extends BaseModel {
                public string $name;
            };

        expect(validate(['name' => "  John\t\n"], $model)->name)->toBe('John');
    });

    it('combines stripWhitespace and strToLower', function () {
        $model = new
            #[ModelConfigs(stripWhitespace: true, strToLower: true)]
            class extends BaseModel {
                public string $name;

                public int $age;
            };

        $result = validate(['name' => '  JOHN DOE  ', 'age' => 30], $model);
        expect($result->name)->toBe('john doe')->and($result->age)->toBe(30);
    });

    it('normalizes before constraints run', function () {
        $model = new
            #[ModelConfigs(strToLower: true)]
            class extends BaseModel {
                #[Regex('/^[a-z ]+$/')]
                public string $slug;
            };

        expect(validate(['slug' => 'ABC DEF'], $model)->slug)->toBe('abc def');
    });

    it('does not touch non-string values', function () {
        $model = new
            #[ModelConfigs(strToLower: true, strToUpper: true, stripWhitespace: true)]
            class extends BaseModel {
                public int $age;

                public array $tags;
            };

        $result = validate(['age' => 30, 'tags' => ['A', 'B']], $model);
        expect($result->age)->toBe(30)->and($result->tags)->toBe(['A', 'B']);
    });

    it('does not transform strings bound for non-string hints like DateTime', function () {
        $model = new
            #[ModelConfigs(strToLower: true)]
            class extends BaseModel {
                public ?DateTime $birthday;
            };

        $result = validate(['birthday' => '1994-01-01T09:00:00+00:00'], $model);
        expect($result->birthday->format('c'))->toBe('1994-01-01T09:00:00+00:00');
    });

    it('transforms string arms of union types only', function () {
        $model = new
            #[ModelConfigs(strToLower: true)]
            class extends BaseModel {
                public string|int $value;
            };

        expect(validate(['value' => 'ABC'], $model)->value)->toBe('abc')
            ->and(validate(['value' => 42], $model)->value)
            ->toBe(42);
    });

    it('transforms strings of untyped properties', function () {
        $model = new
            #[ModelConfigs(strToUpper: true)]
            class extends BaseModel {
                public mixed $value;
            };

        expect(validate(['value' => 'abc'], $model)->value)->toBe('ABC');
    });

    it('applies in loose mode as well', function () {
        $model = new
            #[ModelConfigs(strict: false, stripWhitespace: true, strToLower: true)]
            class extends BaseModel {
                public string $name;
            };

        expect(validate(['name' => '  JOHN  '], $model)->name)->toBe('john');
    });
});

describe('ModelConfigs inheritance', function () {
    it('inherits ModelConfigs from a parent class', function () {
        // strict: false, strToLower and aliasGenerator: 'snake' come from the parent class
        $result = validate(['count' => '5', 'label' => 'ABC', 'first_name' => 'John'], new OptionsConfigChildModel);
        expect($result->count)->toBe(5)
            ->and($result->label)
            ->toBe('abc')
            ->and($result->firstName)
            ->toBe('john'); // strToLower is inherited too
    });

    it('lets a child class override the parent ModelConfigs entirely', function () {
        // the child's own attribute wins: strict mode back on, no generator, no strToLower
        $result = validate(['count' => 5, 'label' => 'ABC', 'firstName' => 'John'], new OptionsStrictChildModel);
        expect($result->label)->toBe('ABC');

        try {
            validate(['count' => '5', 'label' => 'ABC', 'firstName' => 'John'], new OptionsStrictChildModel);
            expect(false)->toBeTrue('ValidationException expected');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['count' => ['Must be integer']]);
        }
    });

    it('never inherits the enclosing model ModelConfigs into a nested model', function () {
        $model = new
            #[ModelConfigs(strict: false, strToLower: true, aliasGenerator: 'snake')]
            class extends BaseModel {
                public string $title;

                public OptionsPlainInnerModel $inner;
            };

        // the root is loose, lowercases strings and expects snake_case keys;
        // the nested model keeps its own defaults
        $result = validate([
            'title' => 'HELLO',
            'inner' => ['count' => 5, 'label' => 'ABC', 'firstName' => 'John'],
        ], $model);
        expect($result->title)->toBe('hello')->and($result->inner->label)->toBe('ABC');

        // the nested model is strict: a numeric string is rejected there
        // while the root would coerce it
        try {
            validate(['title' => 5, 'inner' => ['count' => '5', 'label' => 'ABC', 'firstName' => 'John']], $model);
            expect(false)->toBeTrue('ValidationException expected');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['inner.count' => ['Must be integer']]);
        }

        // the nested model expects raw property names, not the root snake_case
        try {
            validate(['title' => 'x', 'inner' => ['count' => 5, 'label' => 'ABC', 'first_name' => 'John']], $model);
            expect(false)->toBeTrue('ValidationException expected');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['inner.firstName' => ['Field is required']]);
        }
    });
});

describe('ModelConfigs option types', function () {
    it('rejects a non-boolean value for strict', function () {
        $model = new
            #[ModelConfigs(strict: 1)]
            class extends BaseModel {
                public string $value = '';
            };

        expect(fn () => validate(['value' => 'x'], $model))
            ->toThrow(InvalidBaseModelException::class, 'Argument #6 ($strict) must be of type bool, int given');
    });

    it('rejects a truthy string for strToLower', function () {
        $model = new
            #[ModelConfigs(strToLower: 'yes')]
            class extends BaseModel {
                public string $value = '';
            };

        expect(fn () => validate(['value' => 'x'], $model))
            ->toThrow(InvalidBaseModelException::class, 'Argument #2 ($strToLower) must be of type bool, string given');
    });

    it('rejects a falsy integer for stopAtFirstError', function () {
        $model = new
            #[ModelConfigs(stopAtFirstError: 0)]
            class extends BaseModel {
                public string $value = '';
            };

        expect(fn () => validate(['value' => 'x'], $model))
            ->toThrow(
                InvalidBaseModelException::class,
                'Argument #7 ($stopAtFirstError) must be of type bool, int given',
            );
    });

    it('rejects a non-string value for aliasGenerator', function () {
        $model = new
            #[ModelConfigs(aliasGenerator: 1)]
            class extends BaseModel {
                public string $value = '';
            };

        expect(fn () => validate(['value' => 'x'], $model))
            ->toThrow(
                InvalidBaseModelException::class,
                'Argument #1 ($aliasGenerator) must be of type ?string, int given',
            );
    });

    it('rejects a boolean for extra', function () {
        $model = new
            #[ModelConfigs(extra: true)]
            class extends BaseModel {
                public string $value = '';
            };

        expect(fn () => validate(['value' => 'x'], $model))
            ->toThrow(InvalidBaseModelException::class, 'Argument #5 ($extra) must be of type ?string, true given');
    });

    it('keeps failing on a bad option instead of caching a partial parse', function () {
        $model = new
            #[ModelConfigs(strict: 'false')]
            class extends BaseModel {
                public string $value = '';
            };

        expect(fn () => validate(['value' => 'x'], $model))->toThrow(InvalidBaseModelException::class)
            ->and(fn () => validate(['value' => 'x'], $model))
            ->toThrow(InvalidBaseModelException::class);
    });
});

describe('ModelConfigs inheritance scope', function () {
    it('does not merge the options a child omits from its own declaration', function () {
        // the child declares extra only: strict/lowercase/snake keys of the
        // parent are not carried over, the defaults apply
        $child = new
            #[ModelConfigs(extra: 'forbid')]
            class extends OptionsConfigParentModel {
                public string $label2;
            };

        expect(fn () => validate(['count' => '5', 'label' => 'ABC', 'first_name' => 'John', 'label2' => 'XYZ'], $child))
            ->toThrow(ValidationException::class);

        $result = validate(['count' => 5, 'label' => 'ABC', 'firstName' => 'John', 'label2' => 'XYZ'], $child);

        expect($result->label)->toBe('ABC')
            ->and($result->firstName)
            ->toBe('John')
            ->and($result->label2)
            ->toBe('XYZ');
    });

    it('inherits an extra the parent declared explicitly', function () {
        $seenExtra = null;
        $model = new class($seenExtra) extends OptionsAllowParentModel {
            public function __construct(
                protected mixed &$captured,
            ) {}

            protected function beforeValidation(array $rawData, ModelConfigs $configs): array
            {
                $this->captured = $configs->getExtra();

                return $rawData;
            }
        };

        validate(['count' => 5, 'label' => 'ABC', 'firstName' => 'John'], $model);

        expect($seenExtra)->toBe('allow');
    });

    it('resolves a null extra against the child class own #[AllowDynamicProperties] flag', function () {
        $seenExtra = null;
        $model = new
            #[\AllowDynamicProperties]
            class($seenExtra) extends OptionsConfigParentModel {
                public function __construct(
                    protected mixed &$captured,
                ) {}

                protected function beforeValidation(array $rawData, ModelConfigs $configs): array
                {
                    $this->captured = $configs->getExtra();

                    return $rawData;
                }
            };

        validate(['count' => 5, 'label' => 'ABC', 'first_name' => 'John'], $model);

        expect($seenExtra)->toBe('allow');
    });

    it('resolves extra per class when no ancestor declared it', function () {
        $seenExtra = null;
        $model = new class($seenExtra) extends OptionsPlainInnerModel {
            public function __construct(
                protected mixed &$captured,
            ) {}

            protected function beforeValidation(array $rawData, ModelConfigs $configs): array
            {
                $this->captured = $configs->getExtra();

                return $rawData;
            }
        };

        validate(['count' => 5, 'label' => 'ABC', 'firstName' => 'John'], $model);

        expect($seenExtra)->toBe('ignore');
    });
});

describe('ModelConfigs extra: allow', function () {
    it('writes unknown keys through the engine property path', function () {
        $model = new
            #[ModelConfigs(extra: 'allow')]
            class extends BaseModel {
                public string $name;
            };

        $notices = [];
        set_error_handler(function (int $no, string $message) use (&$notices) {
            $notices[] = $message;

            return true;
        });

        try {
            $result = validate(['name' => 'John', 'junk' => 1], $model);
        } finally {
            restore_error_handler();
        }

        expect($notices)->toHaveCount(1)
            ->and($notices[0])
            ->toContain('::$junk is deprecated')
            ->and($result->junk)
            ->toBe(1);
    });
});

describe('ModelConfigs option casing', function () {
    it('accepts an uppercase alias generator', function () {
        $model = new
            #[ModelConfigs(aliasGenerator: 'SNAKE')]
            class extends BaseModel {
                public string $firstName;
            };

        expect(validate(['first_name' => 'ada'], $model)->firstName)->toBe('ada');
    });

    it('accepts an uppercase extra mode', function () {
        $model = new
            #[ModelConfigs(extra: 'FORBID')]
            class extends BaseModel {
                public int $x;
            };

        try {
            validate(['x' => 1, 'zzz' => 2], $model);
            expect(false)->toBeTrue();
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['zzz' => ['Extra inputs are not permitted']]);
        }
    });
});
