<?php

declare(strict_types=1);

namespace Attributes\Strictify\Tests\Integration\Constraints;

use Attributes\Strictify\Fields\Constraints\DateTime;
use Attributes\Strictify\Fields\Constraints\Url;
use TypeError;
use ValueError;

describe('constraint constructor argument validation', function () {
    it('rejects non-string entries in the url protocol list', function () {
        new Url(protocol: ['https', 1]);
    })->throws(TypeError::class, 'Argument #1 ($protocol) must contain only strings, int given');

    it('rejects non-string entries in the url domain list', function () {
        new Url(domain: [2.5]);
    })->throws(TypeError::class, 'Argument #2 ($domain) must contain only strings, float given');

    it('rejects a non-DateTimeZone timezone object', function () {
        new DateTime(timezone: new \stdClass);
    })->throws(ValueError::class, 'Argument #2 ($timezone) must be a constructed DateTimeZone object');

    it('rejects an invalid timezone identifier', function () {
        new DateTime(timezone: 'Mars/Olympus');
    })->throws(ValueError::class, "Argument #2 ($timezone) must be a valid timezone identifier, 'Mars/Olympus' given");

    it('accepts a valid timezone', function () {
        expect(new DateTime(timezone: 'Europe/Paris'))->toBeInstanceOf(DateTime::class);
        expect(new DateTime(timezone: new \DateTimeZone('UTC')))->toBeInstanceOf(DateTime::class);
    });
});
