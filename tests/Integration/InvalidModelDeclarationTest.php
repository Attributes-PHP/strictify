<?php

declare(strict_types=1);

namespace Attributes\Strictify\Tests\Integration;

use Attributes\Strictify\BaseModel;
use Attributes\Strictify\Exceptions\InvalidBaseModelException;
use Attributes\Strictify\Exceptions\StrictifyThrowable;
use Attributes\Strictify\Fields\Constraint;
use Attributes\Strictify\Fields\Constraints\Between;
use Attributes\Strictify\Fields\Constraints\Contains;
use Attributes\Strictify\Fields\Constraints\DateTime;
use Attributes\Strictify\Fields\Constraints\Email;
use Attributes\Strictify\Fields\Constraints\In;
use Attributes\Strictify\Fields\Constraints\Max;
use Attributes\Strictify\Fields\Constraints\Min;
use Attributes\Strictify\Fields\Constraints\PrimeNumber;
use Attributes\Strictify\Fields\Constraints\Size;
use Attributes\Strictify\Fields\Constraints\Uuid;
use Attributes\Strictify\Fields\Dict;
use Attributes\Strictify\Fields\Intersection;
use Attributes\Strictify\Fields\Sequence;
use Attributes\Strictify\Fields\Union;
use Attributes\Strictify\Type;
use stdClass;
use TypeError;
use ValueError;

use function Attributes\Strictify\validate;

#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class NonNegative implements Constraint
{
    public function validate(mixed $value): bool
    {
        return is_int($value) && $value >= 0;
    }

    public function message(): string
    {
        return 'Must not be negative';
    }
}

/*
 * Attribute arguments belong to the model declaration, so a rejected argument
 * throws InvalidBaseModelException — an engine TypeError (wrong argument type
 * for the stub signature), a ValueError from a nested attribute or a custom
 * argument rule included. Constructing the same attribute object in userland
 * is not a declaration: there the engine's TypeError/ValueError still apply.
 */
describe('invalid model declarations', function () {
    it('wraps an engine argument type error', function () {
        $model = new class extends BaseModel {
            #[Min('fifteen')]
            public int $age;
        };

        expect(fn () => validate(['age' => 20], $model))->toThrow(
            InvalidBaseModelException::class,
            'Argument #1 ($value) must be of type int|float, string given',
        );
    });

    it('wraps an unsupported arm value', function () {
        $model = new class extends BaseModel {
            #[Union(Type::int, 1.5)]
            public $value;
        };

        expect(fn () => validate(['value' => 1], $model))->toThrow(InvalidBaseModelException::class, 'Argument #2');
    });

    it('wraps a class arm that cannot be resolved', function () {
        $model = new class extends BaseModel {
            #[Union('Attributes\Strictify\Tests\Integration\NoSuchClass')]
            public $value;
        };

        expect(fn () => validate(['value' => 1], $model))->toThrow(
            InvalidBaseModelException::class,
            'must be a valid class, interface or enum',
        );
    });

    it('wraps a nested attribute that fails its own constructor', function () {
        $model = new class extends BaseModel {
            #[Sequence(of: new Between('a', 'b'))]
            public array $items;
        };

        try {
            validate(['items' => [1]], $model);
            expect(false)->toBeTrue('InvalidBaseModelException expected');
        } catch (InvalidBaseModelException $e) {
            expect($e->getMessage())->toContain('must be of type int|float');
            expect($e->getCode())->toBe(0);
            expect($e->getPrevious())->toBeInstanceOf(TypeError::class);
        }
    });

    it('wraps an argument rule of a constraint', function () {
        $model = new class extends BaseModel {
            #[In]
            public string $value;
        };

        expect(fn () => validate(['value' => 'a'], $model))->toThrow(
            InvalidBaseModelException::class,
            'at least one value must be declared',
        );
    });

    it('keeps the exception inside the extension hierarchy', function () {
        $model = new class extends BaseModel {
            #[Email(domain: [])]
            public string $email;
        };

        try {
            validate(['email' => 'a@b.com'], $model);
            expect(false)->toBeTrue('InvalidBaseModelException expected');
        } catch (StrictifyThrowable $e) {
            expect($e)->toBeInstanceOf(InvalidBaseModelException::class);
        }
    });
});

/*
 * A constraint only sees the value its property's hint produced, so a pair that
 * cannot overlap is a malformed model too: the rule would fail every input.
 */
describe('constraint type-hint compatibility', function () {
    it('rejects a string constraint on a non-string property', function () {
        $model = new class extends BaseModel {
            #[Uuid]
            public int $id;
        };

        expect(fn () => validate(['id' => 1], $model))->toThrow(
            InvalidBaseModelException::class,
            'can only be declared on string properties',
        );
    });

    it('rejects a string constraint on an array property', function () {
        $model = new class extends BaseModel {
            #[Email]
            public array $emails;
        };

        expect(fn () => validate(['emails' => []], $model))->toThrow(
            InvalidBaseModelException::class,
            'can only be declared on string properties',
        );
    });

    it('rejects a numeric constraint on a string property', function () {
        $model = new class extends BaseModel {
            #[Max(10)]
            public string $code;
        };

        expect(fn () => validate(['code' => '5'], $model))->toThrow(
            InvalidBaseModelException::class,
            'can only be declared on integer or float properties',
        );
    });

    it('rejects #[PrimeNumber] on a float property', function () {
        $model = new class extends BaseModel {
            #[PrimeNumber]
            public float $divisor;
        };

        expect(fn () => validate(['divisor' => 2.0], $model))->toThrow(
            InvalidBaseModelException::class,
            'can only be declared on integer properties',
        );
    });

    it('rejects a text-or-array constraint on a numeric property', function () {
        $model = new class extends BaseModel {
            #[Size(max: 5)]
            public int $quantity;
        };

        expect(fn () => validate(['quantity' => 1], $model))->toThrow(
            InvalidBaseModelException::class,
            'can only be declared on string or array properties',
        );
    });

    it('rejects #[Contains] on a numeric property', function () {
        $model = new class extends BaseModel {
            #[Contains('a')]
            public int $tags;
        };

        expect(fn () => validate(['tags' => 1], $model))->toThrow(
            InvalidBaseModelException::class,
            'can only be declared on string or array properties',
        );
    });

    it('rejects #[DateTime] on a numeric property', function () {
        $model = new class extends BaseModel {
            #[DateTime(format: 'Y-m-d')]
            public int $at;
        };

        expect(fn () => validate(['at' => 1], $model))->toThrow(
            InvalidBaseModelException::class,
            'can only be declared on string, array or object properties',
        );
    });

    it('rejects #[In] whose declared values the hint can never produce', function () {
        $model = new class extends BaseModel {
            #[In(1, 2)]
            public float $ratio;
        };

        expect(fn () => validate(['ratio' => 1.0], $model))->toThrow(
            InvalidBaseModelException::class,
            'can only be declared on integer properties',
        );
    });

    it('rejects #[In] on a boolean property when no declared value is a boolean', function () {
        $model = new class extends BaseModel {
            #[In('a', 'b')]
            public bool $flag;
        };

        expect(fn () => validate(['flag' => true], $model))->toThrow(
            InvalidBaseModelException::class,
            'can only be declared on string properties',
        );
    });

    it('names the attribute, the model and the property', function () {
        $model = new class extends BaseModel {
            #[Uuid]
            public int $id;
        };

        try {
            validate(['id' => 1], $model);
            expect(false)->toBeTrue('InvalidBaseModelException expected');
        } catch (InvalidBaseModelException $e) {
            expect($e->getMessage())->toContain('Attribute "Attributes\\Strictify\\Fields\\Constraints\\Uuid" on ');
            expect($e->getMessage())->toContain('::$id can only be declared on string properties');
        }
    });

    it('keeps rejecting on every call until the declaration is fixed', function () {
        $model = new class extends BaseModel {
            #[Uuid]
            public int $id;
        };

        expect(fn () => validate(['id' => 1], $model))->toThrow(InvalidBaseModelException::class);
        expect(fn () => validate(['id' => 1], $model))->toThrow(InvalidBaseModelException::class);
    });

    it('accepts the hints a constraint can check', function () {
        $model = new class extends BaseModel {
            #[Uuid]
            public string $id;

            #[Max(10)]
            public string|int $count;

            #[Size(max: 3)]
            public ?array $tags = null;

            #[DateTime(format: 'Y-m-d')]
            public ?\DateTime $at = null;

            #[In(1, 2)]
            public int|float $ratio;

            #[Uuid]
            public $untyped;

            #[Uuid]
            public mixed $anything;
        };

        $validated = validate([
            'id' => '123e4567-e89b-12d3-a456-426614174000',
            'count' => 5,
            'tags' => ['a'],
            'at' => '1994-01-01',
            'ratio' => 2,
            'untyped' => '123e4567-e89b-12d3-a456-426614174000',
            'anything' => '123e4567-e89b-12d3-a456-426614174000',
        ], $model);

        expect($validated->count)->toBe(5);
        expect($validated->ratio)->toBe(2);
    });

    it('leaves the userland constraints unchecked', function () {
        $model = new class extends BaseModel {
            #[NonNegative]
            public int $age;
        };

        expect(validate(['age' => 5], $model)->age)->toBe(5);
    });
});

describe('invalid array spec declarations', function () {
    it('wraps an unsupported arm object with the original code and previous exception', function () {
        $model = new class extends BaseModel {
            #[Sequence(of: new stdClass)]
            public array $items;
        };

        try {
            validate(['items' => []], $model);
            expect(false)->toBeTrue('InvalidBaseModelException expected');
        } catch (InvalidBaseModelException $e) {
            expect($e->getMessage())->toBe(
                'Unsupported type "stdClass" in an Attributes\Strictify array type attribute.',
            );
            expect($e->getCode())->toBe(0);
            expect($e->getPrevious())->toBeInstanceOf(ValueError::class);
        }
    });

    it('rejects a zero type mask in an arm', function () {
        $model = new class extends BaseModel {
            #[Sequence(of: 0)]
            public array $items;
        };

        validate(['items' => [1]], $model);
    })->throws(
        InvalidBaseModelException::class,
        'Unsupported type value 0 in an Attributes\Strictify array type attribute.',
    );

    it('rejects a type mask with foreign bits', function () {
        $model = new class extends BaseModel {
            #[Sequence(of: 268_435_965)]
            public array $items;
        };

        validate(['items' => [1]], $model);
    })->throws(
        InvalidBaseModelException::class,
        'Unsupported type value 268435965 in an Attributes\Strictify array type attribute.',
    );

    it('rejects a non-class Intersection arm', function () {
        $model = new class extends BaseModel {
            #[Intersection(Type::int, stdClass::class)]
            public array $items;
        };

        validate(['items' => []], $model);
    })->throws(InvalidBaseModelException::class, 'Intersection types must be class names.');

    it('rejects a dict declaration without both key and of', function () {
        $model = new class extends BaseModel {
            #[Dict(of: Type::int)]
            public array $map;
        };

        validate(['map' => []], $model);
    })->throws(InvalidBaseModelException::class, 'must declare both key and of types');

    it('rejects a reference to the attribute declared on the same property', function () {
        $model = new class extends BaseModel {
            #[Sequence(of: Sequence::class)]
            public array $items;
        };

        validate(['items' => []], $model);
    })->throws(InvalidBaseModelException::class, 'references itself');

    it('rejects a reference to an attribute not declared on the property', function () {
        $model = new class extends BaseModel {
            #[Sequence(of: Dict::class)]
            public array $items;
        };

        validate(['items' => []], $model);
    })->throws(InvalidBaseModelException::class, 'references an attribute not declared on the property');

    it('rejects an invalid $sorted direction declared on the attribute', function () {
        $model = new class extends BaseModel {
            #[Sequence(of: Type::int, sorted: 'sideways')]
            public array $items;
        };

        validate(['items' => [1]], $model);
    })->throws(
        InvalidBaseModelException::class,
        'must declare $sorted as "asc", "ASC", "desc", "DESC" or null, sideways given.',
    );

    it('reports the looked-up names for an unresolvable arm', function () {
        $model = new class extends BaseModel {
            #[Sequence(of: 'NoSuchArm')]
            public array $items;
        };

        try {
            validate(['items' => []], $model);
            expect(false)->toBeTrue('InvalidBaseModelException expected');
        } catch (InvalidBaseModelException $e) {
            $ns = (new \ReflectionClass($model::class))->getNamespaceName();

            expect($e->getMessage())->toBe(sprintf(
                'Type "NoSuchArm" for property "items" of class "%s" could not be found: looked for "%s" and "NoSuchArm".',
                $model::class,
                $ns.'\NoSuchArm',
            ));
        }
    });
});

describe('constructing an attribute outside a model', function () {
    it('keeps the engine TypeError for a wrong argument type', function () {
        expect(fn () => new Size('x'))->toThrow(TypeError::class);
    });

    it('keeps the engine TypeError for an unsupported arm', function () {
        expect(fn () => new Union(1.5))->toThrow(TypeError::class);
    });

    it('keeps the engine ValueError for an unresolvable class arm', function () {
        expect(fn () => new Union('Attributes\Strictify\Tests\Integration\NoSuchClass'))->toThrow(ValueError::class);
    });
});
