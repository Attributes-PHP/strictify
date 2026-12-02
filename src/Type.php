<?php

declare(strict_types=1);

namespace Attributes\Strictify;

enum Type: int
{
    case bool = 12;

    case int = 16;

    case float = 32;

    case string = 64;

    case null = 2;

    case sequence = 128;

    case dict = 268_435_456;

    case object = 256;
}
