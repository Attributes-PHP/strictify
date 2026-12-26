<?php

declare(strict_types=1);

namespace Attributes\Strictify;

use Attributes\Strictify\Internal\DepthGuard;
use Attributes\Strictify\Internal\Hydrator;
use Attributes\Strictify\Internal\RunState;

/**
 * Validates a raw data array against the type hints and attributes of a
 * BaseModel instance, and returns the hydrated model.
 *
 * $maxDepth caps how deeply the payload may nest models or array shapes
 * (default 512); past the limit a MaxDepthException is thrown instead of
 * exhausting the stack.
 *
 * The run validates in the strict_types of the file that calls validate(),
 * unless the model declares its own #[ModelConfigs(strict:)].
 *
 * @throws Exceptions\ValidationException when any field fails validation
 * @throws Exceptions\MaxDepthException when the payload nests too deeply
 */
function validate(array $rawData, BaseModel $model, int $maxDepth = DepthGuard::DEFAULT_LIMIT): BaseModel
{
    if ($maxDepth < 1) {
        throw new \ValueError(sprintf('Argument #3 ($maxDepth) must be greater than 0, %d given', $maxDepth));
    }

    $previous = RunState::enter(null);

    try {
        return DepthGuard::withLimit($maxDepth, static fn (): BaseModel => Hydrator::hydrate($rawData, $model));
    } finally {
        RunState::restore($previous);
    }
}

/**
 * Calls a function or callable with validated models.
 *
 * $params holds the arguments in either shape: an entry named after a
 * parameter, or positional entries consumed in order. A BaseModel parameter
 * hydrates from the params entry named after it, from the next positional
 * params entry, or from a dependency named after it, through the same engine
 * validate() uses. Every other parameter takes a params entry named after
 * it, the next positional params entry, a dependency named after it, or the
 * next positional dependency. A parameter carrying #[Fields\Alias] reads its
 * entries and reports its errors under the alias name instead, and model
 * errors carry that field name as their path prefix. A union type hint with
 * exactly one BaseModel arm hydrates that model from an array payload, like a
 * plain model parameter; a payload that belongs to another arm is passed
 * through untouched. A parameter whose type hint names a class that does not
 * exist is reported as a field error, one message per missing class arm of a
 * union, intersection or DNF hint; a nullable hint still accepts null and
 * reports its missing classes only for a non-null value.
 * The value of a parameter follows the #[CallConfigs] of the callable the way
 * a model property follows the ModelConfigs of its class: the string
 * normalizations, the alias generator and the strict/loose mode apply, and
 * the constraint attributes the parameter declares run on the value it takes.
 * A parameter left without a value is a field error under its field name, and
 * a #[\SensitiveParameter] or #[Sensitive] parameter keeps its value out of
 * every message call() renders.
 *
 * $dependencies may be a plain array or a Container; keys no parameter asks
 * for are ignored. A parameter or a model property carrying #[Depends] has
 * the definition named after it built by a callable factory: the factory is
 * invoked, with the definitions its own parameters name as its arguments,
 * and the result is injected, while any other point takes the definition as
 * it is, a closure included. A marker carrying useCache: true reuses the value
 * an earlier point of the same field built during the run; a nested call()
 * shares that file, and Depends::cacheScope(per: 'request') keeps it across
 * runs. The source of a call also answers for the properties of a model the
 * call hydrates, and a Container receives the declaration behind every id it
 * resolves.
 *
 * $maxDepth applies to the validation of the model arguments (default 512).
 *
 * $strict sets the strictness of the scalar parameters of the callable for
 * one run, when its #[CallConfigs] leaves strict undeclared: true requires
 * the declared type, false coerces like a loose-mode property. It defaults
 * to null, which falls through to the strict_types of the file that calls
 * call(). A #[CallConfigs(strict:)] of the callable always wins, and model
 * parameters keep their own #[ModelConfigs] either way. A call() nested in
 * the run does not inherit the mode: it resolves its own, from its $strict
 * argument and the strict_types of the file that writes it.
 *
 * @throws Exceptions\CallException when a required sensitive parameter has no value
 * @throws Exceptions\ValidationException when a parameter fails validation
 */
function call(
    string|callable $function,
    array $params,
    array|Container $dependencies = [],
    int $maxDepth = DepthGuard::DEFAULT_LIMIT,
    ?bool $strict = null,
): mixed {
    if ($maxDepth < 1) {
        throw new \ValueError(sprintf('Argument #4 ($maxDepth) must be greater than 0, %d given', $maxDepth));
    }

    $previous = RunState::enter($strict);

    try {
        return DepthGuard::withLimit($maxDepth, static fn (): mixed => Internal\Caller::call(
            $function,
            $params,
            $dependencies,
        ));
    } finally {
        RunState::restore($previous);
    }
}
