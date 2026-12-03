<?php

declare(strict_types=1);

namespace Attributes\Strictify\Tests\Integration\Constraints;

use Attributes\Strictify\BaseModel;
use Attributes\Strictify\Exceptions\ValidationException;
use Attributes\Strictify\Fields\Constraints\Isbn;

use function Attributes\Strictify\validate;

describe('Isbn constraint', function () {
    it('accepts valid ISBN-10 and ISBN-13', function (mixed $value) {
        $model = new class extends BaseModel {
            #[Isbn]
            public mixed $value;
        };

        $result = validate(['value' => $value], $model);
        expect($result->value)->toBe($value);
    })->with([
        '9780306406157',
        '9783161484100',
        '0306406152',
        '123456789X',          // X check digit
        '978-0-306-40615-7',   // dashes stripped
        '978-0-13-468599-1',
        '0-306-40615-2',
        '0-8044-2957-X',       // X check digit with dashes
    ]);

    it('rejects invalid ISBNs', function (mixed $value) {
        $model = new class extends BaseModel {
            #[Isbn]
            public mixed $value;
        };

        try {
            validate(['value' => $value], $model);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['value' => ['Must be a valid ISBN']]);
        }
    })->with([
        '0-306-40615-3',
        '12345',
        '0306406153',
        '1234567890',
        '9780306406158',
        '97831614841XX',
        '12345678X',           // X only allowed as the last ISBN-10 char
        '0-8044-295X-7',       // X in the middle of a correctly sized ISBN-10
        '123456789012',        // 12 digits: neither 10 nor 13
        '',
        123,
        42,
    ]);
});
