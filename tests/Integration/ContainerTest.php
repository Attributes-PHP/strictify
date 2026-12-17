<?php

declare(strict_types=1);

namespace Attributes\Strictify\Tests\Integration;

use Attributes\Strictify\BaseModel;
use Attributes\Strictify\Container;
use Attributes\Strictify\Exceptions\NotFoundException;
use Attributes\Strictify\Exceptions\ValidationException;
use ReflectionParameter;
use ReflectionProperty;
use stdClass;

use function Attributes\Strictify\call;

class ContainerAddress extends BaseModel
{
    public string $city;
}

class ContainerUser extends BaseModel
{
    public string $name;

    public string $role;

    public ContainerAddress $address;
}

function container_user(ContainerUser $user): ContainerUser
{
    return $user;
}

describe('container lookup', function () {
    it('resolves a definition by name', function () {
        $parameter = new ReflectionParameter(fn (string $value) => $value, 0);
        $container = new Container(['value' => 'from-container']);

        expect($container->get('value', $parameter))->toBe('from-container');
    });

    it('resolves a definition by position', function () {
        $parameter = new ReflectionParameter(fn (string $value) => $value, 0);
        $container = new Container([7]);

        expect($container->get(0, $parameter))->toBe(7);
    });

    it('hands a factory definition over as it is', function () {
        $parameter = new ReflectionParameter(fn (int $value) => $value, 0);
        $factory = fn (): int => 20;
        $container = new Container(['value' => $factory]);

        // The #[Depends] marker of the consumer asks for the build, not get()
        expect($container->get('value', $parameter))->toBe($factory);
    });

    it('hands over an untagged closure as the value itself', function () {
        $parameter = new ReflectionParameter(fn (stdClass $value) => $value, 0);
        $factory = fn (): int => 20;
        $container = new Container(['value' => $factory]);

        expect($container->get('value', $parameter))->toBe($factory);
    });

    it('throws a NotFoundException for a definition it does not hold', function () {
        $parameter = new ReflectionParameter(fn (string $value) => $value, 0);

        expect(fn () => (new Container)->get('value', $parameter))
            ->toThrow(NotFoundException::class, 'No definition for "value".');
    });
});

describe('container as call() dependencies', function () {
    it('hands the parameter declaration to the container', function () {
        $container = new class(['id' => 7]) extends Container {
            public ?ReflectionParameter $seen = null;

            public function get(string|int $id, ReflectionParameter|ReflectionProperty $reflection): mixed
            {
                if ($reflection instanceof ReflectionParameter) {
                    $this->seen = $reflection;
                }

                return parent::get($id, $reflection);
            }
        };

        $result = call(fn (int $id): int => $id, [], $container);

        expect($result)->toBe(7);
        expect($container->seen?->getName())->toBe('id');
    });

    it('falls back to the declared default when the container has no definition', function () {
        $result = call(fn (int $id = 99): int => $id, [], new Container);

        expect($result)->toBe(99);
    });

    it('reports a required parameter the container cannot resolve', function () {
        expect(fn () => call(fn (int $id): int => $id, [], new Container))
            ->toThrow(ValidationException::class, 'Invalid data');
    });
});

describe('container for nested model properties', function () {
    it('hydrates a nested model the payload leaves empty', function () {
        $container = new Container(['address' => ['city' => 'Lisbon']]);

        $user = call(
            container_user(...),
            [
                'user' => ['name' => 'Andre', 'role' => 'admin'],
            ],
            $container,
        );

        expect($user->address->city)->toBe('Lisbon');
    });

    it('fills a scalar property the payload leaves empty', function () {
        $container = new Container(['role' => 'admin']);

        $user = call(
            container_user(...),
            [
                'user' => ['name' => 'Andre', 'address' => ['city' => 'Lisbon']],
            ],
            $container,
        );

        expect($user->role)->toBe('admin');
    });

    it('keeps the payload value over the container definition', function () {
        $container = new Container([
            'role' => 'admin',
            'address' => ['city' => 'Porto'],
        ]);

        $user = call(
            container_user(...),
            [
                'user' => [
                    'name' => 'Andre',
                    'role' => 'member',
                    'address' => ['city' => 'Lisbon'],
                ],
            ],
            $container,
        );

        expect($user->role)->toBe('member');
        expect($user->address->city)->toBe('Lisbon');
    });

    it('hands the property declaration to the container', function () {
        $container = new class(['address' => ['city' => 'Lisbon']]) extends Container {
            public ?ReflectionProperty $seen = null;

            public function get(string|int $id, ReflectionParameter|ReflectionProperty $reflection): mixed
            {
                if ($reflection instanceof ReflectionProperty) {
                    $this->seen = $reflection;
                }

                return parent::get($id, $reflection);
            }
        };

        call(
            container_user(...),
            [
                'user' => ['name' => 'Andre', 'role' => 'admin'],
            ],
            $container,
        );

        expect($container->seen?->getName())->toBe('address');
        expect($container->seen?->getDeclaringClass()->getName())->toBe(ContainerUser::class);
    });

    it('reports a property the container cannot resolve', function () {
        try {
            call(
                container_user(...),
                [
                    'user' => ['name' => 'Andre', 'address' => ['city' => 'Lisbon']],
                ],
                new Container,
            );
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe([
                'user.role' => ['Field is required'],
            ]);
        }
    });

    it('leaves validate() without a container argument', function () {
        expect((new \ReflectionFunction('Attributes\\Strictify\\validate'))->getNumberOfParameters())->toBe(3);
    });
});
