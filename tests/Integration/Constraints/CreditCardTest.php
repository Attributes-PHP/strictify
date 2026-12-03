<?php

declare(strict_types=1);

namespace Attributes\Strictify\Tests\Integration\Constraints;

use Attributes\Strictify\BaseModel;
use Attributes\Strictify\Exceptions\ValidationException;
use Attributes\Strictify\Fields\Constraints\CreditCard;

use function Attributes\Strictify\validate;

describe('CreditCard constraint', function () {
    it('accepts valid values', function (mixed $value) {
        $model = new class extends BaseModel {
            #[CreditCard]
            public mixed $value;
        };

        $result = validate(['value' => $value], $model);
        expect($result->value)->toBe($value);
    })->with([
        '4111111111111111',
        '4111 1111 1111 1111',
        '4111-1111-1111-1111',
        '378282246310005',   // amex, 15 digits
        '6011111111111117',  // discover
        '5500005555555559',  // mastercard
        '444444444442',      // 12 digits: the shortest accepted length
        '4444444444444444442', // 19 digits: the longest accepted length
    ]);

    it('reports an error for invalid values', function (mixed $value) {
        $model = new class extends BaseModel {
            #[CreditCard]
            public mixed $value;
        };

        try {
            validate(['value' => $value], $model);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['value' => ['Must be a valid credit card number']]);
        }
    })->with([
        '4111 1111 1111 1112',
        'abcd',
        42,
        '4111111111111112',        // bad luhn
        '411',                     // too short
        '44444444440',             // Luhn-valid but 11 digits: below the minimum
        str_repeat('4', 20),       // too long
        '4111a11111111111',        // non-digit
        '',
        4111111111111111,
    ]);
});
