<?php

declare(strict_types=1);

namespace Attributes\Strictify\Fields;

use Attributes\Strictify\CallConfigs;
use Attributes\Strictify\ModelConfigs;

interface ConfigAwareConstraint extends Constraint
{
    public function setConfigs(ModelConfigs|CallConfigs $configs): void;
}
