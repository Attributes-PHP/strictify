<?php

declare(strict_types=1);

namespace Attributes\Strictify\Tests\Integration\Validate;

use Attributes\Strictify\BaseModel;
use Attributes\Strictify\Exceptions\CallException;
use Attributes\Strictify\Exceptions\ValidationException;
use Attributes\Strictify\Fields\Constraints\Url;
use Attributes\Strictify\Internal\Coercion;
use Attributes\Strictify\Internal\Masks;
use Attributes\Strictify\Tests\Models\Enums\EnumBasicTwoValues;
use Attributes\Strictify\Tests\Models\Enums\EnumStrTwoValues;
use stdClass;

use function Attributes\Strictify\call;
use function Attributes\Strictify\validate;

describe('url error() branches', function () {
    it('strips userinfo and port when checking the domain in error()', function () {
        $model = new class extends BaseModel {
            #[Url(domain: 'example.com')]
            public mixed $value;
        };

        try {
            validate(['value' => 'https://user:pw@other.com:8080/x'], $model);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['value' => ["Must be a URL on an allowed domain: 'example.com'"]]);
        }
    });

    it('reports the protocol mismatch in error() for scheme-only failures', function () {
        $model = new class extends BaseModel {
            #[Url(protocol: 'https')]
            public mixed $value;
        };

        try {
            validate(['value' => 'ftp://example.com'], $model);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['value' => ["Must be a URL using an allowed protocol: 'https'"]]);
        }
    });

    it('checks the domain after stripping a port but no userinfo', function () {
        $model = new class extends BaseModel {
            #[Url(domain: 'example.com')]
            public mixed $value;
        };

        expect(validate(['value' => 'https://example.com:443'], $model)->value)->toBe('https://example.com:443');

        try {
            validate(['value' => 'https://example.com.evil.com'], $model);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['value' => ["Must be a URL on an allowed domain: 'example.com'"]]);
        }
    });
});

describe('ipv6 embedded ipv4 edges', function () {
    it('accepts a full 8-group address with embedded ipv4', function () {
        $model = new class extends BaseModel {
            #[\Attributes\Strictify\Fields\Constraints\Ip('v6')]
            public mixed $value;
        };

        expect(validate(['value' => '1:2:3:4:5:6:192.168.0.1'], $model)->value)->toBe('1:2:3:4:5:6:192.168.0.1');
    });

    it('rejects too many groups with embedded ipv4 and invalid embedded ipv4', function (string $value) {
        $model = new class extends BaseModel {
            #[\Attributes\Strictify\Fields\Constraints\Ip('v6')]
            public mixed $value;
        };

        try {
            validate(['value' => $value], $model);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['value' => ['Must be a valid IP address']]);
        }
    })->with([
        '1:2:3:4:5:6:7:192.168.0.1',  // 7 groups + v4 = 9 > 8
        '::ffff:256.1.1.1',           // embedded ipv4 octet > 255
        '::ffff:1.2.3',               // embedded ipv4 with 3 parts
    ]);
});

describe('coercion int range boundaries', function () {
    it('rejects floats outside the engine int range', function (float $value) {
        expect(Coercion::verifyScalar($value, Masks::INT, false))->toBeNull();
    })->with([
        [9.223372036854776E+18],   // 2^63, out of range
        [-9.5E+18],
        [INF],
        [NAN],
    ]);

    it('accepts the largest in-range float as int', function () {
        expect(Coercion::verifyScalar(9.223372036854775E+18, Masks::INT, false))->toBe(PHP_INT_MAX);
    });
});

describe('call() variants', function () {
    it('passes named dependencies by parameter name', function () {
        $fn = static fn (string $host, int $port): string => $host.':'.$port;

        expect(call($fn, [], ['host' => 'localhost', 'port' => 8080]))->toBe('localhost:8080');
    });

    it('passes positional dependencies in order', function () {
        $fn = static fn (int $a, int $b): int => $a * $b;

        expect(call($fn, [], [6, 7]))->toBe(42);
    });

    it('collects variadic arguments from the dependencies', function () {
        $fn = static fn (int ...$nums): int => array_sum($nums);

        expect(call($fn, [], [1, 2, 3]))->toBe(6);
    });

    it('throws a CallException naming the missing parameter', function () {
        $fn = static fn (string $required): string => $required;

        call($fn, [], []);
    })->throws(CallException::class, 'No value provided for parameter $required');
});

describe('type message rendering edges', function () {
    it('renders class and enum mixes', function (BaseModel $model, string $expected) {
        try {
            validate(['field' => 'x'], $model);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['field' => [$expected]]);
        }
    })->with([
        'enum and class' => [new class extends BaseModel {
            public EnumBasicTwoValues|stdClass $field;
        }, "Must be 'One', 'Two' or stdClass"],
        'string-backed enum alone' => [new class extends BaseModel {
            public EnumStrTwoValues $field;
        }, "Must be 'one' or 'two'"],
    ]);
});
