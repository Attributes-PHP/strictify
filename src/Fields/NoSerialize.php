<?php

declare(strict_types=1);

namespace Attributes\Strictify\Fields;

#[\Attribute(\Attribute::TARGET_PROPERTY)]
readonly class NoSerialize implements Field {}
