<?php

declare(strict_types=1);

namespace Attributes\Strictify\Tests\Integration\Fields;

use Attributes\Strictify\BaseModel;
use Attributes\Strictify\Exceptions\InvalidBaseModelException;
use Attributes\Strictify\Exceptions\ValidationException;
use Attributes\Strictify\Fields\Dict;
use Attributes\Strictify\Fields\Intersection;
use Attributes\Strictify\Fields\Sequence;
use Attributes\Strictify\ModelConfigs;
use Attributes\Strictify\Tests\Models\CountableClass;
use Attributes\Strictify\Tests\Models\Enums\EnumStrTwoValues;
use Attributes\Strictify\Tests\Models\Interfaces\CountableInterface;
use Attributes\Strictify\Tests\Models\Interfaces\IterableInterface;
use Attributes\Strictify\Tests\Models\IterableCountableClass;
use Attributes\Strictify\Type;
use DateTimeInterface;
use stdClass;
use TypeError;
use ValueError;

use function Attributes\Strictify\validate;

class IntersectionBothConcrete implements CountableInterface, IterableInterface
{
    public function count(): string
    {
        return 'count';
    }

    public function iterate(): string
    {
        return 'iterate';
    }
}

describe('Intersection constructor argument validation', function () {
    it('accepts every supported argument type', function ($of) {
        expect(new Intersection($of))->toBeInstanceOf(Intersection::class);
    })->with([
        DateTimeInterface::class,
        stdClass::class,
    ]);

    it('throws a TypeError when an argument is not a string', function () {
        new Intersection(DateTimeInterface::class, Type::int);
    })->throws(
        TypeError::class,
        'Intersection::__construct(): Argument #2 must be of type string, Attributes\Strictify\Type given',
    );

    it('throws a ValueError when a string argument is not a valid class', function () {
        new Intersection(DateTimeInterface::class, 'DoesNotExist');
    })->throws(
        ValueError::class,
        'Intersection::__construct(): Argument #2 must be a class or interface, "DoesNotExist" given',
    );

    it('throws a ValueError when a string argument is an enum', function () {
        new Intersection(EnumStrTwoValues::class);
    })->throws(
        ValueError::class,
        'Intersection::__construct(): Argument #1 must be a class or interface, "Attributes\Strictify\Tests\Models\Enums\EnumStrTwoValues" given',
    );

    it('throws a ValueError when a string argument is the Type enum', function () {
        new Intersection(Type::class);
    })->throws(
        ValueError::class,
        'Intersection::__construct(): Argument #1 must be a class or interface, "Attributes\Strictify\Type" given',
    );
});

describe('Intersection arm count rule', function () {
    it('rejects a declaration naming a single type', function () {
        $model = new
            #[ModelConfigs(strict: false)]
            class extends BaseModel {
                #[Intersection(CountableInterface::class)]
                public array $items;
            };

        expect(fn () => validate(['items' => []], $model))->toThrow(
            InvalidBaseModelException::class,
            'at least two types are required, got (Attributes\Strictify\Tests\Models\Interfaces\CountableInterface).',
        );
    });

    it('rejects a Sequence element naming a single type', function () {
        $model = new class extends BaseModel {
            #[Sequence(of: new Intersection(CountableInterface::class))]
            public array $items;
        };

        expect(fn () => validate(['items' => []], $model))->toThrow(
            InvalidBaseModelException::class,
            'at least two types are required, got (Attributes\Strictify\Tests\Models\Interfaces\CountableInterface).',
        );
    });

    it('rejects a Dict value naming a single type', function () {
        $model = new class extends BaseModel {
            #[Dict(key: Type::string, of: new Intersection(CountableInterface::class))]
            public array $map;
        };

        expect(fn () => validate(['map' => []], $model))->toThrow(
            InvalidBaseModelException::class,
            'at least two types are required, got (Attributes\Strictify\Tests\Models\Interfaces\CountableInterface).',
        );
    });
});

describe('native intersection type hints', function () {
    it('validates an intersection type hint and renders every member', function () {
        $model = new class extends BaseModel {
            public CountableInterface&IterableInterface $v;
        };

        expect(validate(['v' => new IterableCountableClass], $model)->v)
            ->toBeInstanceOf(IterableCountableClass::class);

        try {
            validate(['v' => new CountableClass], $model);
            expect(false)->toBeTrue('ValidationException expected');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe([
                'v' => [
                    'Must be Attributes\Strictify\Tests\Models\Interfaces\CountableInterface'
                        .'&Attributes\Strictify\Tests\Models\Interfaces\IterableInterface',
                ],
            ]);
        }
    });

    it('validates the intersection arm of a DNF hint', function () {
        $model = new class extends BaseModel {
            public (CountableInterface&IterableInterface)|null $v;
        };

        expect(validate(['v' => new IterableCountableClass], $model)->v)
            ->toBeInstanceOf(IterableCountableClass::class);
        expect(validate(['v' => null], $model)->v)->toBeNull();

        try {
            validate(['v' => new CountableClass], $model);
            expect(false)->toBeTrue('ValidationException expected');
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe([
                'v' => [
                    'Must be null or Attributes\Strictify\Tests\Models\Interfaces\CountableInterface'
                        .'&Attributes\Strictify\Tests\Models\Interfaces\IterableInterface',
                ],
            ]);
        }
    });
});

describe('Intersection attribute array data validation', function () {
    it('accepts an array of instances implementing every interface', function () {
        $model = new
            #[ModelConfigs(strict: false)]
            class extends BaseModel {
                #[Intersection(CountableInterface::class, IterableInterface::class)]
                public array $items;
            };

        $result = validate(['items' => [new IterableCountableClass, new IntersectionBothConcrete]], $model);
        expect($result->items[0])->toBeInstanceOf(IterableCountableClass::class);
        expect($result->items[1])->toBeInstanceOf(IntersectionBothConcrete::class);
    });

    it('rejects an instance implementing only one interface', function () {
        $model = new
            #[ModelConfigs(strict: false)]
            class extends BaseModel {
                #[Intersection(CountableInterface::class, IterableInterface::class)]
                public array $items;
            };

        try {
            validate(['items' => [new CountableClass]], $model);
            expect(false)->toBeTrue();
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe([
                'items.0' => [
                    'Must be Attributes\Strictify\Tests\Models\Interfaces\CountableInterface and'
                        .' Attributes\Strictify\Tests\Models\Interfaces\IterableInterface',
                ],
            ]);
        }
    });

    it('rejects scalar elements', function () {
        $model = new
            #[ModelConfigs(strict: false)]
            class extends BaseModel {
                #[Intersection(CountableInterface::class, IterableInterface::class)]
                public array $items;
            };

        try {
            validate(['items' => ['nope']], $model);
            expect(false)->toBeTrue();
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe([
                'items.0' => [
                    'Must be Attributes\Strictify\Tests\Models\Interfaces\CountableInterface and'
                        .' Attributes\Strictify\Tests\Models\Interfaces\IterableInterface',
                ],
            ]);
        }
    });

    it('requires every arm to match, including a concrete class arm', function () {
        $model = new
            #[ModelConfigs(strict: false)]
            class extends BaseModel {
                #[Intersection(CountableInterface::class, IterableInterface::class, IntersectionBothConcrete::class)]
                public array $items;
            };

        $result = validate(['items' => [new IntersectionBothConcrete]], $model);
        expect($result->items[0])->toBeInstanceOf(IntersectionBothConcrete::class);

        try {
            validate(['items' => [new IterableCountableClass]], $model);
            expect(false)->toBeTrue();
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe([
                'items.0' => [
                    'Must be Attributes\Strictify\Tests\Models\Interfaces\CountableInterface,'
                        .' Attributes\Strictify\Tests\Models\Interfaces\IterableInterface and'
                        .' Attributes\Strictify\Tests\Integration\Fields\IntersectionBothConcrete',
                ],
            ]);
        }
    });

    it('accepts only instances of a concrete class arm', function () {
        $model = new
            #[ModelConfigs(strict: false)]
            class extends BaseModel {
                #[Intersection(IntersectionBothConcrete::class, CountableInterface::class)]
                public array $items;
            };

        $result = validate(['items' => [new IntersectionBothConcrete]], $model);
        expect($result->items[0])->toBeInstanceOf(IntersectionBothConcrete::class);

        try {
            validate(['items' => [new IterableCountableClass]], $model);
            expect(false)->toBeTrue();
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe([
                'items.0' => [
                    'Must be Attributes\Strictify\Tests\Integration\Fields\IntersectionBothConcrete and'
                        .' Attributes\Strictify\Tests\Models\Interfaces\CountableInterface',
                ],
            ]);
        }
    });

    it('accepts an empty array', function () {
        $model = new
            #[ModelConfigs(strict: false)]
            class extends BaseModel {
                #[Intersection(CountableInterface::class, IterableInterface::class)]
                public array $items;
            };

        $result = validate(['items' => []], $model);
        expect($result->items)->toBeEmpty();
    });

    it('validates every element of a Sequence through a composed Intersection', function () {
        $model = new
            #[ModelConfigs(strict: false)]
            class extends BaseModel {
                #[Sequence(of: new Intersection(CountableInterface::class, IterableInterface::class))]
                public array $items;
            };

        $result = validate(['items' => [new IterableCountableClass, new IntersectionBothConcrete]], $model);
        expect($result->items)->toHaveLength(2);

        try {
            validate(['items' => [new IterableCountableClass, new CountableClass]], $model);
            expect(false)->toBeTrue();
        } catch (ValidationException $e) {
            expect($e->getErrors())->toBe([
                'items.1' => [
                    'Must be Attributes\Strictify\Tests\Models\Interfaces\CountableInterface and'
                        .' Attributes\Strictify\Tests\Models\Interfaces\IterableInterface',
                ],
            ]);
        }
    });
});
