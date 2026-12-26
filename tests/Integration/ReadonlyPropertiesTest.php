<?php

declare(strict_types=1);

namespace Attributes\Strictify\Tests\Integration;

use Attributes\Strictify\BaseModel;
use Error;

use function Attributes\Strictify\validate;

it('initializes a readonly property once but refuses to modify it', function () {
    $model = new class extends BaseModel {
        public readonly int $id;
    };

    validate(['id' => 1], $model);
    expect($model->id)->toBe(1);

    expect(fn () => validate(['id' => 2], $model))
        ->toThrow(Error::class, 'Cannot modify readonly property');
});

it('still rewrites non-readonly properties on re-validation', function () {
    $model = new class extends BaseModel {
        public int $id;
    };

    validate(['id' => 1], $model);
    validate(['id' => 2], $model);

    expect($model->id)->toBe(2);
});
