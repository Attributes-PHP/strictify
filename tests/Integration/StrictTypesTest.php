<?php

declare(strict_types=1);

namespace Attributes\Strictify\Tests\Integration;

use Attributes\Strictify\BaseModel;
use Attributes\Strictify\CallConfigs;
use Attributes\Strictify\Exceptions\ValidationException;
use Attributes\Strictify\ModelConfigs;
use TypeError;

use function Attributes\Strictify\call;
use function Attributes\Strictify\Tests\Integration\StrictTypes\call_bool_flag;
use function Attributes\Strictify\Tests\Integration\StrictTypes\call_loose_bool_flag;
use function Attributes\Strictify\Tests\Integration\StrictTypes\direct_bool_flag;
use function Attributes\Strictify\Tests\Integration\StrictTypes\validate_bool_flag;
use function Attributes\Strictify\validate;

// Compiled without declare(strict_types=1), the counterpart of this file
require_once __DIR__.'/StrictTypes/loose_caller.php';

describe('strict_types declaration', function () {
    describe('call()', function () {
        it('coerces a scalar parameter in a file that declares strict types', function () {
            // @mago-ignore lint:no-boolean-flag-parameter
            $strict = fn (bool $flag): bool => $flag;
            // @mago-ignore lint:no-boolean-flag-parameter
            $loose = #[CallConfigs(strict: false)] fn (bool $flag): bool => $flag;

            // The premise: a direct call from this file is strict
            expect(fn () => $strict('yes'))->toThrow(TypeError::class);

            expect(call($loose, ['flag' => 'yes']))->toBeTrue();
        });

        it('coerces a scalar parameter in a file that declares no strict types', function () {
            // The premise: a direct call from that file is loose
            expect(direct_bool_flag())->toBeTrue();

            expect(call_loose_bool_flag())->toBeTrue();
        });

        it('rejects a loose scalar parameter in a file that declares strict types', function () {
            // @mago-ignore lint:no-boolean-flag-parameter
            expect(fn () => call(fn (bool $flag): bool => $flag, ['flag' => 'yes']))
                ->toThrow(ValidationException::class);
        });

        it('rejects a loose scalar parameter in a file that declares no strict types', function () {
            expect(fn () => call_bool_flag())->toThrow(ValidationException::class);
        });
    });

    describe('validate()', function () {
        it('coerces a loose-mode model in a file that declares strict types', function () {
            $model = new
                #[ModelConfigs(strict: false)]
                class extends BaseModel {
                    public bool $flag;
                };

            expect(validate(['flag' => 'yes'], $model)->flag)->toBeTrue();
        });

        it('rejects a loose value for a strict model in a file that declares no strict types', function () {
            $model = new
                #[ModelConfigs(strict: true)]
                class extends BaseModel {
                    public bool $flag;
                };

            expect(fn () => validate_bool_flag($model))->toThrow(ValidationException::class);
        });

        it('coerces a loose-mode model in a file that declares no strict types', function () {
            $model = new
                #[ModelConfigs(strict: false)]
                class extends BaseModel {
                    public bool $flag;
                };

            expect(validate_bool_flag($model))->toBeTrue();
        });
    });
});
