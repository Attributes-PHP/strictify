<?php

declare(strict_types=1);

namespace Attributes\Strictify\Tests\Integration\Validate;

use Attributes\Strictify\BaseModel;
use Attributes\Strictify\Exceptions\ValidationException;
use Attributes\Strictify\Fields\Dict;
use Attributes\Strictify\Fields\Sequence;
use Attributes\Strictify\Type;

use function Attributes\Strictify\validate;

describe('Sequence and Dict edge cases', function () {
    it('rejects a non-list array when sequential is required', function () {
        $model = new class extends BaseModel {
            #[Sequence(of: Type::int)]
            public array $items;
        };

        try {
            validate(['items' => ['a' => 1]], $model);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['items.a' => ['Must be integer']]);
        }
    });

    it('rejects integer keys with gaps when sequential is required', function () {
        $model = new class extends BaseModel {
            #[Sequence(of: Type::int)]
            public array $items;
        };

        try {
            validate(['items' => [0 => 1, 2 => 3]], $model);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['items.2' => ['Must be a sequential list (keys 0, 1, 2, ...)']]);
        }
    });

    it('allows any keys when sequential is false', function () {
        $model = new class extends BaseModel {
            #[Sequence(of: Type::int, sequential: false)]
            public array $items;
        };

        expect(validate(['items' => [3 => 1, 5 => 3]], $model)->items)->toBe([3 => 1, 5 => 3]);
    });

    it('rejects duplicate values when uniqueValues is set', function () {
        $model = new class extends BaseModel {
            #[Sequence(of: Type::int, uniqueValues: true)]
            public array $items;
        };

        try {
            validate(['items' => [1, 2, 1]], $model);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['items' => ['Must contain only unique values']]);
        }
    });

    it('reports element errors at their nested path', function () {
        $model = new class extends BaseModel {
            #[Sequence(of: Type::int)]
            public array $items;
        };

        try {
            validate(['items' => [1, 'x', 3]], $model);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['items.1' => ['Must be integer']]);
        }
    });

    it('validates Dict keys and values', function () {
        $model = new class extends BaseModel {
            #[Dict(key: Type::string, of: Type::int)]
            public array $map;
        };

        expect(validate(['map' => ['a' => 1, 'b' => 2]], $model)->map)->toBe(['a' => 1, 'b' => 2]);

        try {
            validate(['map' => [1 => 'x']], $model);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['map.1' => ['Must be string']]);
        }

        try {
            validate(['map' => ['a' => 'x']], $model);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['map.a' => ['Must be integer']]);
        }
    });

    it('rejects a non-array value for an array-hinted property with a Sequence', function () {
        $model = new class extends BaseModel {
            #[Sequence(of: Type::int)]
            public array $items;
        };

        try {
            validate(['items' => 'nope'], $model);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['items' => ['Must be array']]);
        }
    });

    it('rejects a non-array value on an untyped property carrying a Sequence', function () {
        $model = new class extends BaseModel {
            #[Sequence(of: Type::int)]
            public mixed $items;
        };

        try {
            validate(['items' => 'nope'], $model);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['items' => ['Must be array']]);
        }

        expect(validate(['items' => [1, 2]], $model)->items)->toBe([1, 2]);
    });
});
