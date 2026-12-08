<?php

declare(strict_types=1);

namespace Attributes\Strictify\Tests\Models;

use Attributes\Strictify\BaseModel;

/*
 * A model no test file references at compile time, so the classmap autoloader
 * loads it only when the engine resolves the type hint that names it.
 */
class LazyHydrationModel extends BaseModel
{
    public string $name;
}
