<?php

declare(strict_types=1);

namespace Attributes\Strictify\Tests\Integration\Constraints;

use Attributes\Strictify\BaseModel;
use Attributes\Strictify\Exceptions\ValidationException;
use Attributes\Strictify\Fields\Constraints\Url;
use Attributes\Strictify\Fields\ErrorMessage;
use TypeError;

use function Attributes\Strictify\validate;

describe('Url constraint', function () {
    it('accepts valid values', function (mixed $value) {
        $model = new class extends BaseModel {
            #[Url]
            public mixed $value;
        };

        $result = validate(['value' => $value], $model);
        expect($result->value)->toBe($value);
    })->with([
        'https://example.com/path?q=1',
        'http://localhost:8080',
        'ftp://files.example.com/x',
        'https://example.com',
        'http://localhost:8080/path?q=1#frag',
        'ftp://user:pass@host.example.com/',
        'a://b',
        'svn+ssh://example.com/repo',
    ]);

    it('reports an error for invalid values', function (mixed $value) {
        $model = new class extends BaseModel {
            #[Url]
            public mixed $value;
        };

        try {
            validate(['value' => $value], $model);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['value' => ['Must be a valid URL']]);
        }
    })->with([
        'example.com',
        '://no-scheme',
        '//no-scheme',
        'https://exa mple.com',
        42,
        '1http://x', // scheme must start with a letter
        'http:/x', // missing second slash
        'http://', // empty authority
        'https://',
        'http://exa mple.com', // whitespace
        '://x',
        '',
    ]);
});

describe('Url $protocol restriction', function () {
    it('accepts schemes on the declared string, ignoring case and separators', function (string $value) {
        $model = new class extends BaseModel {
            #[Url(protocol: 'https')]
            public string $value;
        };

        $result = validate(['value' => $value], $model);
        expect($result->value)->toBe($value);
    })->with([
        'https://example.com',
        'HTTPS://example.com',
        'https://example.com/path?q=1',
    ]);

    it('accepts any scheme in the declared array', function (string $value) {
        $model = new class extends BaseModel {
            #[Url(protocol: ['http', 'https'])]
            public string $value;
        };

        $result = validate(['value' => $value], $model);
        expect($result->value)->toBe($value);
    })->with([
        'http://example.com',
        'https://example.com',
        'http://www.another.co.uk',
        'https://www.another.co.uk',
    ]);

    it('tolerates the separators written in the declared protocol', function () {
        $withSlashes = new class extends BaseModel {
            #[Url(protocol: 'https://')]
            public string $value;
        };
        $withColon = new class extends BaseModel {
            #[Url(protocol: 'https:')]
            public string $value;
        };
        $uppercase = new class extends BaseModel {
            #[Url(protocol: 'HTTPS')]
            public string $value;
        };

        foreach ([$withSlashes, $withColon, $uppercase] as $model) {
            expect(validate(['value' => 'https://example.com'], $model)->value)->toBe('https://example.com');
        }
    });

    it('reports an error for a scheme outside the declared list', function (string $invalidProtocolUrl) {
        $model = new class extends BaseModel {
            #[Url(protocol: ['http', 'https'])]
            public string $value;
        };

        try {
            validate(['value' => $invalidProtocolUrl], $model);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['value' => ["Must be a URL using an allowed protocol: 'http', 'https'"]]);
        }
    })->with([
        'ftp://hello.com',
        'http2://another.co.uk',
        'https2://hello.com',
    ]);
});

describe('Url $domain restriction', function () {
    it('accepts the declared host, ignoring port and userinfo', function (string $value) {
        $model = new class extends BaseModel {
            #[Url(domain: 'example.com')]
            public string $value;
        };

        $result = validate(['value' => $value], $model);
        expect($result->value)->toBe($value);
    })->with([
        'https://example.com',
        'https://EXAMPLE.com/path',
        'http://example.com:8443/x',
        'ftp://user:pass@example.com/x',
        'https://user:secret@example.com:8443/path?q=1',
        'http://EXAMPLE.com',
        'https://example.com?q=1', // query without a path
        'https://example.com#f', // fragment without a path
        'https://user:pass@example.com:8080/path?q=1#f', // userinfo, port and fragment
    ]);

    it('accepts any host in the declared array', function (string $value) {
        $model = new class extends BaseModel {
            #[Url(domain: ['example.com', 'example.org'])]
            public string $value;
        };

        $result = validate(['value' => $value], $model);
        expect($result->value)->toBe($value);
    })->with([
        'https://example.com',
        'https://example.org',
        'ftp://example.com',
        'https://EXAMPLE.com/path',
        'http://example.com:8443/x',
        'ftp://user:pass@example.org/x',
        'https://user:secret@example.org:8443/path?q=1',
        'http://EXAMPLE.org',
    ]);

    it('reports an error for a host outside the declared list', function (string $invalidUrl) {
        $model = new class extends BaseModel {
            #[Url(domain: ['example.com', 'example.org'])]
            public string $value;
        };

        try {
            validate(['value' => $invalidUrl], $model);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['value' => [
                "Must be a URL on an allowed domain: 'example.com', 'example.org'",
            ]]);
        }
    })->with([
        'https://other.com',
        'http://other.com',
        'ftp://other.com',
        'http://other.co.uk',
        'http://example.co.uk',
    ]);

    it('matches the whole host: subdomains and suffixed hosts are not implied', function (string $invalidUrl) {
        $model = new class extends BaseModel {
            #[Url(domain: 'example.com')]
            public string $value;
        };

        try {
            validate(['value' => $invalidUrl], $model);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['value' => ["Must be a URL on an allowed domain: 'example.com'"]]);
        }
    })->with([
        'http://hello.example.com',
        'https://world.example.com',
        'ftp://world.example.com',
        'ftp://user:pass@ftp.example.com/x',
        'https://example.com.evil.com', // the declared host as a prefix
        'https://user:pw@other.com:8080/x', // userinfo and port on another host
        'https://other.com?q=1', // query right after the authority
        'https://other.com#f', // fragment right after the authority
    ]);
});

describe('Url $protocol and $domain combined', function () {
    it('accepts a URL satisfying both restrictions', function () {
        $model = new class extends BaseModel {
            #[Url(protocol: 'https', domain: 'example.com')]
            public string $value;
        };

        $result = validate(['value' => 'https://example.com/x'], $model);
        expect($result->value)->toBe('https://example.com/x');
    });

    it('reports the protocol error first', function () {
        $model = new class extends BaseModel {
            #[Url(protocol: 'https', domain: 'example.com')]
            public string $value;
        };

        try {
            validate(['value' => 'http://gmail.com'], $model);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['value' => ["Must be a URL using an allowed protocol: 'https'"]]);
        }
    });

    it('reports the domain error when only the host is wrong', function () {
        $model = new class extends BaseModel {
            #[Url(protocol: 'https', domain: 'example.com')]
            public string $value;
        };

        try {
            validate(['value' => 'https://gmail.com'], $model);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['value' => ["Must be a URL on an allowed domain: 'example.com'"]]);
        }
    });

    it('keeps the format error for malformed URLs', function (string $invalidUrl) {
        $model = new class extends BaseModel {
            #[Url(protocol: 'https', domain: 'example.com')]
            public string $value;
        };

        try {
            validate(['value' => $invalidUrl], $model);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['value' => ['Must be a valid URL']]);
        }
    })->with([
        'https://exa mple.com',
        ' ',
        '%s',
        'not a url',
    ]);

    it('overrides the new error messages with their keys', function () {
        $model = new class extends BaseModel {
            #[Url(protocol: 'https')]
            #[ErrorMessage(urlProtocol: 'Only https links please')]
            public string $value;
        };

        try {
            validate(['value' => 'ftp://files.example.com/x'], $model);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['value' => ['Only https links please']]);
        }
    });
});

describe('Url constructor arguments', function () {
    it('validates arguments at compile time', function () {
        expect((new Url(protocol: ''))->argError())->toBe('$protocol must not be empty.');
        expect((new Url(protocol: []))->argError())->toBe('$protocol must declare at least one entry.');
        expect((new Url(domain: ['ok', '']))->argError())->toBe('$domain must not contain an empty string.');
        expect((new Url)->argError())->toBeNull();
    });

    it('defaults both to null and keeps them as given', function () {
        expect((new Url)->protocol)->toBeNull()
            ->and((new Url)->domain)
            ->toBeNull()
            ->and((new Url(null, null))->protocol)
            ->toBeNull()
            ->and((new Url('https'))->protocol)
            ->toBe('https')
            ->and((new Url('https'))->domain)
            ->toBeNull()
            ->and((new Url(null, 'example.com'))->domain)
            ->toBe('example.com')
            ->and((new Url(['http', 'https'], ['example.com']))->protocol)
            ->toBe(['http', 'https'])
            ->and((new Url(['http', 'https'], ['example.com']))->domain)
            ->toBe(['example.com']);
    });

    it('throws a TypeError for unsupported argument types', function (
        mixed $protocol,
        mixed $domain,
        string $errorMessage,
    ) {
        expect(fn () => new Url($protocol, $domain))->toThrow(TypeError::class, $errorMessage);
    })->with([
        // Protocol
        'protocol int' => [42, null, 'Argument #1 ($protocol) must be of type array|string|null, int given'],
        'protocol bool' => [true, null, 'Argument #1 ($protocol) must be of type array|string|null, true given'],
        'protocol object' => [
            new \stdClass,
            null,
            'Argument #1 ($protocol) must be of type array|string|null, stdClass given',
        ],
        'protocol array with null' => [
            [null, 'https'],
            null,
            'Argument #1 ($protocol) must contain only strings, null given',
        ],
        'protocol array with int' => [
            ['https', 1],
            null,
            'Argument #1 ($protocol) must contain only strings, int given',
        ],
        'protocol array with float' => [
            ['https', 'http', 1.6],
            null,
            'Argument #1 ($protocol) must contain only strings, float given',
        ],
        'protocol array with bool' => [
            ['https', true],
            null,
            'Argument #1 ($protocol) must contain only strings, true given',
        ],
        'protocol array with array' => [
            ['https', ['ex.com']],
            null,
            'Argument #1 ($protocol) must contain only strings, array given',
        ],
        'protocol array with object' => [
            [new \stdClass, 'https'],
            null,
            'Argument #1 ($protocol) must contain only strings, stdClass given',
        ],
        // Domain
        'domain int' => [null, 42, 'Argument #2 ($domain) must be of type array|string|null, int given'],
        'domain bool' => [null, false, 'Argument #2 ($domain) must be of type array|string|null, false given'],
        'domain array with null' => [
            null,
            ['example.com', null],
            'Argument #2 ($domain) must contain only strings, null given',
        ],
        'domain array with int' => [
            null,
            ['example.com', 1],
            'Argument #2 ($domain) must contain only strings, int given',
        ],
        'domain array with float' => [
            null,
            ['example.com', 1.5],
            'Argument #2 ($domain) must contain only strings, float given',
        ],
        'domain array with bool' => [
            null,
            ['example.com', false],
            'Argument #2 ($domain) must contain only strings, false given',
        ],
        'domain array with array' => [
            null,
            ['example.com', ['hey.com']],
            'Argument #2 ($domain) must contain only strings, array given',
        ],
        'domain array with object' => [
            null,
            ['example.com', new \stdClass],
            'Argument #2 ($domain) must contain only strings, stdClass given',
        ],
    ]);
});
