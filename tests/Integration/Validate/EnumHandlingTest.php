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

describe('enum handling (scalar coercion, like strictify-ext #62)', function () {
    it('accepts enum instances for pure enums', function () {
        $model = new class extends BaseModel {
            public EnumBasicTwoValues $field;
        };

        $result = validate(['field' => EnumBasicTwoValues::Two], $model);
        expect($result->field)->toBe(EnumBasicTwoValues::Two);
    });

    it('coerces a case name to a pure enum case', function () {
        $model = new class extends BaseModel {
            public EnumBasicTwoValues $field;
        };

        expect(validate(['field' => 'One'], $model)->field)->toBe(EnumBasicTwoValues::One);
    });

    it('rejects an unknown pure-enum case name with the case list', function () {
        $model = new class extends BaseModel {
            public EnumBasicTwoValues $field;
        };

        try {
            validate(['field' => 'one'], $model); // case names are case-sensitive
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['field' => ["Must be 'One' or 'Two'"]]);
        }
    });

    it('coerces a string backing value to a string-backed enum case', function () {
        $model = new class extends BaseModel {
            public EnumStrTwoValues $field;
        };

        expect(validate(['field' => 'one'], $model)->field)->toBe(EnumStrTwoValues::One);
        expect(validate(['field' => EnumStrTwoValues::Two], $model)->field)->toBe(EnumStrTwoValues::Two);
    });

    it('rejects an unknown backing value with the case list', function () {
        $model = new class extends BaseModel {
            public EnumStrTwoValues $field;
        };

        try {
            validate(['field' => 'three'], $model);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['field' => ["Must be 'one' or 'two'"]]);
        }
    });

    it('rejects a scalar of the wrong backing type', function () {
        $model = new class extends BaseModel {
            public EnumStrTwoValues $field;
        };

        try {
            validate(['field' => 1], $model);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['field' => ["Must be 'one' or 'two'"]]);
        }
    });

    it('coerces an int backing value to an int-backed enum case', function () {
        $model = new class extends BaseModel {
            public EnumIntTwoValues $field;
        };

        expect(validate(['field' => 2], $model)->field)->toBe(EnumIntTwoValues::Two);
    });

    it('rejects a string for an int-backed enum', function () {
        $model = new class extends BaseModel {
            public EnumIntTwoValues $field;
        };

        try {
            validate(['field' => '1'], $model);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['field' => ['Must be 1 or 2']]);
        }
    });

    it('coerces scalars to enum cases in strict mode too', function () {
        $model = new #[\Attributes\Strictify\ModelConfigs(strict: true)] class extends BaseModel {
            public EnumStrTwoValues $field;
        };

        expect(validate(['field' => 'two'], $model)->field)->toBe(EnumStrTwoValues::Two);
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

        expect(validate(['field' => 'two'], $model)->field)->toBe(EnumStrTwoValues::Two);

        try {
            validate(['field' => 'nope'], $model);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['field' => ["Must be 'one', 'one' or 'two'"]]);
        }
    });

    it('coerces backing values of enum elements inside a Sequence', function () {
        $model = new class extends BaseModel {
            #[Sequence(of: EnumStrTwoValues::class)]
            public array $items;
        };

        expect(validate(['items' => ['one', 'two', EnumStrTwoValues::One]], $model)->items)
            ->toBe([EnumStrTwoValues::One, EnumStrTwoValues::Two, EnumStrTwoValues::One]);

        try {
            validate(['items' => ['three']], $model);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['items.0' => ['Must be '.EnumStrTwoValues::class]]);
        }
    });

    it('coerces enum arms of a Sequence of union', function () {
        $model = new class extends BaseModel {
            #[Sequence(of: new Union(Type::int, EnumStrTwoValues::class))]
            public array $items;
        };

        expect(validate(['items' => [3, 'one']], $model)->items)
            ->toBe([3, EnumStrTwoValues::One]);
    });
});
