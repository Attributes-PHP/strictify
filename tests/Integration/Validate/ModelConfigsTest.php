<?php

declare(strict_types=1);

namespace Attributes\Strictify\Tests\Integration\Validate;

use Attributes\Strictify\BaseModel;
use Attributes\Strictify\Exceptions\InvalidBaseModelException;
use Attributes\Strictify\Exceptions\ValidationException;
use Attributes\Strictify\ModelConfigs;
use ValueError;

use function Attributes\Strictify\validate;

describe('validate function model configs handling', function () {
    it('uses default configs when no ModelConfigs attribute is present', function () {
        $model = new class extends BaseModel {
            public string $name;
        };

        $result = validate(['name' => 'John'], $model);
        expect($result->name)->toBe('John');
    });

    it('is strict by default', function () {
        $model = new class extends BaseModel {
            public int $age;
        };

        validate(['age' => '30'], $model);
    })->throws(ValidationException::class);

    it('allows opting out of strict mode', function () {
        $model = new
            #[ModelConfigs(strict: false)]
            class extends BaseModel {
                public int $age;
            };

        $result = validate(['age' => '30'], $model);
        expect($result->age)->toBe(30);
    });

    it('stopAtFirstError=true', function () {
        $model = new
            #[ModelConfigs(stopAtFirstError: true)]
            class extends BaseModel {
                public string $name;

                public string $email;
            };

        try {
            validate([], $model);
            expect(false)->toBeTrue();
        } catch (ValidationException $e) {
            $errors = $e->getErrors();
            expect(count($errors))->toBe(1);
        }
    });

    it('stopAtFirstError=false', function () {
        $model = new class extends BaseModel {
            public string $name;

            public string $email;
        };

        try {
            validate([], $model);
            expect(false)->toBeTrue();
        } catch (ValidationException $e) {
            $errors = $e->getErrors();
            expect(count($errors))->toBe(2);
            expect($errors)->toHaveKey('name')
                ->toHaveKey('email');
        }
    });

    it('aliasGenerator=pascal transforms property names to PascalCase', function () {
        $model = new
            #[ModelConfigs(aliasGenerator: 'pascal')]
            class extends BaseModel {
                public string $firstName;

                public string $lastName;

                public int $user2Id;
            };

        $result = validate(['FirstName' => 'John', 'LastName' => 'Doe', 'User2Id' => 123], $model);
        expect($result->firstName)->toBe('John');
        expect($result->lastName)->toBe('Doe');
        expect($result->user2Id)->toBe(123);
    });

    it('aliasGenerator=camel transforms property names to camelCase', function () {
        $model = new
            #[ModelConfigs(aliasGenerator: 'camel')]
            class extends BaseModel {
                public string $firstName;

                public string $lastName;

                public int $user2Id;
            };

        $result = validate(['firstName' => 'John', 'lastName' => 'Doe', 'user2Id' => 123], $model);
        expect($result->firstName)->toBe('John');
        expect($result->lastName)->toBe('Doe');
        expect($result->user2Id)->toBe(123);
    });

    it('aliasGenerator=snake transforms property names to snake_case', function () {
        $model = new
            #[ModelConfigs(aliasGenerator: 'snake')]
            class extends BaseModel {
                public string $firstName;

                public string $lastName;

                public int $user2Id;
            };

        $result = validate(['first_name' => 'John', 'last_name' => 'Doe', 'user2_id' => 123], $model);
        expect($result->firstName)->toBe('John');
        expect($result->lastName)->toBe('Doe');
        expect($result->user2Id)->toBe(123);
    });

    it('aliasGenerator=kebab transforms property names to kebab-case', function () {
        $model = new
            #[ModelConfigs(aliasGenerator: 'kebab')]
            class extends BaseModel {
                public string $firstName;

                public string $lastName;

                public int $user2Id;
            };

        $result = validate(['first-name' => 'John', 'last-name' => 'Doe', 'user2-id' => 123], $model);
        expect($result->firstName)->toBe('John');
        expect($result->lastName)->toBe('Doe');
        expect($result->user2Id)->toBe(123);
    });

    it('aliasGenerator throws error when using wrong property name', function () {
        $model = new
            #[ModelConfigs(aliasGenerator: 'snake')]
            class extends BaseModel {
                public string $firstName;
            };

        validate(['firstName' => 'John'], $model);
    })->throws(ValidationException::class);

    it('aliasGenerator throws error when passing invalid option', function () {
        $model = new
            #[ModelConfigs(aliasGenerator: 'invalid')]
            class extends BaseModel {
                public string $name;
            };

        validate(['name' => 'test'], $model);
    })->throws(
        InvalidBaseModelException::class,
        'Attributes\Strictify\ModelConfigs::__construct(): Argument #1 must be of one of the following options: pascal, camel, snake, kebab',
    );
});

describe('ModelConfigs option normalization', function () {
    it('normalizes the alias generator and extra values', function () {
        expect((new ModelConfigs(aliasGenerator: 'SNAKE'))->getAliasGenerator())->toBe('snake');
        expect((new ModelConfigs(extra: 'ALLOW'))->getExtra())->toBe('allow');
        expect((new ModelConfigs())->getAliasGenerator())->toBeNull();
        expect((new ModelConfigs())->getExtra())->toBeNull();
    });

    it('rejects an unknown alias generator', function () {
        new ModelConfigs(aliasGenerator: 'bogus');
    })->throws(ValueError::class, 'pascal, camel, snake, kebab');

    it('rejects an unknown extra mode', function () {
        new ModelConfigs(extra: 'bogus');
    })->throws(ValueError::class, 'ignore, forbid, allow');
});
