<?php

declare(strict_types=1);

namespace Attributes\Strictify\Tests\Integration\Validate;

use Attributes\Strictify\BaseModel;
use Attributes\Strictify\Exceptions\ValidationException;
use Attributes\Strictify\Fields\Constraints\CreditCard;
use Attributes\Strictify\Fields\Constraints\Ip;
use Attributes\Strictify\Fields\Constraints\Regex;
use Attributes\Strictify\Internal\Value;

use function Attributes\Strictify\validate;

describe('credit card length boundaries', function () {
    it('accepts Luhn-valid numbers of exactly 12 and 19 digits', function (string $value) {
        $model = new class extends BaseModel {
            #[CreditCard]
            public mixed $value;
        };

        expect(validate(['value' => $value], $model)->value)->toBe($value);
    })->with([
        '444444444442',               // 12 digits
        '4444444444444444442',        // 19 digits
    ]);

    it('rejects Luhn-valid numbers of 11 and 20 digits', function (string $value) {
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
        '44444444440',                // 11 digits
        '44444444444444444444',       // 20 digits
    ]);
});

describe('ipv6 group-count boundaries', function () {
    it('accepts a compressed address with exactly 7 groups', function () {
        $model = new class extends BaseModel {
            #[Ip('v6')]
            public mixed $value;
        };

        expect(validate(['value' => '1:2:3:4:5:6:7::'], $model)->value)->toBe('1:2:3:4:5:6:7::');
    });

    it('rejects a compressed address with 8 groups', function () {
        $model = new class extends BaseModel {
            #[Ip('v6')]
            public mixed $value;
        };

        try {
            validate(['value' => '1:2:3:4:5:6:7:8::'], $model);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['value' => ['Must be a valid IP address']]);
        }
    });

    it('accepts 4-char hextets and rejects 5-char ones', function (string $value, bool $ok) {
        $model = new class extends BaseModel {
            #[Ip('v6')]
            public mixed $value;
        };

        if ($ok) {
            expect(validate(['value' => $value], $model)->value)->toBe($value);
        } else {
            try {
                validate(['value' => $value], $model);
                expect(false)->toBeTrue('expected a ValidationException');
            } catch (ValidationException $e) {
                expect($e->getErrors())->toBe(['value' => ['Must be a valid IP address']]);
            }
        }
    })->with([
        'abcd::' => ['abcd::', true],
        'abcde::' => ['abcde::', false],
    ]);
});

describe('regex bracket delimiter nesting', function () {
    it('tracks nested bracket delimiters', function (string $pattern, ?string $reason) {
        expect(Regex::patternError($pattern))->toBe($reason);
    })->with([
        'balanced' => ['{a{b}c}', null],
        'unbalanced open' => ['{a{b}', 'no ending delimiter was found.'],
        'angle brackets' => ['<a>', null],
        'parens' => ['(a)', null],
    ]);
});

describe('Value::toString float precision', function () {
    it('renders floats with the shortest round-trip precision', function (float $value, string $expected) {
        expect(Value::toString($value))->toBe($expected);
    })->with([
        [0.1, '0.1'],
        [0.30000000000000004, '0.30000000000000004'],
        [1.0, '1'],
        [123.456, '123.456'],
    ]);
});

describe('depth guard', function () {
    it('throws a catchable exception past the nesting depth limit', function () {
        $payload = ['label' => 'leaf'];
        for ($i = 0; $i < 20; $i++) {
            $payload = ['label' => "n{$i}", 'child' => $payload];
        }

        validate($payload, new MutationBoundaryNode, 10);
    })->throws(\Attributes\Strictify\Exceptions\MaxDepthException::class, 'Maximum validation nesting depth of 10 exceeded');
});

class MutationBoundaryNode extends BaseModel
{
    public ?string $label = null;

    public ?MutationBoundaryNode $child = null;
}
