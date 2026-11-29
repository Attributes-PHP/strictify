<?php

declare(strict_types=1);

namespace Attributes\Strictify\Tests\Integration\Validate;

use Attributes\Strictify\BaseModel;
use Attributes\Strictify\Exceptions\ValidationException;
use Attributes\Strictify\Fields\Sequence;
use Attributes\Strictify\Fields\Union;
use Attributes\Strictify\Tests\Models\Enums\EnumBasicTwoValues;
use Attributes\Strictify\Tests\Models\Enums\EnumIntTwoValues;
use Attributes\Strictify\Tests\Models\Enums\EnumStrOneValue;
use Attributes\Strictify\Tests\Models\Enums\EnumStrTwoValues;
use Attributes\Strictify\Type;

use function Attributes\Strictify\validate;

describe('enum handling', function () {
    it('accepts enum instances for pure enums', function () {
        $model = new class extends BaseModel {
            public EnumBasicTwoValues $field;
        };

        $result = validate(['field' => EnumBasicTwoValues::Two], $model);
        expect($result->field)->toBe(EnumBasicTwoValues::Two);
    });

    it('accepts enum instances for string-backed enums', function () {
        $model = new class extends BaseModel {
            public EnumStrTwoValues $field;
        };

        $result = validate(['field' => EnumStrTwoValues::One], $model);
        expect($result->field)->toBe(EnumStrTwoValues::One);
    });

    it('accepts enum instances for int-backed enums', function () {
        $model = new class extends BaseModel {
            public EnumIntTwoValues $field;
        };

        $result = validate(['field' => EnumIntTwoValues::Two], $model);
        expect($result->field)->toBe(EnumIntTwoValues::Two);
    });

    it('rejects scalars with the case list in the message (pure enum)', function () {
        $model = new class extends BaseModel {
            public EnumBasicTwoValues $field;
        };

        try {
            validate(['field' => 'One'], $model);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['field' => ["Must be 'One' or 'Two'"]]);
        }
    });

    it('rejects scalars with the case list in the message (string-backed enum)', function () {
        $model = new class extends BaseModel {
            public EnumStrTwoValues $field;
        };

        try {
            validate(['field' => 'one'], $model);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['field' => ["Must be 'one' or 'two'"]]);
        }
    });

    it('rejects scalars with the case list in the message (int-backed enum)', function () {
        $model = new class extends BaseModel {
            public EnumIntTwoValues $field;
        };

        try {
            validate(['field' => 99], $model);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['field' => ['Must be 1 or 2']]);
        }
    });

    it('accepts null for a nullable enum property', function () {
        $model = new class extends BaseModel {
            public ?EnumStrTwoValues $field;
        };

        expect(validate(['field' => null], $model)->field)->toBeNull();
    });

    it('expands enum cases in union type messages', function () {
        $model = new class extends BaseModel {
            public int|EnumStrTwoValues $field;
        };

        try {
            validate(['field' => []], $model);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['field' => ["Must be integer, 'one' or 'two'"]]);
        }
    });

    it('handles unions of multiple enums', function () {
        $model = new class extends BaseModel {
            public EnumStrOneValue|EnumStrTwoValues $field;
        };

        expect(validate(['field' => EnumStrTwoValues::Two], $model)->field)->toBe(EnumStrTwoValues::Two);

        try {
            validate(['field' => 'nope'], $model);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['field' => ["Must be 'one', 'one' or 'two'"]]);
        }
    });

    it('validates enum elements inside a Sequence', function () {
        $model = new class extends BaseModel {
            #[Sequence(of: EnumStrTwoValues::class)]
            public array $items;
        };

        expect(validate(['items' => [EnumStrTwoValues::One, EnumStrTwoValues::Two]], $model)->items)
            ->toBe([EnumStrTwoValues::One, EnumStrTwoValues::Two]);

        try {
            validate(['items' => ['one']], $model);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['items.0' => ['Must be '.EnumStrTwoValues::class]]);
        }
    });

    it('validates enum arms of a Sequence of union', function () {
        $model = new class extends BaseModel {
            #[Sequence(of: new Union(Type::int, EnumStrTwoValues::class))]
            public array $items;
        };

        expect(validate(['items' => [3, EnumStrTwoValues::One]], $model)->items)
            ->toBe([3, EnumStrTwoValues::One]);
    });
});
