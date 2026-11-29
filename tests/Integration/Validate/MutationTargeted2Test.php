<?php

declare(strict_types=1);

namespace Attributes\Strictify\Tests\Integration\Validate;

use Attributes\Strictify\BaseModel;
use Attributes\Strictify\Exceptions\ValidationException;
use Attributes\Strictify\Fields\Constraints\Url;

use function Attributes\Strictify\call;
use function Attributes\Strictify\validate;

class MutationTargeted2Greeter
{
    public static function hello(string $name): string
    {
        return 'hello '.$name;
    }

    public function hi(string $name): string
    {
        return 'hi '.$name;
    }
}

class MutationTargeted2Invokable
{
    public function __invoke(string $name): string
    {
        return 'yo '.$name;
    }
}

describe('url authority delimiters', function () {
    it('treats ? and # as authority end when checking the domain', function (string $input, bool $ok) {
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
                expect($e->getErrors())->toBe(['value' => ["Must be a URL on an allowed domain: 'example.com'"]]);
            }
        }
    })->with([
        'query without path' => ['https://example.com?q=1', true],
        'fragment without path' => ['https://example.com#f', true],
        'query on wrong host' => ['https://other.com?q=1', false],
        'fragment on wrong host' => ['https://other.com#f', false],
    ]);
});

describe('call() callable forms', function () {
    it('calls a Class::method string', function () {
        expect(call(MutationTargeted2Greeter::class.'::hello', [], ['bob']))->toBe('hello bob');
    });

    it('calls an array callable', function () {
        expect(call([new MutationTargeted2Greeter, 'hi'], [], ['bob']))->toBe('hi bob');
    });

    it('calls an invokable object', function () {
        expect(call(new MutationTargeted2Invokable, [], ['bob']))->toBe('yo bob');
    });
});
