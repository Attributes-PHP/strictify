<?php

declare(strict_types=1);

namespace Attributes\Strictify\Tests\Integration\Constraints;

use Attributes\Strictify\BaseModel;
use Attributes\Strictify\Exceptions\ValidationException;
use Attributes\Strictify\Fields\Constraints\CreditCard;
use Attributes\Strictify\Fields\Constraints\Email;
use Attributes\Strictify\Fields\Constraints\Isbn;
use TypeError;

use function Attributes\Strictify\validate;

describe('Email constraint boundaries', function () {
    it('accepts valid email addresses', function (string $value) {
        $model = new class extends BaseModel {
            #[Email]
            public mixed $value;
        };

        expect(validate(['value' => $value], $model)->value)->toBe($value);
    })->with([
        'user@example.com',
        'first.last+tag@sub.example.co.uk',
        'a@b.cd',
    ]);

    it('rejects invalid email addresses', function (mixed $value) {
        $model = new class extends BaseModel {
            #[Email]
            public mixed $value;
        };

        try {
            validate(['value' => $value], $model);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['value' => ['Must be a valid email address']]);
        }
    })->with([
        'a@b.c',          // one-letter TLD
        'a@b..com',       // empty label
        'a b@example.com',// whitespace in the local part
        'plainaddress',   // no @
        '@example.com',   // empty local part
        'a@',             // empty domain
        '',
        42,
    ]);

    it('enforces the allowed domain case-insensitively', function (string $input, bool $ok, string $message) {
        $model = new class extends BaseModel {
            #[Email(domain: ['example.com', 'example.org'])]
            public mixed $value;
        };

        if ($ok) {
            expect(validate(['value' => $input], $model)->value)->toBe($input);
        } else {
            try {
                validate(['value' => $input], $model);
                expect(false)->toBeTrue('expected a ValidationException');
            } catch (ValidationException $e) {
                expect($e->getErrors())->toBe(['value' => [$message]]);
            }
        }
    })->with([
        'user@example.com' => ['user@example.com', true, ''],
        'user@EXAMPLE.COM' => ['user@EXAMPLE.COM', true, ''],
        'user@example.org' => ['user@example.org', true, ''],
        'user@other.net' => ['user@other.net', false, "Must be an email address on an allowed domain: 'example.com', 'example.org'"],
    ]);

    it('validates the domain argument at construction time', function () {
        (new Email(domain: [1]));
    })->throws(TypeError::class, 'must contain only strings');

    it('reports empty domain lists via argError', function () {
        expect((new Email(domain: ''))->argError())->toBe('$domain must not be empty.');
        expect((new Email(domain: []))->argError())->toBe('$domain must declare at least one entry.');
        expect((new Email(domain: ['a', '']))->argError())->toBe('$domain must not contain an empty string.');
        expect((new Email())->argError())->toBeNull();
    });
});

describe('CreditCard constraint boundaries', function () {
    it('accepts Luhn-valid card numbers with separators', function (string $value) {
        $model = new class extends BaseModel {
            #[CreditCard]
            public mixed $value;
        };

        expect(validate(['value' => $value], $model)->value)->toBe($value);
    })->with([
        '4111111111111111',
        '4111 1111 1111 1111',
        '4111-1111-1111-1111',
        '378282246310005',   // amex, 15 digits
        '6011111111111117',  // discover
        '5500005555555559',  // mastercard
    ]);

    it('rejects invalid card numbers', function (mixed $value) {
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
        '4111111111111112',        // bad luhn
        '411',                     // too short
        str_repeat('4', 20),       // too long
        '4111a11111111111',        // non-digit
        '',
        4111111111111111,
    ]);
});

describe('Isbn constraint boundaries', function () {
    it('accepts valid ISBN-10 and ISBN-13', function (string $value) {
        $model = new class extends BaseModel {
            #[Isbn]
            public mixed $value;
        };

        expect(validate(['value' => $value], $model)->value)->toBe($value);
    })->with([
        '0306406152',
        '123456789X',          // X check digit
        '978-0-306-40615-7',   // dashes stripped
        '9780306406157',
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
        '0306406153',
        '1234567890',
        '9780306406158',
        '12345678X',           // X only allowed as the last ISBN-10 char
        '123456789012',        // 12 digits: neither 10 nor 13
        '',
        123,
    ]);
});
