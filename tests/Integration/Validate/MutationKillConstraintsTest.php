<?php

declare(strict_types=1);

namespace Attributes\Strictify\Tests\Integration\Validate;

use Attributes\Strictify\BaseModel;
use Attributes\Strictify\Exceptions\ValidationException;
use Attributes\Strictify\Fields\Constraints\Alnum;
use Attributes\Strictify\Fields\Constraints\CreditCard;
use Attributes\Strictify\Fields\Constraints\Email;
use Attributes\Strictify\Fields\Constraints\Ip;
use Attributes\Strictify\Fields\Constraints\Isbn;
use Attributes\Strictify\Fields\Constraints\Url;
use TypeError;

use function Attributes\Strictify\validate;

/*
 * Boundary tests for the constraint validators whose mutants escaped in the
 * last Mutation CI run (Url authority parsing, Ip v4/v6 edges, Email TLD and
 * domain checks, Luhn/ISBN checksum edges, exact error payloads).
 */

describe('url authority parsing', function () {
    it('accepts userinfo and port on an allowed domain', function (string $input) {
        $model = new class extends BaseModel {
            #[Url(domain: 'example.com')]
            public mixed $value;
        };

        expect(validate(['value' => $input], $model)->value)->toBe($input);
    })->with([
        'userinfo' => ['https://user@example.com'],
        'userinfo with password and port and path' => ['https://user:pass@example.com:8080/path?q=1#f'],
        'port only' => ['https://example.com:8080'],
        'path query fragment' => ['https://example.com/a/b?x=1#y'],
    ]);

    it('rejects userinfo on a disallowed domain', function (string $input) {
        $model = new class extends BaseModel {
            #[Url(domain: 'example.com')]
            public mixed $value;
        };

        try {
            validate(['value' => $input], $model);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['value' => ["Must be a URL on an allowed domain: 'example.com'"]]);
        }
    })->with([
        'userinfo on other host' => ['https://user@other.com'],
        'port on other host' => ['https://other.com:8080'],
        'subdomain is not the domain' => ['https://sub.example.com'],
    ]);

    it('checks the scheme against a protocol list', function (string $input, bool $ok) {
        $model = new class extends BaseModel {
            #[Url(protocol: ['https', 'http'])]
            public mixed $value;
        };

        if ($ok) {
            expect(validate(['value' => $input], $model)->value)->toBe($input);
        } else {
            try {
                validate(['value' => $input], $model);
                expect(false)->toBeTrue('expected a ValidationException');
            } catch (ValidationException $e) {
                expect($e->getErrors())->toBe(['value' => ["Must be a URL using an allowed protocol: 'https', 'http'"]]);
            }
        }
    })->with([
        'https allowed' => ['https://example.com', true],
        'http allowed' => ['http://example.com', true],
        'ftp rejected' => ['ftp://example.com', false],
    ]);

    it('accepts any scheme and host when both checks are off', function () {
        $model = new class extends BaseModel {
            #[Url]
            public mixed $value;
        };

        expect(validate(['value' => 'anything://host'], $model)->value)->toBe('anything://host');
    });

    it('rejects a non-string protocol list entry at construction time', function () {
        new Url(protocol: [5]);
    })->throws(TypeError::class, 'must contain only strings');

    it('rejects a non-string non-array protocol argument', function () {
        new Url(protocol: 5);
    })->throws(TypeError::class);
});

describe('ip validation edges', function () {
    it('validates ipv4 boundaries', function (string $input, bool $ok) {
        $model = new class extends BaseModel {
            #[Ip(version: 'v4')]
            public mixed $value;
        };

        if ($ok) {
            expect(validate(['value' => $input], $model)->value)->toBe($input);
        } else {
            try {
                validate(['value' => $input], $model);
                expect(false)->toBeTrue('expected a ValidationException');
            } catch (ValidationException $e) {
                expect($e->getErrors())->toBe(['value' => ['Must be a valid IP address']]);
            }
        }
    })->with([
        'zeros' => ['0.0.0.0', true],
        'max octets' => ['255.255.255.255', true],
        'octet overflow' => ['256.1.1.1', false],
        'too few parts' => ['1.2.3', false],
        'too many parts' => ['1.2.3.4.5', false],
        'leading zero' => ['01.2.3.4', false],
        'empty part' => ['1..2.3', false],
        'trailing dot' => ['1.2.3.', false],
        'leading dot' => ['.1.2.3', false],
        'non digit' => ['1.2.3.a', false],
        'empty' => ['', false],
    ]);

    it('validates ipv6 boundaries', function (string $input, bool $ok) {
        $model = new class extends BaseModel {
            #[Ip(version: 'v6')]
            public mixed $value;
        };

        if ($ok) {
            expect(validate(['value' => $input], $model)->value)->toBe($input);
        } else {
            try {
                validate(['value' => $input], $model);
                expect(false)->toBeTrue('expected a ValidationException');
            } catch (ValidationException $e) {
                expect($e->getErrors())->toBe(['value' => ['Must be a valid IP address']]);
            }
        }
    })->with([
        'compressed only' => ['::', true],
        'loopback' => ['::1', true],
        'trailing compression' => ['1::', true],
        'middle compression' => ['1::2', true],
        'compression with two groups' => ['::1:2', true],
        'full eight groups' => ['1:2:3:4:5:6:7:8', true],
        'nine groups' => ['1:2:3:4:5:6:7:8:9', false],
        'embedded ipv4' => ['::ffff:1.2.3.4', true],
        'embedded ipv4 invalid' => ['::ffff:1.2.3.256', false],
        'double compression' => ['1::2::3', false],
        'leading single colon' => [':1::2', false],
        'trailing single colon' => ['1:2:3:4:5:6:7:', false],
        'five digit group' => ['12345::', false],
        'four digit group' => ['1234::', true],
        'non hex group' => ['gggg::', false],
        'empty' => ['', false],
        'ipv4 is not v6' => ['1.2.3.4', false],
    ]);

    it('accepts both versions by default', function () {
        $model = new class extends BaseModel {
            #[Ip]
            public mixed $value;
        };

        expect(validate(['value' => '1.2.3.4'], $model)->value)->toBe('1.2.3.4');
        expect(validate(['value' => '::1'], $model)->value)->toBe('::1');
    });

    it('rejects an unknown version at construction time', function () {
        new Ip(version: 'v5');
    })->throws(\ValueError::class, 'must be "v4", "v6" or null');
});

describe('email tld and domain checks', function () {
    it('requires a tld of at least two characters', function (string $input, bool $ok) {
        $model = new class extends BaseModel {
            #[Email]
            public mixed $value;
        };

        if ($ok) {
            expect(validate(['value' => $input], $model)->value)->toBe($input);
        } else {
            try {
                validate(['value' => $input], $model);
                expect(false)->toBeTrue('expected a ValidationException');
            } catch (ValidationException $e) {
                expect($e->getErrors())->toBe(['value' => ['Must be a valid email address']]);
            }
        }
    })->with([
        'two char tld' => ['a@b.co', true],
        'one char tld' => ['a@b.c', false],
        'no dot at all' => ['a@b', false],
    ]);

    it('checks the domain against a list', function (string $input, bool $ok) {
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
                expect($e->getErrors())->toBe(['value' => ["Must be an email address on an allowed domain: 'example.com', 'example.org'"]]);
            }
        }
    })->with([
        'first allowed' => ['a@example.com', true],
        'second allowed' => ['a@example.org', true],
        'other rejected' => ['a@other.com', false],
    ]);
});

describe('checksum constraint edges', function () {
    it('validates luhn checksum boundaries', function (string $input, bool $ok) {
        $model = new class extends BaseModel {
            #[CreditCard]
            public mixed $value;
        };

        if ($ok) {
            expect(validate(['value' => $input], $model)->value)->toBe($input);
        } else {
            try {
                validate(['value' => $input], $model);
                expect(false)->toBeTrue('expected a ValidationException');
            } catch (ValidationException $e) {
                expect($e->getErrors())->toBe(['value' => ['Must be a valid credit card number']]);
            }
        }
    })->with([
        'visa test number' => ['4111111111111111', true],
        'one digit off' => ['4111111111111112', false],
        'non digit' => ['4111a11111111111', false],
        'too short' => ['411', false],
    ]);

    it('validates isbn10 and isbn13 boundaries', function (string $input, bool $ok) {
        $model = new class extends BaseModel {
            #[Isbn]
            public mixed $value;
        };

        if ($ok) {
            expect(validate(['value' => $input], $model)->value)->toBe($input);
        } else {
            try {
                validate(['value' => $input], $model);
                expect(false)->toBeTrue('expected a ValidationException');
            } catch (ValidationException $e) {
                expect($e->getErrors())->toBe(['value' => ['Must be a valid ISBN']]);
            }
        }
    })->with([
        'isbn10 with dashes' => ['0-306-40615-2', true],
        'isbn10 with X check digit' => ['0-8044-2957-X', true],
        'isbn10 bad check digit' => ['0-306-40615-3', false],
        'isbn13' => ['978-3-16-148410-0', true],
        'isbn13 bad' => ['978-3-16-148410-1', false],
        'letter in wrong position' => ['0-8044-295X-7', false],
    ]);
});

describe('alnum extra characters', function () {
    it('accepts extra characters only when declared', function () {
        $plain = new class extends BaseModel {
            #[Alnum]
            public mixed $value;
        };

        $withExtra = new class extends BaseModel {
            #[Alnum(extra: '-_')]
            public mixed $value;
        };

        expect(validate(['value' => 'ab-1'], $withExtra)->value)->toBe('ab-1');

        try {
            validate(['value' => 'ab-1'], $plain);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['value' => ['Must contain only letters and numbers']]);
        }

        try {
            validate(['value' => 'ab!'], $withExtra);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['value' => ['Must contain only letters and numbers']]);
        }
    });
});
