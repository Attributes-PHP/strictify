<?php

declare(strict_types=1);

namespace Attributes\Strictify\Tests\Integration;

use Attributes\Strictify\BaseModel;
use Attributes\Strictify\Exceptions\InvalidBaseModelException;
use Attributes\Strictify\Exceptions\StrictifyThrowable;
use Attributes\Strictify\Fields\Constraints\Between;
use Attributes\Strictify\Fields\Constraints\Email;
use Attributes\Strictify\Fields\Constraints\In;
use Attributes\Strictify\Fields\Constraints\Min;
use Attributes\Strictify\Fields\Constraints\Size;
use Attributes\Strictify\Fields\Dict;
use Attributes\Strictify\Fields\Intersection;
use Attributes\Strictify\Fields\Sequence;
use Attributes\Strictify\Fields\Union;
use Attributes\Strictify\Type;
use stdClass;
use TypeError;
use ValueError;

use function Attributes\Strictify\validate;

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
            #[Sequence(of: 268435965)]
            public array $items;
        };

        validate(['items' => [1]], $model);
    })->throws(
        InvalidBaseModelException::class,
        'Unsupported type value 268435965 in an Attributes\Strictify array type attribute.',
    );

    it('rejects a non-class Intersection arm', function () {
        $model = new class extends BaseModel {
            #[Intersection(Type::int)]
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

    it('does not run the constraint argument rules until the field is compiled', function () {
        $constraint = new In;

        expect($constraint->values)->toBeEmpty();
    });
});
