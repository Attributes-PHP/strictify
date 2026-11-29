<?php

declare(strict_types=1);

namespace Attributes\Strictify\Tests\Integration\Constraints;

use Attributes\Strictify\BaseModel;
use Attributes\Strictify\Exceptions\ValidationException;
use Attributes\Strictify\Fields\Constraints\Url;

use function Attributes\Strictify\validate;

describe('Url constraint boundaries', function () {
    it('accepts valid URLs', function (string $value) {
        $model = new class extends BaseModel {
            #[Url]
            public mixed $value;
        };

        expect(validate(['value' => $value], $model)->value)->toBe($value);
    })->with([
        'https://example.com',
        'http://localhost:8080/path?q=1#frag',
        'ftp://user:pass@host.example.com/',
        'a://b',
        'svn+ssh://example.com/repo',
    ]);

    it('rejects invalid URL formats', function (string $value) {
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
        'example.com',          // no scheme
        '1http://x',            // scheme must start with a letter
        'http:/x',              // missing second slash
        'http://',              // empty authority
        'http://exa mple.com',  // whitespace
        '://x',
        '',
        42,
    ]);

    it('enforces the allowed protocol and reports the scheme', function (string $input, bool $ok, string $message) {
        $model = new class extends BaseModel {
            #[Url(protocol: ['https', 'ftp'])]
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
        'https://example.com' => ['https://example.com', true, ''],
        'ftp://example.com' => ['ftp://example.com', true, ''],
        'http://example.com' => ['http://example.com', false, "Must be a URL using an allowed protocol: 'https', 'ftp'"],
    ]);

    it('accepts protocol entries written with separators', function () {
        $model = new class extends BaseModel {
            #[Url(protocol: 'https://')]
            public mixed $value;
        };

        expect(validate(['value' => 'https://example.com'], $model)->value)->toBe('https://example.com');
    });

    it('enforces the allowed domain, ignoring userinfo and port', function (string $input, bool $ok, string $message) {
        $model = new class extends BaseModel {
            #[Url(domain: 'example.com')]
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
        'https://example.com' => ['https://example.com', true, ''],
        'https://user:secret@example.com:8443/path?q=1' => ['https://user:secret@example.com:8443/path?q=1', true, ''],
        'https://EXAMPLE.com' => ['https://EXAMPLE.com', true, ''],
        'https://other.com' => ['https://other.com', false, "Must be a URL on an allowed domain: 'example.com'"],
    ]);

    it('reports the plain URL error when the format itself is invalid', function () {
        $model = new class extends BaseModel {
            #[Url(protocol: 'https', domain: 'example.com')]
            public mixed $value;
        };

        try {
            validate(['value' => 'not a url'], $model);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['value' => ['Must be a valid URL']]);
        }
    });

    it('validates constructor list arguments at compile time', function () {
        expect((new Url(protocol: ''))->argError())->toBe('$protocol must not be empty.');
        expect((new Url(protocol: []))->argError())->toBe('$protocol must declare at least one entry.');
        expect((new Url(domain: ['ok', '']))->argError())->toBe('$domain must not contain an empty string.');
        expect((new Url())->argError())->toBeNull();
    });
});
