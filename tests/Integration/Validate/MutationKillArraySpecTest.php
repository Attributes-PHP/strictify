<?php

declare(strict_types=1);

namespace Attributes\Strictify\Tests\Integration\Validate;

use Attributes\Strictify\BaseModel;
use Attributes\Strictify\Exceptions\InvalidBaseModelException;
use Attributes\Strictify\Exceptions\ValidationException;
use Attributes\Strictify\Fields\Constraints\Between;
use Attributes\Strictify\Fields\Dict;
use Attributes\Strictify\Fields\Sequence;
use Attributes\Strictify\ModelConfigs;
use Attributes\Strictify\Type;

use function Attributes\Strictify\validate;

/*
 * Tests targeting the escaped mutation lines in ArraySpecValidator and the
 * nested error paths of ErrorMessages (see the Mutation CI log).
 */

describe('dict key errors', function () {
    it('reports only the first bad key with stopAtFirstError', function () {
        $model = new #[ModelConfigs(stopAtFirstError: true)] class extends BaseModel {
            #[Dict(key: Type::string, of: Type::int)]
            public array $map;
        };

        try {
            validate(['map' => ['a' => 1, 2 => 'x', 'b' => 'y']], $model);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['map.2' => ['Must be string']]);
        }
    });

    it('collects key and value errors without stopAtFirstError', function () {
        $model = new class extends BaseModel {
            #[Dict(key: Type::string, of: Type::int)]
            public array $map;
        };

        try {
            validate(['map' => ['a' => 1, 2 => 'x', 'b' => 'y']], $model);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe([
                'map.2' => ['Must be string'],
                'map.b' => ['Must be integer'],
            ]);
        }
    });

    it('reports a non-string dict key when the key arm is int only', function () {
        $model = new class extends BaseModel {
            #[Dict(key: Type::int, of: Type::int)]
            public array $map;
        };

        try {
            validate(['map' => ['a' => 1]], $model);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['map.a' => ['Must be integer']]);
        }
    });

    it('reads dict arguments mixed positionally and by name', function () {
        $model = new class extends BaseModel {
            #[Dict(Type::string, of: Type::int, uniqueValues: true)]
            public array $map;
        };

        expect(validate(['map' => ['a' => 1, 'b' => 2]], $model)->map)->toBe(['a' => 1, 'b' => 2]);

        try {
            validate(['map' => ['a' => 1, 'b' => 1]], $model);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['map' => ['Must contain only unique values']]);
        }

        try {
            validate(['map' => ['a' => 1, 2 => 3]], $model);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['map.2' => ['Must be string']]);
        }
    });

    it('rejects a dict declaration without both key and of', function () {
        $model = new class extends BaseModel {
            #[Dict(of: Type::int)]
            public array $map;
        };

        validate(['map' => []], $model);
    })->throws(InvalidBaseModelException::class, 'must declare both key and of types');
});

describe('sequence sequential key gaps', function () {
    it('reports only the out-of-order key', function () {
        $model = new class extends BaseModel {
            #[Sequence(of: Type::int)]
            public array $items;
        };

        try {
            validate(['items' => [0 => 1, 1 => 2, 3 => 3]], $model);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe([
                'items.3' => ['Must be a sequential list (keys 0, 1, 2, ...)'],
            ]);
        }
    });

    it('collects every gap by default and stops at the first with stopAtFirstError', function () {
        $all = new class extends BaseModel {
            #[Sequence(of: Type::int)]
            public array $items;
        };

        try {
            validate(['items' => [0 => 1, 2 => 2, 3 => 3]], $all);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe([
                'items.2' => ['Must be a sequential list (keys 0, 1, 2, ...)'],
                'items.3' => ['Must be a sequential list (keys 0, 1, 2, ...)'],
            ]);
        }

        $first = new #[ModelConfigs(stopAtFirstError: true)] class extends BaseModel {
            #[Sequence(of: Type::int)]
            public array $items;
        };

        try {
            validate(['items' => [0 => 1, 2 => 2, 3 => 3]], $first);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe([
                'items.2' => ['Must be a sequential list (keys 0, 1, 2, ...)'],
            ]);
        }
    });

    it('accepts a non-list array when sequential is false', function () {
        $model = new class extends BaseModel {
            #[Sequence(of: Type::int, sequential: false)]
            public array $items;
        };

        expect(validate(['items' => [5 => 1, 2 => 2]], $model)->items)->toBe([5 => 1, 2 => 2]);
    });
});

describe('sequence sorting branches', function () {
    it('does not sort when no sorted flag is declared', function () {
        $model = new #[ModelConfigs(strict: false)] class extends BaseModel {
            #[Sequence(of: Type::int)]
            public array $items;
        };

        expect(validate(['items' => ['1', '2']], $model)->items)->toBe([1, 2]);
        expect(validate(['items' => ['2', '1']], $model)->items)->toBe([2, 1]);
    });

    it('sorts descending', function () {
        $model = new #[ModelConfigs(strict: false)] class extends BaseModel {
            #[Sequence(of: Type::int, sorted: 'desc')]
            public array $items;
        };

        expect(validate(['items' => ['1', '3', '2']], $model)->items)->toBe([3, 2, 1]);
    });

    it('accepts an uppercase ASC direction', function () {
        $model = new #[ModelConfigs(strict: false)] class extends BaseModel {
            #[Sequence(of: Type::int, sorted: 'ASC')]
            public array $items;
        };

        expect(validate(['items' => ['2', '1']], $model)->items)->toBe([1, 2]);
    });

    it('rejects an invalid sorted direction declared on the attribute', function () {
        $model = new class extends BaseModel {
            #[Sequence(of: Type::int, sorted: 'sideways')]
            public array $items;
        };

        validate(['items' => [1]], $model);
    })->throws(InvalidBaseModelException::class, 'must declare $sorted as "asc", "ASC", "desc", "DESC" or null');
});

describe('array spec caching and error wrapping', function () {
    it('caches specs per property, not per class', function () {
        expect(validate(['a' => [1, 2], 'b' => ['x']], new KillTwoSpecModel)->a)->toBe([1, 2]);

        try {
            validate(['a' => [1], 'b' => [2]], new KillTwoSpecModel);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['b.0' => ['Must be string']]);
        }
    });

    it('wraps an unsupported arm object with the original code and previous exception', function () {
        try {
            validate(['items' => []], new KillBadArmModel);
            expect(false)->toBeTrue('expected an InvalidBaseModelException');
        } catch (InvalidBaseModelException $e) {
            expect($e->getMessage())->toBe('Unsupported type "stdClass" in an Attributes\Strictify array type attribute.');
            expect($e->getCode())->toBe(0);
            expect($e->getPrevious())->toBeInstanceOf(\ValueError::class);
        }
    });

    it('wraps a nested attribute constructor failure', function () {
        $model = new class extends BaseModel {
            #[Sequence(of: new Between('a', 'b'))]
            public array $items;
        };

        try {
            validate(['items' => []], $model);
            expect(false)->toBeTrue('expected an InvalidBaseModelException');
        } catch (InvalidBaseModelException $e) {
            expect($e->getCode())->toBe(0);
            expect($e->getPrevious())->toBeInstanceOf(\TypeError::class);
        }
    });

    it('rejects a zero type mask in an arm', function () {
        $model = new class extends BaseModel {
            #[Sequence(of: 0)]
            public array $items;
        };

        validate(['items' => [1]], $model);
    })->throws(InvalidBaseModelException::class, 'Unsupported type value 0 in an Attributes\Strictify array type attribute.');

    it('rejects a type mask with foreign bits', function () {
        $model = new class extends BaseModel {
            #[Sequence(of: 268435965)]
            public array $items;
        };

        validate(['items' => [1]], $model);
    })->throws(InvalidBaseModelException::class, 'Unsupported type value 268435965 in an Attributes\Strictify array type attribute.');
});

describe('array spec class-name resolution', function () {
    it('resolves the self arm to the declaring class', function () {
        expect(validate(['children' => [new KillSelfRefModel]], new KillSelfRefModel)->children)
            ->toHaveCount(1);
    });

    it('resolves the parent arm to the parent class', function () {
        expect(validate(['items' => [new KillParentBaseModel]], new KillParentChildModel)->items)
            ->toHaveCount(1);
    });

    it('reports the looked-up names for an unresolvable arm', function () {
        try {
            validate(['items' => []], new KillMissingArmModel);
            expect(false)->toBeTrue('expected an InvalidBaseModelException');
        } catch (InvalidBaseModelException $e) {
            $ns = (new \ReflectionClass(KillMissingArmModel::class))->getNamespaceName();

            expect($e->getMessage())->toBe(sprintf(
                'Type "NoSuchArm" for property "items" of class "%s" could not be found: looked for "%s" and "NoSuchArm".',
                KillMissingArmModel::class,
                $ns.'\NoSuchArm',
            ));
        }
    });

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
});

describe('nested model error paths', function () {
    it('joins the parent path and the field name with a dot', function () {
        try {
            validate(['inner' => ['n' => 'x']], new KillOuterModel);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['inner.n' => ['Must be integer']]);
        }
    });

    it('reports extra keys under the nested path', function () {
        try {
            validate(['inner' => ['n' => 1, 'zzz' => 2]], new KillOuterModel);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['inner.zzz' => ['Extra inputs are not permitted']]);
        }
    });
});

class KillTwoSpecModel extends BaseModel
{
    #[Sequence(of: Type::int)]
    public array $a;

    #[Sequence(of: Type::string)]
    public array $b;
}

class KillBadArmModel extends BaseModel
{
    #[Sequence(of: new \stdClass)]
    public array $items;
}

class KillSelfRefModel extends BaseModel
{
    #[Sequence(of: 'self')]
    public array $children;
}

class KillParentBaseModel extends BaseModel
{
    public string $name = 'base';
}

class KillParentChildModel extends KillParentBaseModel
{
    #[Sequence(of: 'parent')]
    public array $items;
}

class KillMissingArmModel extends BaseModel
{
    #[Sequence(of: 'NoSuchArm')]
    public array $items;
}

#[ModelConfigs(extra: 'forbid')]
class KillInnerModel extends BaseModel
{
    public int $n;
}

class KillOuterModel extends BaseModel
{
    public KillInnerModel $inner;
}
