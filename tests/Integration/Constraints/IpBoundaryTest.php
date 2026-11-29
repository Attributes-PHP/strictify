<?php

declare(strict_types=1);

namespace Attributes\Strictify\Tests\Integration\Constraints;

use Attributes\Strictify\BaseModel;
use Attributes\Strictify\Exceptions\ValidationException;
use Attributes\Strictify\Fields\Constraints\Ip;
use ValueError;

use function Attributes\Strictify\validate;

describe('Ip constraint boundaries', function () {
    it('accepts valid IPv4 boundary values', function (string $value) {
        $model = new class extends BaseModel {
            #[Ip]
            public mixed $value;
        };

        expect(validate(['value' => $value], $model)->value)->toBe($value);
    })->with([
        '0.0.0.0',
        '255.255.255.255',
        '1.2.3.4',
        '10.0.0.255',
    ]);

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
    })->with([
        '256.0.0.1',      // octet above 255
        '1.2.3.4.5',      // five parts
        '1.2.3',          // three parts
        '01.2.3.4',       // leading zero in a multi-char part
        '1.2.3.04',       // leading zero in the last part
        '1234.1.1.1',     // part longer than 3 chars
        '1..2.3',         // empty part
        '.1.2.3',         // leading dot
        '1.2.3.',         // trailing dot
        'a.b.c.d',        // non-numeric
        '',               // empty
    ]);

    it('accepts valid IPv6 values', function (string $value) {
        $model = new class extends BaseModel {
            #[Ip]
            public mixed $value;
        };

        expect(validate(['value' => $value], $model)->value)->toBe($value);
    })->with([
        '::',
        '::1',
        '1::',
        '1:2:3:4:5:6:7:8',
        '2001:db8::ff00:42:8329',
        '::ffff:192.168.0.1',  // embedded IPv4
        'fe80:0:0:0:0:0:0:1',
    ]);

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
    })->with([
        '1:2:3:4:5:6:7:8:9',   // nine groups
        '12345::',             // hextet longer than 4 chars
        'gg::1',               // non-hex group
        '1::2::3',             // double compression
        '1:2:',                // trailing single colon
        ':1:2',                // leading single colon
        '1:2:3:4:5:6:192.168.0.1:9', // too many groups with embedded IPv4
        str_repeat('1', 46).'::',    // longer than 45 chars
    ]);

    it('restricts to IPv4 when version is v4', function () {
        $model = new class extends BaseModel {
            #[Ip('v4')]
            public mixed $value;
        };

        expect(validate(['value' => '192.168.0.1'], $model)->value)->toBe('192.168.0.1');

        try {
            validate(['value' => '::1'], $model);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['value' => ['Must be a valid IP address']]);
        }
    });

    it('restricts to IPv6 when version is v6', function () {
        $model = new class extends BaseModel {
            #[Ip('v6')]
            public mixed $value;
        };

        expect(validate(['value' => '::1'], $model)->value)->toBe('::1');

        try {
            validate(['value' => '192.168.0.1'], $model);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['value' => ['Must be a valid IP address']]);
        }
    });

    it('rejects an unsupported version at construction time', function () {
        new Ip('v5');
    })->throws(ValueError::class, 'must be "v4", "v6" or null, "v5" given');
});
