<p align="center">
    <picture>
        <source media="(prefers-color-scheme: dark)" srcset="https://raw.githubusercontent.com/Attributes-PHP/strictify/main/assets/images/strictify-wallpaper-black.jpeg">
        <img src="https://raw.githubusercontent.com/Attributes-PHP/strictify/main/assets/images/strictify-wallpaper-white.jpeg" alt="strictify logo">
    </picture>
</p>
<p align="center">
    <a href="https://codecov.io/gh/Attributes-PHP/strictify"><img src="https://codecov.io/gh/Attributes-PHP/strictify/graph/badge.svg?token=9W2JHIDQ2V"/></a>
    <a href="https://packagist.org/packages/Attributes-PHP/strictify"><img alt="Latest Version" src="https://img.shields.io/packagist/v/Attributes-PHP/strictify"></a>
    <a href="https://packagist.org/packages/Attributes-PHP/strictify"><img alt="Static Badge" src="https://img.shields.io/badge/PHP-8.3%2B-blue?logo=php"></a>
    <a href="https://packagist.org/packages/Attributes-PHP/strictify"><img alt="Software License" src="https://img.shields.io/packagist/l/Attributes-PHP/strictify"></a>
</p>

------

**Strictify** is a PHP library for validating data via type hints. Your model types are the schema: no configuration files, no YAML.

## Prerequisites

- PHP 8.3 or later

Every PHP version still in security support is supported.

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

```php
<?php

use function Attributes\Strictify\call;

function myFunction(User $user) {
    var_dump($user->age);      // int(30)
    var_dump($user->birthday); // object(DateTime) { ["date"] => string(26) "1994-01-01 09:00:00.000000", (...) }
}

call("myFunction", $rawData);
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

Strictify was created by **[André Gil](https://www.linkedin.com/in/andre-gil/)** and is open-sourced software licensed under the **[MIT license](https://opensource.org/licenses/MIT)**.
