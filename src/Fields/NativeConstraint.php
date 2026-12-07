<?php

declare(strict_types=1);

namespace Attributes\Strictify\Fields;

/**
 * A constraint the extension implements in C: the engine runs it, so it
 * declares no validate() or message(). Userland constraints implement
 * Constraint instead.
 */
interface NativeConstraint extends BaseConstraint {}
