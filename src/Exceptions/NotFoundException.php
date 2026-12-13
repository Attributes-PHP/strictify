<?php

declare(strict_types=1);

namespace Attributes\Strictify\Exceptions;

/**
 * Thrown by Container::get() when the container holds no definition for the
 * id it was asked for. call() catches it to fall back to the declared
 * default and then to its own "Field is required" / "Must be <class>"
 * errors, so an absent definition never changes the shape of a payload.
 */
class NotFoundException extends \Exception implements StrictifyThrowable {}
