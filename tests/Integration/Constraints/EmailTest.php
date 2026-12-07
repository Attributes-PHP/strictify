<?php

declare(strict_types=1);

namespace Attributes\Strictify\Tests\Integration\Constraints;

use Attributes\Strictify\BaseModel;
use Attributes\Strictify\Exceptions\ValidationException;
use Attributes\Strictify\Fields\Constraints\Email;
use Attributes\Strictify\Fields\ErrorMessage;
use TypeError;

use function Attributes\Strictify\validate;

describe('Email constraint', function () {
    it('accepts valid values', function (mixed $value) {
        $model = new class extends BaseModel {
            #[Email]
            public mixed $value;
        };

        $result = validate(['value' => $value], $model);
        expect($result->value)->toBe($value);
    })->with([
        'andre@example.com',
        'a.b+tag@sub.domain.co',
        'a@b.co', // minimal local part and domain, two-letter TLD
        'a@mail.example.com', // subdomains are valid without a declared $domain
        'a@b.xn--p1ai', // punycode TLD
    ]);

    it('reports an error for invalid values', function (mixed $value) {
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
        'a@b.c', // one-letter TLD
        'a@b', // no dot: no TLD at all
        'a@b..com', // empty label
        'a b@example.com', // whitespace in the local part
        'plainaddress', // no @
        '@example.com', // empty local part
        'a@', // empty domain
        '',
        42,
    ]);
});

describe('Email $domain restriction', function () {
    it('accepts addresses on the declared string domain, ignoring case', function (string $value) {
        $model = new class extends BaseModel {
            #[Email(domain: 'example.com')]
            public string $value;
        };

        $result = validate(['value' => $value], $model);
        expect($result->value)->toBe($value);
    })->with([
        'andre@example.com',
        'andre@EXAMPLE.COM',
        'andre@ExAmPlE.CoM',
        'andre@example.COM',
    ]);

    it('accepts addresses on any declared array domain', function (string $value) {
        $model = new class extends BaseModel {
            #[Email(domain: ['example.com', 'example.org'])]
            public string $value;
        };

        $result = validate(['value' => $value], $model);
        expect($result->value)->toBe($value);
    })->with([
        'first@example.com',
        'second@example.org',
    ]);

    it('reports an error for a domain outside the declared string', function (string $email) {
        $model = new class extends BaseModel {
            #[Email(domain: 'example.com')]
            public string $value;
        };

        try {
            validate(['value' => $email], $model);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['value' => [
                "Must be an email address on an allowed domain: 'example.com'",
            ]]);
        }
    })->with([
        'andre@example.co.uk',
        'andre@example.org',
        'andre@exampl.com',
        'andre@eexample.com',
        'andre@example.com.uk',
    ]);

    it('reports an error listing every allowed domain', function (string $email) {
        $model = new class extends BaseModel {
            #[Email(domain: ['example.com', 'example.org'])]
            public string $value;
        };

        try {
            validate(['value' => $email], $model);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['value' => [
                "Must be an email address on an allowed domain: 'example.com', 'example.org'",
            ]]);
        }
    })->with([
        'andre@example.co.uk',
        'andre@exampl.com',
        'andre@eexample.com',
        'andre@example.or',
        'andre@example.og',
        'andre@example.orga',
        'andre@example.gro',
        'andre@example.com.uk',
    ]);

    it('matches the whole domain: subdomains are not implied', function (string $email) {
        $model = new class extends BaseModel {
            #[Email(domain: 'example.com')]
            public string $value;
        };

        try {
            validate(['value' => $email], $model);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['value' => [
                "Must be an email address on an allowed domain: 'example.com'",
            ]]);
        }
    })->with([
        'andre@mail.example.com',
        'andre@hello.example.com',
    ]);

    it('reports the format error when the address is malformed', function () {
        $model = new class extends BaseModel {
            #[Email(domain: 'example.com')]
            public string $value;
        };

        try {
            validate(['value' => 'a b@example.com'], $model);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['value' => ['Must be a valid email address']]);
        }
    });

    it('overrides the domain error message with the email_domain key', function () {
        $model = new class extends BaseModel {
            #[Email(domain: 'example.com')]
            #[ErrorMessage(emailDomain: 'Use your work address')]
            public string $value;
        };

        try {
            validate(['value' => 'andre@gmail.com'], $model);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['value' => ['Use your work address']]);
        }
    });
});

describe('Email constructor', function () {
    it('defaults to null and keeps the argument as given', function () {
        expect((new Email)->domain)->toBeNull()
            ->and((new Email(null))->domain)
            ->toBeNull()
            ->and((new Email('example.com'))->domain)
            ->toBe('example.com')
            ->and((new Email(['example.com', 'example.org']))->domain)
            ->toBe(['example.com', 'example.org']);
    });

    it('reports empty domain lists via argError', function () {
        expect((new Email(domain: ''))->argError())->toBe('$domain must not be empty.');
        expect((new Email(domain: []))->argError())->toBe('$domain must declare at least one entry.');
        expect((new Email(domain: ['a', '']))->argError())->toBe('$domain must not contain an empty string.');
    });

    it('throws a TypeError for unsupported argument types', function (mixed $domain, string $errorMessage) {
        expect(fn () => new Email($domain))->toThrow(TypeError::class, $errorMessage);
    })->with([
        'int' => [42, 'Argument #1 ($domain) must be of type array|string|null, int given'],
        'bool' => [true, 'Argument #1 ($domain) must be of type array|string|null, true given'],
        'float' => [25.5, 'Argument #1 ($domain) must be of type array|string|null, float given'],
        'object' => [new \stdClass, 'Argument #1 ($domain) must be of type array|string|null, stdClass given'],
        'array with null' => [['example.com', null], 'Argument #1 ($domain) must contain only strings, null given'],
        'array with int' => [['example.com', 1], 'Argument #1 ($domain) must contain only strings, int given'],
        'array with bool' => [['example.com', true], 'Argument #1 ($domain) must contain only strings, true given'],
        'array with float' => [['example.com', 2.5], 'Argument #1 ($domain) must contain only strings, float given'],
        'array with array' => [
            ['example.com', ['ok@.com']],
            'Argument #1 ($domain) must contain only strings, array given',
        ],
        'array with object' => [
            ['example.com', new \stdClass],
            'Argument #1 ($domain) must contain only strings, stdClass given',
        ],
    ]);
});
