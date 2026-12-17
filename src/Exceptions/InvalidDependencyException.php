<?php

declare(strict_types=1);

namespace Attributes\Strictify\Exceptions;

/**
 * A point marked #[Depends] holds a definition it cannot build: the marker
 * asks for a callable factory, so a definition holding a plain value is a
 * wiring mistake rather than a data error.
 */
class InvalidDependencyException extends \Error implements StrictifyThrowable {}
