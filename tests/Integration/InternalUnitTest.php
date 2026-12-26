<?php

declare(strict_types=1);

namespace Attributes\Strictify\Tests\Integration;

use Attributes\Strictify\BaseModel;
use Attributes\Strictify\Internal\CaseConvert;
use Attributes\Strictify\Internal\Coercion;
use Attributes\Strictify\Internal\Masks;
use Attributes\Strictify\Internal\SetProperties;
use Attributes\Strictify\Internal\Value;
use stdClass;
use Stringable;

/*
 * CaseConvert, Value, Masks and Coercion are pure-PHP helpers: the extension
 * implements the same logic in C. The guard runs before the describes, whose
 * datasets dereference Masks::* constants at collection time, where a
 * per-test ->skip() would come too late.
 */
if (extension_loaded('attributes-strictify')) {
    it('has no extension-side Internal helpers', function () {})->skip(
        'The Internal helpers are not part of the extension API, only of the pure-PHP library',
    );

    return;
}

describe('CaseConvert', function () {
    it('converts to pascal case', function (string $input, string $expected) {
        expect(CaseConvert::pascal($input))->toBe($expected);
    })->with([
        ['user_name', 'UserName'],
        ['user-name', 'UserName'],
        ['user name', 'UserName'],
        ['userName',  'UserName'],
        ['username',  'Username'],
        ['',          ''],
    ]);

    it('converts to camel case', function (string $input, string $expected) {
        expect(CaseConvert::camel($input))->toBe($expected);
    })->with([
        ['user_name', 'userName'],
        ['UserName',  'userName'],
        ['USER-NAME', 'uSERNAME'],
        ['',          ''],
    ]);

    it('converts to snake case', function (string $input, string $expected) {
        expect(CaseConvert::snake($input))->toBe($expected);
    })->with([
        ['userName',    'user_name'],
        ['UserName',    'user_name'],
        ['user-name',   'user_name'],
        ['user name',   'user_name'],
        ['username',    'username'],
        ['HTTPRequest', 'h_t_t_p_request'],
    ]);

    it('converts to kebab case', function (string $input, string $expected) {
        expect(CaseConvert::kebab($input))->toBe($expected);
    })->with([
        ['userName',  'user-name'],
        ['user_name', 'user-name'],
        ['user name', 'user-name'],
        ['username',  'username'],
    ]);
});

describe('Value::toString', function () {
    it('renders scalars and special values', function (mixed $value, string $expected) {
        expect(Value::toString($value))->toBe($expected);
    })->with([
        [null, 'null'],
        [true, 'true'],
        [false, 'false'],
        [42, '42'],
        [-7, '-7'],
        [0.1, '0.1'],
        [1.0, '1'],
        [NAN, 'NAN'],
        [INF, 'INF'],
        [-INF, '-INF'],
        ['x', "'x'"],
        ['', "''"],
        [[1, 2], 'array'],
        [new stdClass, stdClass::class],
    ]);

    it('renders stringable objects quoted', function () {
        $s = new class implements Stringable {
            public function __toString(): string
            {
                return 'hi';
            }
        };

        expect(Value::toString($s))->toBe("'hi'");
    });

    it('renders lists comma-joined', function () {
        expect(Value::listString(['a', 1, true]))->toBe("'a', 1, true");
    });
});

describe('Value::typeName', function () {
    it('names runtime types', function (mixed $value, string $expected) {
        expect(Value::typeName($value))->toBe($expected);
    })->with([
        [null, 'null'],
        [true, 'true'],
        [false, 'false'],
        [1, 'int'],
        [1.5, 'float'],
        ['x', 'string'],
        [[], 'array'],
        [new stdClass, stdClass::class],
    ]);
});

describe('Value::isResolvableClassName', function () {
    it('detects loadable class names', function (string $name, bool $expected) {
        expect(Value::isResolvableClassName($name))->toBe($expected);
    })->with([
        [stdClass::class,   true],
        [Stringable::class, true],
        ['No\\Such\\Class', false],
        ['',                false],
    ]);
});

describe('Masks', function () {
    it('maps type names to masks', function (string $name, int $mask) {
        expect(Masks::forName($name))->toBe($mask);
    })->with([
        ['bool',     Masks::BOOL],
        ['int',      Masks::INT],
        ['float',    Masks::FLOAT],
        ['string',   Masks::STRING],
        ['array',    Masks::ARRAY],
        ['object',   Masks::OBJECT],
        ['null',     Masks::NULL],
        ['false',    Masks::FALSE],
        ['true',     Masks::TRUE],
        ['callable', 0],
    ]);

    it('maps runtime values to masks', function (mixed $value, int $mask) {
        expect(Masks::of($value))->toBe($mask);
    })->with([
        [true, Masks::TRUE],
        [false, Masks::FALSE],
        [1, Masks::INT],
        [1.5, Masks::FLOAT],
        ['x', Masks::STRING],
        [[], Masks::ARRAY],
        [new stdClass, Masks::OBJECT],
        [null, Masks::NULL],
    ]);
});

describe('SetProperties', function () {
    it('reports a property as unset until validate() marks it as written', function () {
        $model = new class extends BaseModel {
            public string $name = 'default';
        };

        expect(SetProperties::isSet($model, 'name'))->toBeFalse();

        SetProperties::mark($model, 'name');

        expect(SetProperties::isSet($model, 'name'))->toBeTrue();
        expect(SetProperties::isSet($model, 'other'))->toBeFalse();
    });

    it('tracks the marked properties of each model instance separately', function () {
        $a = new class extends BaseModel {
            public string $name = 'default';
        };
        $b = new class extends BaseModel {
            public string $name = 'default';
        };

        SetProperties::mark($a, 'name');

        expect(SetProperties::isSet($a, 'name'))->toBeTrue();
        expect(SetProperties::isSet($b, 'name'))->toBeFalse();
    });
});

describe('Coercion::coerceBool', function () {
    it('coerces the engine boolean spellings', function (mixed $value, ?bool $expected) {
        expect(Coercion::coerceBool($value))->toBe($expected);
    })->with([
        [0, false],
        [1, true],
        [2, null],
        [0.0, false],
        [1.0, true],
        [2.5, null],
        ['1', true],
        ['t', true],
        ['T', true],
        ['y', true],
        ['0', false],
        ['f', false],
        ['n', false],
        ['on', true],
        ['ON', true],
        ['no', false],
        ['yes', true],
        ['off', false],
        ['true', true],
        ['false', false],
        ['maybe', null],
        ['', null],
        [[], null],
        [null, null],
    ]);
});

describe('Coercion::verifyScalar', function () {
    it('coerces in loose mode preferring int over float over string', function (
        mixed $value,
        int $mask,
        mixed $expected,
    ) {
        expect(Coercion::verifyScalar($value, $mask, false))->toBe($expected);
    })->with([
        [42, Masks::INT, 42],
        [42, Masks::FLOAT, 42.0],
        [42, Masks::STRING, '42'],
        [42.0, Masks::INT, 42],
        [1.5, Masks::FLOAT, 1.5],
        [1.5, Masks::STRING, '1.5'],
        [true, Masks::INT, 1],
        [true, Masks::FLOAT, 1.0],
        [true, Masks::STRING, '1'],
        [false, Masks::STRING, ''],
        ['42', Masks::INT, 42],
        ['1.5', Masks::FLOAT, 1.5],
        ['abc', Masks::STRING, 'abc'],
        ['abc', Masks::INT, null],
        [1.5, Masks::INT, 1], // engine weak float->int conversion (with deprecation)
        [[], Masks::INT, null],
    ]);

    it('accepts only exact types in strict mode', function (mixed $value, int $mask, mixed $expected) {
        expect(Coercion::verifyScalar($value, $mask, true))->toBe($expected);
    })->with([
        [42,   Masks::INT,    42],
        [42,   Masks::FLOAT,  42.0],
        ['42', Masks::INT,    null],
        ['42', Masks::STRING, '42'],
        [1.5,  Masks::FLOAT,  1.5],
        [true, Masks::BOOL,   true],
        [true, Masks::INT,    null],
    ]);
});
