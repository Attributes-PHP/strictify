<?php

declare(strict_types=1);

namespace Attributes\Strictify;

#[\Attribute(\Attribute::TARGET_FUNCTION | \Attribute::TARGET_METHOD)]
readonly class Depends {}
