<?php

declare(strict_types=1);

namespace Attributes\Strictify\Tests\Integration\Validate;

use Attributes\Strictify\BaseModel;
use Attributes\Strictify\Exceptions\ValidationException;
use Attributes\Strictify\ModelConfigs;
use stdClass;
use ValueError;

use function Attributes\Strictify\validate;

describe('ModelConfigs argument and alias handling', function () {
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

    it('maps input keys through the alias generator', function (string $generator, string $inputKey) {
        $model = match ($generator) {
            'snake' => new #[ModelConfigs(aliasGenerator: 'snake')] class extends BaseModel {
                public string $userName;
            },
            'camel' => new #[ModelConfigs(aliasGenerator: 'camel')] class extends BaseModel {
                public string $userName;
            },
            'pascal' => new #[ModelConfigs(aliasGenerator: 'pascal')] class extends BaseModel {
                public string $userName;
            },
            'kebab' => new #[ModelConfigs(aliasGenerator: 'kebab')] class extends BaseModel {
                public string $userName;
            },
        };

        expect(validate([$inputKey => 'jane'], $model)->userName)->toBe('jane');
    })->with([
        'snake' => ['snake', 'user_name'],
        'camel' => ['camel', 'userName'],
        'pascal' => ['pascal', 'UserName'],
        'kebab' => ['kebab', 'user-name'],
    ]);

    it('maps kebab-case input keys with the kebab generator', function () {
        $model = new #[ModelConfigs(aliasGenerator: 'kebab')] class extends BaseModel {
            public string $userName;
        };

        expect(validate(['user-name' => 'jane'], $model)->userName)->toBe('jane');
    });

    it('lowercases string values when strToLower is set', function () {
        $model = new #[ModelConfigs(strToLower: true)] class extends BaseModel {
            public string $name;
        };

        expect(validate(['name' => 'JANE'], $model)->name)->toBe('jane');
    });

    it('uppercases string values when strToUpper is set', function () {
        $model = new #[ModelConfigs(strToUpper: true)] class extends BaseModel {
            public string $name;
        };

        expect(validate(['name' => 'jane'], $model)->name)->toBe('JANE');
    });

    it('strips whitespace from string values when stripWhitespace is set', function () {
        $model = new #[ModelConfigs(stripWhitespace: true)] class extends BaseModel {
            public string $name;
        };

        expect(validate(['name' => "  jane\t"], $model)->name)->toBe('jane');
    });
});

describe('type error message rendering', function () {
    it('renders basic, nullable, class and mixed hints', function (BaseModel $model, mixed $input, string $expected) {
        try {
            validate(['field' => $input], $model);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['field' => [$expected]]);
        }
    })->with([
        'int' => [new class extends BaseModel {
            public int $field;
        }, 'x', 'Must be integer'],
        'nullable int' => [new class extends BaseModel {
            public ?int $field;
        }, [], 'Must be integer or null'],
        'string or int' => [new class extends BaseModel {
            public string|int $field;
        }, [], 'Must be integer or string'],
        'three basic types' => [new class extends BaseModel {
            public string|int|bool $field;
        }, [], 'Must be boolean, integer or string'],
        'class type' => [new class extends BaseModel {
            public stdClass $field;
        }, [], 'Must be stdClass'],
    ]);

    it('reports a missing required field', function () {
        $model = new class extends BaseModel {
            public int $field;
        };

        try {
            validate([], $model);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['field' => ['Field is required']]);
        }
    });

    it('rejects extra inputs when the model forbids them', function () {
        $model = new #[ModelConfigs(extra: 'forbid')] class extends BaseModel {
            public int $field;
        };

        try {
            validate(['field' => 1, 'surprise' => 2], $model);
            expect(false)->toBeTrue('expected a ValidationException');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe(['surprise' => ['Extra inputs are not permitted']]);
        }
    });
});
