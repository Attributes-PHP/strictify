<?php

declare(strict_types=1);

namespace Attributes\Strictify\Tests\Integration\Validate;

use Attributes\Strictify\BaseModel;

use function Attributes\Strictify\validate;

describe('validate function edge cases', function () {
    it('handles model with no properties', function () {
        $model = new class extends BaseModel {};

        $result = validate([], $model);
        expect($result)->toBeInstanceOf(BaseModel::class);
    });

    it('handles raw data with extra fields not in model', function () {
        $model = new class extends BaseModel {
            public string $name;
        };

        $result = validate(['name' => 'John', 'extra' => 'ignored'], $model);
        expect($result->name)->toBe('John');
    });
});
