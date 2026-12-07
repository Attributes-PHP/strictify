<?php

declare(strict_types=1);

namespace Attributes\Strictify\Fields;

/**
 * The root of every constraint, native or userland: Constraint extends it
 * for a class the engine runs through validate()/message(), and
 * NativeConstraint extends it for a built-in the extension implements in C.
 */
interface BaseConstraint extends Field {}
