<?php

declare(strict_types=1);

namespace Attributes\Strictify\Internal;

use ReflectionFunctionAbstract;
use ReflectionParameter;

/**
 * One declared parameter of a call() target, with everything the value it
 * takes is checked against: the name it reads its payload from, the callable
 * that declares it, whether it is sensitive, and the #[CallConfigs] of the
 * callable. $plan is the compiled type hint, built on demand for a #[Union]
 * constraint declared on the parameter.
 *
 * @internal
 */
final class ParameterContext
{
    public ?TypePlan $plan = null;

    public function __construct(
        public readonly ReflectionParameter $parameter,
        public readonly string $fieldName,
        public readonly ReflectionFunctionAbstract $callable,
        public readonly bool $sensitive,
        public readonly ResolvedCallConfigs $configs,
    ) {}
}
