<?php

declare(strict_types=1);

namespace Attributes\Strictify\Fields;

/**
 * Contract for attributes that resolve a field value through resolve().
 *
 * setFieldName() receives the resolved alias or field name before resolve().
 * Implementations must provide a public resolve() method returning mixed. Its
 * signature is intentionally not declared so required typed dependency
 * parameters remain valid. Throw \Attributes\Strictify\Exceptions\NotFoundException
 * when no value can be provided so Strictify can apply the field's default or
 * required-value rule.
 */
interface Dependency
{
    public function setFieldName(string $fieldName): void;
}
