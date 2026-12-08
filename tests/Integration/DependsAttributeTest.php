<?php

declare(strict_types=1);

namespace Attributes\Strictify\Tests\Integration;

use Attributes\Strictify\Depends;
use ReflectionFunction;
use ReflectionMethod;

it('Depends is a valid PHP Attribute for functions and methods', function () {
    $function = new ReflectionFunction(depends_test_target(...));
    $method = new ReflectionMethod(DependsTestTarget::class, 'handle');
    $closure = new ReflectionFunction(#[Depends] fn (): int => 123);

    expect($function->getAttributes(Depends::class))->toHaveCount(1);
    expect($method->getAttributes(Depends::class))->toHaveCount(1);
    expect($closure->getAttributes(Depends::class))->toHaveCount(1);

    expect($function->getAttributes()[0]->newInstance())->toBeInstanceOf(Depends::class);
    expect($method->getAttributes()[0]->newInstance())->toBeInstanceOf(Depends::class);
});

#[Depends]
function depends_test_target(): int
{
    return 123;
}

class DependsTestTarget
{
    #[Depends]
    public function handle(): int
    {
        return 123;
    }
}
