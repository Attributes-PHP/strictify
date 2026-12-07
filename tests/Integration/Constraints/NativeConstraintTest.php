<?php

declare(strict_types=1);

namespace Attributes\Strictify\Tests\Integration\Constraints;

use Attributes\Strictify\Fields\BaseConstraint;
use Attributes\Strictify\Fields\Constraint;
use Attributes\Strictify\Fields\Field;
use Attributes\Strictify\Fields\NativeConstraint;

#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class NotNative implements Constraint
{
    public function validate(mixed $value): bool
    {
        return true;
    }

    public function message(): string
    {
        return 'Never reported';
    }
}

describe('NativeConstraint', function () {
    it('is implemented by every built-in constraint', function () {
        $constraints = array_filter(
            get_declared_classes(),
            static fn (string $class): bool => str_starts_with($class, 'Attributes\\Strictify\\Fields\\Constraints\\'),
        );

        // get_declared_classes() never autoloads, so on the PHP implementation
        // add the classes on disk that this run has not loaded yet.
        if (! extension_loaded('attributes-strictify')) {
            $constraints = array_unique([
                ...array_values($constraints),
                ...array_map(
                    static fn (string $file): string => 'Attributes\\Strictify\\Fields\\Constraints\\'
                    .basename($file, '.php'),
                    (array) glob(__DIR__.'/../../../src/Fields/Constraints/*.php'),
                ),
            ]);
        }

        expect($constraints)->not->toBeEmpty();
        expect($constraints)->each->toImplement(NativeConstraint::class);
    });

    it('extends Field', function () {
        expect(is_subclass_of(NativeConstraint::class, Field::class))->toBeTrue();
    });

    it('roots both constraint kinds on BaseConstraint', function () {
        expect(is_subclass_of(NativeConstraint::class, BaseConstraint::class))->toBeTrue()
            ->and(is_subclass_of(Constraint::class, BaseConstraint::class))
            ->toBeTrue()
            ->and(is_subclass_of(BaseConstraint::class, Field::class))
            ->toBeTrue();
    });

    it('leaves a userland constraint out', function () {
        $constraint = new NotNative;

        expect($constraint)->toBeInstanceOf(Constraint::class)
            ->and($constraint)
            ->toBeInstanceOf(Field::class)
            ->and($constraint)
            ->toBeInstanceOf(BaseConstraint::class)
            ->and($constraint)
            ->not->toBeInstanceOf(NativeConstraint::class);
    });
});
