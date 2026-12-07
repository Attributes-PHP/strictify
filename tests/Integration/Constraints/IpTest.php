<?php

declare(strict_types=1);

namespace Attributes\Strictify\Tests\Integration\Constraints;

use Attributes\Strictify\BaseModel;
use Attributes\Strictify\Exceptions\ValidationException;
use Attributes\Strictify\Fields\Constraints\Ip;
use ValueError;

use function Attributes\Strictify\validate;

describe('Ip constraint', function () {
    it('accepts valid IPv4 boundary values', function (string $value) {
        $model = new class extends BaseModel {
            #[Ip]
            public mixed $value;
        };

        expect(validate(['value' => $value], $model)->value)->toBe($value);
    })->with('valid ipv4');

    it('rejects invalid IPv4 values', function (string $value) {
        $model = new class extends BaseModel {
            #[Ip]
            public mixed $value;
        };

        try {
            validate(['value' => $value], $model);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['value' => ['Must be a valid IP address']]);
        }
    })->with('invalid ipv4');

    it('accepts valid IPv6 values', function (string $value) {
        $model = new class extends BaseModel {
            #[Ip]
            public mixed $value;
        };

        expect(validate(['value' => $value], $model)->value)->toBe($value);
    })->with('valid ipv6');

    it('rejects invalid IPv6 values', function (string $value) {
        $model = new class extends BaseModel {
            #[Ip]
            public mixed $value;
        };

        try {
            validate(['value' => $value], $model);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['value' => ['Must be a valid IP address']]);
        }
    })->with('invalid ipv6');

    it('reports an error for malformed and non-string values', function (mixed $value) {
        $model = new class extends BaseModel {
            #[Ip]
            public mixed $value;
        };

        try {
            validate(['value' => $value], $model);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['value' => ['Must be a valid IP address']]);
        }
    })->with([
        '1.2.3.a', // non-digit in the last part
        'hello',
        42,
    ]);
});

describe('Ip constraint version parameter', function () {
    it('accepts IPv4 when version is v4', function (string $ipv4) {
        $model = new class extends BaseModel {
            #[Ip('v4')]
            public mixed $value;
        };

        expect(validate(['value' => $ipv4], $model)->value)->toBe($ipv4);
    })->with('valid ipv4');

    it('rejects IPv6 when version is v4', function (string $ipv6) {
        $model = new class extends BaseModel {
            #[Ip('v4')]
            public mixed $value;
        };

        try {
            validate(['value' => $ipv6], $model);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['value' => ['Must be a valid IPv4 address']]);
        }
    })->with('valid ipv6');

    it('accepts IPv6 when version is v6', function (string $ipv6) {
        $model = new class extends BaseModel {
            #[Ip('v6')]
            public mixed $value;
        };

        expect(validate(['value' => $ipv6], $model)->value)->toBe($ipv6);
    })->with('valid ipv6');

    it('rejects IPv4 when version is v6', function (string $ipv4) {
        $model = new class extends BaseModel {
            #[Ip('v6')]
            public mixed $value;
        };

        try {
            validate(['value' => $ipv4], $model);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['value' => ['Must be a valid IPv6 address']]);
        }
    })->with('valid ipv4');

    it('accepts compression and gap boundaries when version is v6', function (string $ipv6) {
        $model = new class extends BaseModel {
            #[Ip('v6')]
            public mixed $value;
        };

        expect(validate(['value' => $ipv6], $model)->value)->toBe($ipv6);
    })->with([
        '1::2', // compression between two groups
        '::1:2', // compression followed by two groups
        'abcd::', // four-char hextet
        '1:2:3:4:5:6:7::', // seven groups plus compression
        '1:2:3:4:5:6:192.168.0.1', // six groups plus embedded IPv4
    ]);

    it('rejects group and embedded IPv4 overflows when version is v6', function (string $ipv6) {
        $model = new class extends BaseModel {
            #[Ip('v6')]
            public mixed $value;
        };

        try {
            validate(['value' => $ipv6], $model);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['value' => ['Must be a valid IPv6 address']]);
        }
    })->with([
        '1:2:3:4:5:6:7:8::', // eight groups plus compression
        '::ffff:256.1.1.1', // embedded IPv4 octet above 255
        '::ffff:1.2.3.256', // same, in the last octet
        '::ffff:1.2.3', // embedded IPv4 with three parts
    ]);

    it('names the family for a non-string value', function () {
        $model = new class extends BaseModel {
            #[Ip('v4')]
            public mixed $value;
        };

        try {
            validate(['value' => 42], $model);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['value' => ['Must be a valid IPv4 address']]);
        }
    });

    it('rejects an unsupported version at construction time', function () {
        new Ip('v5');
    })->throws(ValueError::class, 'Argument #1 ($version) must be "v4", "v6" or null, "v5"');
});
