<?php

// Deliberately no declare(strict_types=1): these callers exercise call() and
// validate() from a file that omits it, the counterpart of the test file.

namespace Attributes\Strictify\Tests\Integration\StrictTypes;

use Attributes\Strictify\BaseModel;
use Attributes\Strictify\CallConfigs;

use function Attributes\Strictify\call;
use function Attributes\Strictify\validate;

// The engine's own call from this file coerces, so the tests can prove the
// fixture really omits strict_types
function direct_bool_flag(): bool
{
    // @mago-ignore lint:no-boolean-flag-parameter
    $flag = fn (bool $flag): bool => $flag;

    return $flag('yes');
}

// No #[CallConfigs] and no $strict: the file omits strict_types, so call()
// coerces like the engine does for a direct call from here
function call_bool_flag(): bool
{
    // @mago-ignore lint:no-boolean-flag-parameter
    return call(fn (bool $flag): bool => $flag, ['flag' => 'yes']);
}

function call_loose_bool_flag(): bool
{
    // @mago-ignore lint:no-boolean-flag-parameter
    return call(#[CallConfigs(strict: false)] fn (bool $flag): bool => $flag, ['flag' => 'yes']);
}

function validate_bool_flag(BaseModel $model): bool
{
    return validate(['flag' => 'yes'], $model)->flag;
}
