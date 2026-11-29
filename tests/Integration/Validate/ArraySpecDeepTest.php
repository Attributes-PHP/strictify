<?php

declare(strict_types=1);

namespace Attributes\Strictify\Tests\Integration\Validate;

use Attributes\Strictify\BaseModel;
use Attributes\Strictify\Exceptions\InvalidBaseModelException;
use Attributes\Strictify\Exceptions\ValidationException;
use Attributes\Strictify\Fields\Dict;
use Attributes\Strictify\Fields\Intersection;
use Attributes\Strictify\Fields\Sequence;
use Attributes\Strictify\Fields\Union;
use Attributes\Strictify\ModelConfigs;
use Attributes\Strictify\Tests\Models\Enums\EnumStrTwoValues;
use Attributes\Strictify\Type;
use stdClass;

use function Attributes\Strictify\validate;

describe('array spec deep branches', function () {
    it('stops at the first element error when stopAtFirstError is set', function () {
        $model = new #[ModelConfigs(stopAtFirstError: true)] class extends BaseModel {
            #[Sequence(of: Type::int)]
            public array $items;
        };

        try {
            validate(['items' => ['x', 'y', 'z']], $model);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['items.0' => ['Must be integer']]);
        }
    });

    it('collects every element error by default', function () {
        $model = new class extends BaseModel {
            #[Sequence(of: Type::int)]
            public array $items;
        };

        try {
            validate(['items' => ['x', 'y']], $model);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe([
                'items.0' => ['Must be integer'],
                'items.1' => ['Must be integer'],
            ]);
        }
    });

    it('detects duplicates after loose coercion', function () {
        $model = new #[ModelConfigs(strict: false)] class extends BaseModel {
            #[Sequence(of: Type::int, uniqueValues: true)]
            public array $items;
        };

        try {
            validate(['items' => ['1', 1]], $model);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['items' => ['Must contain only unique values']]);
        }

        expect(validate(['items' => ['1', 2]], $model)->items)->toBe([1, 2]);
    });

    it('sorts coerced values in place', function () {
        $model = new #[ModelConfigs(strict: false)] class extends BaseModel {
            #[Sequence(of: Type::int, sorted: 'asc')]
            public array $items;
        };

        expect(validate(['items' => ['3', '1', '2']], $model)->items)->toBe([1, 2, 3]);
    });

    it('accepts string and integer dict keys with a union key spec', function () {
        $model = new class extends BaseModel {
            #[Dict(key: new Union(Type::string, Type::int), of: Type::int)]
            public array $map;
        };

        expect(validate(['map' => ['a' => 1, 2 => 3]], $model)->map)->toBe(['a' => 1, 2 => 3]);
    });

    it('folds float and bool key arms into integer', function () {
        $model = new class extends BaseModel {
            #[Dict(key: Type::float, of: Type::int)]
            public array $map;
        };

        // PHP casts the 1.5 key to int 1, which the folded integer arm accepts
        expect(validate(['map' => [1.5 => 5]], $model)->map)->toBe([1 => 5]);

        try {
            validate(['map' => ['a' => 1]], $model);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['map.a' => ['Must be integer']]);
        }
    });

    it('accepts a null dict key as the empty string with a null key arm', function () {
        $model = new class extends BaseModel {
            #[Dict(key: Type::null, of: Type::int)]
            public array $map;
        };

        // PHP normalizes a null key to ""
        expect(validate(['map' => [null => 7]], $model)->map)->toBe(['' => 7]);
    });

    it('reads dict and sequence arguments positionally and by name', function () {
        $positional = new class extends BaseModel {
            #[Dict(Type::string, Type::int)]
            public array $a;

            #[Sequence(Type::int, false, false, 'asc')]
            public array $b;
        };

        expect(validate(['a' => ['x' => 1], 'b' => [2, 1]], $positional)->a)->toBe(['x' => 1]);
        expect(validate(['a' => [], 'b' => [2, 1]], $positional)->b)->toBe([1, 2]);
    });

    it('renders a combined bitmask arm as a union in element errors', function () {
        $model = new class extends BaseModel {
            #[Sequence(of: \Attributes\Strictify\T_INT | \Attributes\Strictify\T_STRING)]
            public array $items;
        };

        try {
            validate(['items' => [1.5]], $model);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['items.0' => ['Must be integer or string']]);
        }
    });

    it('accepts objects matching a class arm and rejects others', function () {
        $model = new class extends BaseModel {
            #[Sequence(of: stdClass::class)]
            public array $items;
        };

        $result = validate(['items' => [new stdClass]], $model);
        expect($result->items)->toHaveCount(1);
        expect($result->items[0])->toBeInstanceOf(stdClass::class);

        try {
            validate(['items' => ['nope']], $model);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['items.0' => ['Must be stdClass']]);
        }
    });

    it('validates intersection arms: every class must match', function () {
        $model = new class extends BaseModel {
            #[Sequence(of: new Intersection(stdClass::class))]
            public array $items;
        };

        $result = validate(['items' => [new stdClass]], $model);
        expect($result->items[0])->toBeInstanceOf(stdClass::class);

        try {
            validate(['items' => [1]], $model);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['items.0' => ['Must be stdClass']]);
        }
    });

    it('surfaces an invalid arm class as InvalidBaseModelException at validation time', function () {
        $model = new class extends BaseModel {
            #[Sequence(of: 'No\\Such\\ClassName')]
            public array $items;
        };

        validate(['items' => []], $model);
    })->throws(InvalidBaseModelException::class, 'could not be found');

    it('rejects a non-class intersection arm', function () {
        $model = new class extends BaseModel {
            #[Intersection(\Attributes\Strictify\T_INT)]
            public array $items;
        };

        validate(['items' => []], $model);
    })->throws(InvalidBaseModelException::class, 'Intersection types must be class names.');

    it('requires at least one union arm', function () {
        $model = new class extends BaseModel {
            #[Union]
            public array $items;
        };

        validate(['items' => []], $model);
    })->throws(InvalidBaseModelException::class, 'cannot be declared directly');

    it('rejects an unsupported arm object type', function () {
        $model = new class extends BaseModel {
            #[Sequence(of: new \Attributes\Strictify\Fields\Constraints\Digit)]
            public array $items;
        };

        validate(['items' => []], $model);
    })->throws(InvalidBaseModelException::class, 'Unsupported type');

    it('rejects a dict key that is a class name', function () {
        $model = new class extends BaseModel {
            #[Dict(key: stdClass::class, of: Type::int)]
            public array $map;
        };

        validate(['map' => []], $model);
    })->throws(InvalidBaseModelException::class, 'Dict key types must be integer or string');

    it('validates nested sequences with their own specs', function () {
        $model = new class extends BaseModel {
            #[Sequence(of: new Sequence(Type::int))]
            public array $matrix;
        };

        expect(validate(['matrix' => [[1, 2], [3]]], $model)->matrix)->toBe([[1, 2], [3]]);

        try {
            validate(['matrix' => [[1, 'x']]], $model);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['matrix.0.1' => ['Must be integer']]);
        }
    });

    it('coerces elements inside a sequence in loose mode', function () {
        $model = new #[ModelConfigs(strict: false)] class extends BaseModel {
            #[Sequence(of: new Union(Type::int, Type::string))]
            public array $items;
        };

        // exact matches win over coercion: '1' stays a string
        expect(validate(['items' => ['1', 2, 'x']], $model)->items)->toBe(['1', 2, 'x']);

        $model2 = new #[ModelConfigs(strict: false)] class extends BaseModel {
            #[Sequence(of: new Union(Type::int, Type::bool))]
            public array $items;
        };

        // no exact match: '1' coerces to int, 'on' to bool
        expect(validate(['items' => ['1', 'on']], $model2)->items)->toBe([1, true]);
    });

    it('coerces bool elements in loose mode', function () {
        $model = new #[ModelConfigs(strict: false)] class extends BaseModel {
            #[Sequence(of: Type::bool)]
            public array $flags;
        };

        expect(validate(['flags' => ['on', 0, 'yes']], $model)->flags)->toBe([true, false, true]);
    });

    it('reports enum class name for invalid enum elements', function () {
        $model = new class extends BaseModel {
            #[Sequence(of: EnumStrTwoValues::class)]
            public array $items;
        };

        try {
            validate(['items' => ['three']], $model);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['items.0' => ['Must be '.EnumStrTwoValues::class]]);
        }
    });

    it('validates nested models inside a sequence and nests the error paths', function () {
        $model = new class extends BaseModel {
            #[Sequence(of: ArraySpecInnerModel::class)]
            public array $items;
        };

        $ok = validate(['items' => [['n' => 1], ['n' => 2]]], $model);
        expect($ok->items[0])->toBeInstanceOf(ArraySpecInnerModel::class);
        expect($ok->items[0]->n)->toBe(1);

        try {
            validate(['items' => [['n' => 'x']]], $model);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['items.0.n' => ['Must be integer']]);
        }
    });
});

class ArraySpecInnerModel extends BaseModel
{
    public int $n;
}
