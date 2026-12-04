# Strictify

<p align="center">
    <a href="https://codecov.io/gh/Attributes-PHP/strictify"><img src="https://codecov.io/gh/Attributes-PHP/strictify/graph/badge.svg?token=9W2JHIDQ2V"/></a>
    <a href="https://packagist.org/packages/Attributes-PHP/strictify"><img alt="Latest Version" src="https://img.shields.io/packagist/v/Attributes-PHP/strictify"></a>
    <a href="https://packagist.org/packages/Attributes-PHP/strictify-ext"><img alt="Static Badge" src="https://img.shields.io/badge/PHP-8.2%2B-blue?logo=php"></a>
    <a href="https://packagist.org/packages/Attributes-PHP/strictify"><img alt="Software License" src="https://img.shields.io/packagist/l/Attributes-PHP/strictify"></a>
</p>

------

**Strictify** is a PHP library for validating data via type hints. Your model types are the schema: no configuration files, no YAML.

## Prerequisites

- PHP 8.2 or later

We aim to support versions that haven't reached their end-of-life.

## How it works?

```php
<?php

use function Attributes\Strictify\validate;
use Attributes\Strictify\BaseModel;

class User extends BaseModel
{
    public float|int $age;
    public ?DateTime $birthday;
}

$rawData = [
    'age' => 30,
    'birthday' => '1994-01-01T09:00:00+00:00',
];
$user = validate($rawData, new User());

var_dump($user->age);      // int(30)
var_dump($user->birthday); // object(DateTime) { ["date"] => string(26) "1994-01-01 09:00:00.000000", (...) }
```

### Need to call a function?

- Validates data via type-hinting and hydrates raw arrays into models
- Strict by default, with opt-in loose scalar coercion via `#[ModelConfigs(strict: false)]`
- Nested models hydrate recursively, with dot-notation error paths (`users.0.email`)
- Typed `array` properties declare their element shape with the `Sequence`, `Union`, `Intersection` and `Dict`
  attributes
- `Alias` attribute and `ModelConfigs` alias generators map input keys to properties
- Custom error messages per field with the `ErrorMessage` attribute, translatable via `ErrorTranslator::set()`
- Field constraints: `Min`, `Max`, `Between`, `Size`, `Regex`, `In`, `Contains`, `StartsWith`, `EndsWith`, `AlphaDash`, `Ascii`, `MultipleOf`, `Ulid`, `Uuid` and `DateTime`, or your own via the `Fields\Constraint` interface (`ConfigAwareConstraint` also receives the model configs)
- `ModelConfigs` options: string normalization (`strToLower`, `strToUpper`, `stripWhitespace`), `extra: ignore|forbid|allow` (a null `extra` resolves per `#[AllowDynamicProperties]`), `stopAtFirstError`
- `toDict()` serializes models back to arrays (alias-aware, `#[Sensitive]` fields omitted unless requested)
- `beforeValidation`/`afterValidation` hooks on the model
- `call()` invokes any callable with hydrated models and injected dependencies

> The C extension ([strictify-ext](https://github.com/Attributes-PHP/strictify-ext)) additionally masks
> `#[Sensitive]` values in `var_dump`/`print_r`/backtrace output; that debug-output hook is not
> available in pure PHP, where `#[Sensitive]` still redacts `{value}` in error messages and omits
> the field from `toDict()`.

## Requirements

function myFunction(User $user) {
    var_dump($user->age);      // int(30)
    var_dump($user->birthday); // object(DateTime) { ["date"] => string(26) "1994-01-01 09:00:00.000000", (...) }
}

call("myFunction", ["user" => $rawData]);
```

### Need a dict?

```php
<?php

$user->toDict();            // json-ready: dates -> formatted string, enums -> backing value or case name
$user->toDict(mode: 'php'); // keeps DateTime and enum instances as they are
```

## Installation

```bash
composer require attributes-php/strictify
```

For maximum speed, install [Strictify Extension](https://github.com/Attributes-PHP/strictify-ext) instead — the native C extension flavor of the same library. It shares the same API, behavior and documentation, so no code changes are needed:

```bash
pie install attributes-php/strictify-ext
```

## Documentation

Full documentation lives at [strictify.attributes-php.com](https://strictify.attributes-php.com):

- [Quickstart](https://strictify.attributes-php.com/quickstart/) — first model and first validation in under a minute
- [Guides](https://strictify.attributes-php.com/guides/validating-payloads/) — validating payloads, nested models, aliases, error messages, sensitive data, `call()`, `toDict()`
- [Reference](https://strictify.attributes-php.com/validate/) — `validate()`, `toDict()`, `call()`, `ModelConfigs`, constraints, exceptions, API
- [FAQ](https://strictify.attributes-php.com/faq/) and [Changelog](https://strictify.attributes-php.com/changelog/)
- For LLMs and agents: [llms.txt](https://strictify.attributes-php.com/llms.txt) indexes every page (each also served as Markdown), and [llms-full.txt](https://strictify.attributes-php.com/llms-full.txt) has the full docs in one file

Strictify Extension was created by **[André Gil](https://www.linkedin.com/in/andre-gil/)** and is open-sourced software licensed under the **[MIT license](https://opensource.org/licenses/MIT)**.
