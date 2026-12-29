# Release notes

## Unreleased

### A factory union with one `BaseModel` arm hydrates

A dependency factory parameter whose type hint is a union with exactly one direct `BaseModel` arm hydrates an array definition into that model. Other arms still receive non-array definitions.

```php
$definitions = [
    'post' => ['title' => 'Hello'],
    'value' => fn (stdClass|Post $post) => $post,
];
```

### `call()` tries each `BaseModel` arm of a union hint

`call()` tries each direct `BaseModel` arm of a union until one hydrates successfully. Native type-hint declaration order applies by default. The arm order of a `#[Union]` attribute takes precedence. The first successful arm wins. If no arm accepts the payload, the last `ValidationException` is thrown.

```php
call(fn (Post|Category $payload) => $payload, ['payload' => ['name' => 'News']]);
// returns Category, after Post rejects the payload
```

### `call()` coerces a scalar to an enum arm of a union hint

`call()` coerces a scalar to an enum arm of a union type hint, the same way `validate()` coerces a model property. Backed enums accept their backing value, pure enums accept the case name. This runs in both strict and loose mode, matching the model-property behavior.

```php
enum Status: string { case Publish = 'publish'; }

call(fn (int|Status $s) => $s, ['s' => 'publish'], strict: false);
// returns Status::Publish
```

### Dependency providers can signal a missing value

`Attributes\Strictify\Fields\Dependency` implementations can throw `Exceptions\NotFoundException` from `resolve()` when they cannot provide a value. Strictify catches it and applies the declared default or required-value rule.

```php
final class MissingValue implements Dependency {
    public function setFieldName(string $fieldName): void {}

    public function resolve(): mixed {
        throw new NotFoundException('No value available');
    }
}
```

### `Container::has()` is removed

**BC note:** `Container::has()` is removed. Missing lookups throw `NotFoundException`; Strictify catches it to apply defaults and required-value rules.

### `#[NoSerialize]` omits a property from `toDict()`

`Attributes\Strictify\Fields\NoSerialize` marks a property for omission from `toDict()`. The new fifth argument `includeNoSerialize` defaults to `false`. Pass `includeNoSerialize: true` to serialize the marked properties, including in nested models and arrays.

```php
class User extends BaseModel {
    public string $name;

    #[NoSerialize]
    public string $internal;
}

$user->toDict();                         // marked properties are omitted
$user->toDict(includeNoSerialize: true); // marked properties are included
```

### `toDict()` gains an `$includeUnset` argument

`BaseModel::toDict()` now declares `toDict(bool $includeSensitive = false, bool $useAlias = false, string $mode = 'json', bool $includeNulls = true, bool $includeNoSerialize = false, bool $includeUnset = true): array`. Set `includeUnset` to `false` to drop every property the payload omitted during `validate()` — those still holding their class default. The flag propagates into nested models. Dynamic properties from `extra: 'allow'` are always kept.

```php
$user->toDict();                    // ['name' => 'John', 'nickname' => 'default']
$user->toDict(includeUnset: false); // ['name' => 'John']
```

### `Fields\Dependency` provides a field value

`Attributes\Strictify\Fields\Dependency` lets an attribute provide a field value. `Constraint` is optional.

```php
final class ResolvedValue implements Dependency {
    private string $fieldName;

    public function setFieldName(string $fieldName): void { $this->fieldName = $fieldName; }
    public function resolve(): mixed { return $this->fieldName; }
}

validate(['value' => 'payload'], $model); // payload wins, resolve() never runs
validate([], $model);                     // resolve() provides the value
```

`Dependency` requires `setFieldName(string $fieldName): void`. The engine calls it before `resolve()` with the resolved alias or field name. Implementations provide a public `resolve()` method returning `mixed`. Its signature is not declared, so required typed dependency parameters remain valid. The engine calls `resolve()` like a callable factory. Parameters resolve from the active dependencies as-is unless they are marked `#[Depends]`. The method's `#[CallConfigs]` controls argument validation.

The payload always wins. `resolve()` runs only when the payload omits the key, exactly like a definition. The returned value still replaces the declared default. Native type validation runs on it. An attribute implementing both `Dependency` and `Constraint` runs `validate()` and `message()` against the field's value.

### `validate()` and `call()` respect readonly properties

**BC note:** `validate()` and `call()` no longer bypass PHP's readonly checks when writing model properties. A readonly property is initialized once, the way `unserialize()` hydrates, but a second write throws an `Error` instead of silently overwriting it.

```php
class User extends BaseModel {
    public readonly int $id;
}

$user = new User();
validate(['id' => 1], $user); // ok: initialized once
validate(['id' => 2], $user); // Error: Cannot modify readonly property User::$id
```

### `#[Depends]` renames its cache flag to `useCache`

**BC note:** the `cache` flag of `#[Depends]` is renamed `useCache`, and the readonly property with it. A marker written `#[Depends(cache: true)]` no longer reads the filed values. A positional `#[Depends(true)]` is unaffected.

```php
// before
function ship(#[Depends(cache: true)] Mailer $mailer) {}
// after
function ship(#[Depends(useCache: true)] Mailer $mailer) {}
```

### `call()` takes a `$strict` argument

`call()` takes a `$strict` argument that sets the strictness of the scalar parameters of the callable for one run. It defaults to `null`, which falls through to the next level. A `#[CallConfigs(strict:)]` of the callable always wins, so the argument only applies when the attribute leaves `strict` null or is absent. A `call()` nested in the run does not inherit the mode: it resolves its own, from its `$strict` argument, the `#[CallConfigs(strict:)]` of its callable and the `strict_types` of the file that writes it. Model parameters keep their own `#[ModelConfigs]` either way.

```php
call(fn (int $amount): int => $amount, ['amount' => '100'], strict: false); // 100
call(#[CallConfigs(strict: true)] fn (int $amount): int => $amount, ['amount' => '100'], strict: false); // ValidationException
```

### The strict mode of a run

A scalar parameter of a `call()` target takes its mode from the first of three levels: the `#[CallConfigs(strict:)]` of the callable, the `$strict` argument of the call, then the `strict_types` of the file that calls `call()`. A `CallConfigs` that declares nothing leaves `strict` null, and the mode a level resolves to still reaches the config-aware constraints of a parameter through `isStrict()`. `CallConfigs::isStrict()` and `ModelConfigs::isStrict()` always return a `bool`: an undeclared mode reports the one in force, the enclosing run and the `strict_types` of the caller at the top.

```php
#[CallConfigs(strict: false)]
function withdraw(int $amount): int { return $amount; }

call('withdraw', ['amount' => '100']); // 100, the attribute says so
call('withdraw', ['amount' => '100'], strict: true); // 100, the attribute still wins
```

A callable that declares no `strict` follows the argument, and then the file: a caller in a file with `declare(strict_types=1)` rejects `'100'` under `amount`, a caller without it coerces. **BC note:** a scalar parameter used to be strict by default whatever the file said, so a call from a file without `strict_types` now coerces where it used to report `Must be integer`. Pass `strict: true` to keep the rejection.

```php
// in a file without declare(strict_types=1)
call(fn (int $amount): int => $amount, ['amount' => '100']); // 100
call(fn (int $amount): int => $amount, ['amount' => '100'], strict: true); // ValidationException
```

`ModelConfigs::$strict` is `?bool` and `null` by default. A model that declares nothing takes its mode from the run that validates it: the `$strict` argument of the `call()` that hydrates it when the model is a parameter of that call, then the `strict_types` of the file that started the run. `isStrict()` keeps reporting the mode in force.

```php
class Draft extends BaseModel { public int $id; }

#[ModelConfigs(strict: true)]
class Post extends BaseModel { public int $id; }

validate(['id' => '1'], new Post);                                        // ValidationException: the attribute wins
validate(['id' => '1'], new Draft);                                       // follows the file's strict_types
call(fn (Draft $draft) => $draft, ['draft' => ['id' => '1']], strict: true); // ValidationException: the call says so
```

**BC note:** a model used to be strict whatever the file said. In a file without `declare(strict_types=1)` it now coerces where it used to report `Must be integer`. Declare `#[ModelConfigs(strict: true)]` to keep the rejection.

### `call()` and `validate()` leave the payload untouched

`call()` no longer writes a coerced or normalized value back into `$params`. The callable receives it, and the caller's array keeps what it passed.

```php
$payload = ['age' => '30'];
call(fn (int $age): int => $age, $payload, strict: false); // 30
$payload; // ['age' => '30']
```

`validate()` no longer writes a coerced, normalized or hydrated value back into the payload array. The model receives it, and the caller's array keeps what it passed. This covers scalar coercions, string normalizations, enum and `DateTime` coercions, nested model hydration and element coercions inside `#[Sequence]` / `#[Dict]` arrays.

```php
$payload = ['age' => '30', 'address' => ['city' => 'Lisbon']];
validate($payload, $model); // loose mode
$payload; // unchanged
```

### `#[Depends]` marks the consuming parameter or property

`Attributes\Strictify\Depends` now targets a parameter or a `BaseModel` property, not a function or method. The definition it resolves must be a callable factory: `call()` invokes it and injects the result. A point without the marker takes the definition as it is, a closure included.

```php
function ship(#[Depends] PDO $db) {}

call('ship', [], ['db' => fn (): PDO => new PDO('pdo:sqlite::memory:')]); // $db = the PDO
```

A marked property is built when the payload leaves the key out, and it reads its definition from a `Container` or from a definitions array. An unmarked property is only served by a `Container`, and the payload wins over both. The marker belongs to the consumer: `#[Depends]` on a function or method is a compile error in the extension (the pure attribute refuses the target when instantiated). Only a public instance property is part of a model's schema, so a marker on a static, protected or private property does nothing.

- A factory declares the definitions it builds from as its parameters. Each parameter name is an id of the same `$dependencies`, so a service is wired without reaching into the container. An `#[Alias]` names the definition when the id is not a valid parameter name. A factory parameter receives its definition as it is unless it is marked `#[Depends]` as well, and a parameter the dependencies hold no definition for keeps its declared default.

  ```php
  $container = new Container([
      'dsn' => 'pdo:sqlite::memory:',
      'db' => fn (string $dsn): PDO => new PDO($dsn),
      'rows' => fn (#[Depends] PDO $db): array => $db->query('SELECT id FROM users')->fetchAll(),
  ]);

  call('ship', [], $container); // the 'rows' factory is handed the built PDO
  ```

  A factory parameter declaring a `BaseModel` class hydrates an array definition into that model, through the same `validate()` flow a `call()` parameter goes through. Its errors carry the definition id as their prefix.

  ```php
  $definitions = [
      'post' => ['title' => 'Hello'],
      'name' => fn (Post $post): string => strtolower($post->title),
  ];

  call('slug', [], $definitions); // 'hello', from the hydrated Post
  ```

  Every other argument passes the type check of its parameter, under the `#[CallConfigs]` of the factory. Strict, the default, requires the declared type. Loose coerces a scalar. A mismatch is a `ValidationException` under the definition id, not an engine `TypeError`. A built value of a marked parameter is checked the same way.

  ```php
  $definitions = [
      'count' => '30',
      'double' => #[CallConfigs(strict: false)] fn (int $count): int => $count * 2,
  ];

  call('run', [], $definitions); // 60

  $strict = ['count' => '30', 'double' => fn (int $count): int => $count * 2];
  call('run', [], $strict); // ValidationException: ['count' => ['Must be integer']]
  ```

  A required parameter without a definition is an `InvalidBaseModelException`, and a parameter taken by reference is rejected. The container is handed the `ReflectionParameter` of the factory parameter it resolves, so a subclass can route it with a marker of its own.

- `#[Depends]` takes a `useCache` flag, `false` by default. Every build files its value under the field name for the run, and a point carrying the flag reuses the filed value instead of calling the factory again. The flag belongs to the point, so an `#[Alias]` lets two consumers read one definition while only one of them caches it. A later top-level run builds again, since the value belongs to the run it was built in, and `Depends::cacheClear()` drops the filed values mid-run. A nested `call()` shares the file of the run it was called from, so a factory that calls `call()` itself still reads what its caller filed. `Depends::cacheScope(per: 'request')` widens the lifetime to the request: a later run reuses what an earlier one built, a model property included, until `cacheClear()` or the request end drops it. `per: 'run'` is the default, and an unknown value is a `ValueError`. Changing the scope drops the filed values, so the new lifetime starts from an empty file.

  ```php
  $container = new Container(['mailer' => fn (): Mailer => new Mailer()]);

  function ship(#[Depends(useCache: true)] Mailer $mailer) {}

  call('ship', [], $container);
  Depends::cacheClear(); // the next injection builds a new Mailer
  ```

- `Exceptions\InvalidDependencyException` is new: thrown when a point marked `#[Depends]` holds a definition it cannot build. The marker asks for a callable factory, so a plain value there is a wiring mistake. It extends `\Error` and implements `StrictifyThrowable`.

  ```php
  call('ship', [], ['mailer' => 'smtp']);
  // InvalidDependencyException: The #[Depends] parameter needs a callable factory for "mailer", string given.
  ```

### Nullable and optional model parameters in `call()`

A nullable model parameter of a `call()` target accepts a `null` payload instead of reporting `Must be <model class>`, and a model parameter with a declared default falls back to that default when no source fills it. A required model parameter with no source still reports `Must be <model class>`.

```php
call(fn (?Post $post): ?Post => $post, ['post' => null]); // null
call(fn (?Post $post = null): ?Post => $post, []);        // null, from the default
call(fn (Post $post): ?Post => $post, ['post' => null]);  // ['post' => ['Must be Post']]
```

### `Container` dependencies

`Attributes\Strictify\Container`: the dependency source `call()` accepts in place of a plain array. It takes the definitions in its constructor, resolves a definition by field name or by position, hands it over as it is — the `#[Depends]` marker of the consumer asks for the build — and throws `NotFoundException` for a definition it does not have.

```php
$container = new Container(['logger' => fn (): Logger => new Logger()]);

call('ship', [], $container);
```

- `Container::get()` receives the declaration behind the id it resolves: a `ReflectionParameter` for a `call()` parameter, a `ReflectionProperty` for a model property. The signature is `get(string|int $id, ReflectionParameter|ReflectionProperty $reflection): mixed`, so a subclass can read `$reflection->getAttributes()` and pick the definition from a marker such as `#[Inject('db')]` instead of the field name.

  ```php
  public function get(string|int $id, ReflectionParameter|ReflectionProperty $reflection): mixed
  {
      foreach ($reflection->getAttributes(Inject::class) as $attribute) {
          $id = $attribute->newInstance()->id;
      }

      return parent::get($id, $reflection);
  }
  ```

- A model hydrated by `call()` resolves the properties its payload leaves empty from the `Container` of that call. The container is asked with the `ReflectionProperty` of the field, so a nested model or a service can hydrate without being part of the payload. The payload always wins, and the container applies for the whole run, nested models included. `validate()` itself takes no container: the wiring belongs to the `call()` run.

  ```php
  class User extends BaseModel
  {
      public string $name;

      public Address $address;
  }

  call('register', ['user' => ['name' => 'Andre']], new Container(['address' => ['city' => 'Lisbon']]));
  // $user->address->city === 'Lisbon'
  ```

- **BC note:** `call()` no longer accepts an `ArrayAccess` as `$dependencies`; pass a `Container` instead. The third argument is now `array|Container`, so every array call keeps working. An `ArrayObject` or a custom `ArrayAccess` container throws a `TypeError`.

- `Exceptions\NotFoundException` is new: `Container::get()` throws it when it holds no definition for the id. `call()` catches it to fall back to the declared default and then to its own `Field is required` / `Must be <class>` errors, so an absent definition never changes the shape of a payload. It extends `\Exception` and implements `StrictifyThrowable`.

### `toDict()` nulls

`BaseModel::toDict()` gains a `$includeNulls` parameter: `toDict(bool $includeSensitive = false, bool $useAlias = false, string $mode = 'json', bool $includeNulls = true): array`. Nulls are kept by default. Set it to `false` to drop every null field from the output. The flag propagates into nested models. Null array elements are always kept, so a list keeps its shape.

```php
$user->toDict();                    // ['name' => 'John', 'nickname' => null]
$user->toDict(includeNulls: false); // ['name' => 'John']
```

### `CallConfigs`

`Attributes\Strictify\CallConfigs`: the options of a `call()` target, declared on the function, the method or the closure itself. It takes five options — `aliasGenerator`, `strToLower`, `strToUpper`, `stripWhitespace` and `strict`, the last one `?bool` and `null` by default — and applies each one to the parameters the way `ModelConfigs` applies it to the properties of a model: a parameter reads its key from the generated name, keeps its `#[Alias]` when it declares one, and hands over the normalized string. `extra` and `stopAtFirstError` describe a model payload as a whole and stay with `ModelConfigs`, so `#[CallConfigs(extra: 'forbid')]` reports `Unknown named parameter $extra`. `ModelConfigs` targets a class alone; a callable takes `CallConfigs`.

```php
#[CallConfigs(stripWhitespace: true, strToLower: true)]
function greet(string $name): string { return "Hello {$name}"; }

call('greet', ['name' => '  ANDRE  ']); // Hello andre
```

- **BC note:** a scalar parameter of a `call()` target is strict by default, like a model: `'30'` no longer reaches an `int` parameter as `30`. Declare `#[CallConfigs(strict: false)]` on the callable to keep the coercion. The check covers `bool`, `int`, `float` and `string` hints, their unions included, and any payload the corresponding property could not take either.

  ```php
  call(fn (int $age) => $age, ['age' => '30']);
  // ValidationException: ['age' => ['Must be integer']]
  ```

- **BC note:** `ConfigAwareConstraint::setConfigs()` replaces `setModelConfigs()` and declares `ModelConfigs|CallConfigs $configs`. An implementation typed `ModelConfigs` alone no longer satisfies the interface. The constraint receives the configs of what it is declared on: the `ModelConfigs` of the model for a property, and the `CallConfigs` of the callable for a `call()` parameter, so both paths read the options the same way.

### `call()` parameter constraints

`call()` applies the constraint attributes declared on a parameter: built-in and userland constraints alike run on the value the parameter receives, in declaration order. A failure reports under the parameter's field name, the `#[Alias]` name included. The constraints reach every source of the value, and each leftover entry of a variadic parameter.

```php
function withdraw(#[Positive] int $amount): int { return $amount; }

call('withdraw', ['amount' => -5]);
// ValidationException: ['amount' => ['Must be a positive number']]
```

- A constraint argument on a parameter that can never be satisfied throws `InvalidBaseModelException` naming the callable and the parameter, like the property of a model: `Attribute "...$amount of withdraw(): ...`.

- `#[Sensitive]` is accepted on a parameter of a `call()` target, where it redacts like `#[\SensitiveParameter]`: `{value}` renders as `***` in a constraint message, and a missing value is reported positionally. Only `#[\SensitiveParameter]` reaches the stack trace, since the engine alone substitutes a `SensitiveParameterValue`.

  ```php
  function login(#[Sensitive] string $password): void {}

  call('login', [], []);
  // CallException: No value provided for parameter 1 of login().
  ```

### Missing parameter values in `call()`

**BC note:** a parameter of a `call()` target left without a value is a field error, not a `CallException`. `call()` throws a `ValidationException` carrying the parameter under its field name, so one handler and one response shape cover a parameter whichever way it fails. The error uses the `required` catalogue key, so an `ErrorTranslator` translates it like every other error. A parameter with a declared default keeps its default. A `#[\SensitiveParameter]` keeps the `CallException` with its positionally worded message (`No value provided for parameter 2 of f().`), since a field name would disclose the parameter.

```php
call(fn (int $id) => $id, []);
// ValidationException: ['id' => ['Field is required']]
```

### Missing hint classes in every type-hint shape

A union, intersection or DNF type hint reports every class arm that does not exist. The parameter fails before the callable runs, instead of passing the raw payload and letting the engine raise a `TypeError` on a library line. A nullable hint still accepts `null` and reports the missing class only for a non-null value.

```php
function contact(UnknownA|UnknownB $contactUsData): void {}

call('contact', [['email' => 'andre@example.com']]);
// ValidationException: ['contactUsData' => [
//     'The type hint class UnknownA of parameter $contactUsData of contact() does not exist.',
//     'The type hint class UnknownB of parameter $contactUsData of contact() does not exist.',
// ]]
```

### Union hint with one `BaseModel` arm

A union type hint with exactly one `BaseModel` arm hydrates it: an array payload fills that model, like a plain model parameter. A payload that belongs to another arm is passed through untouched.

```php
function contact(Contact|Unknown $contactUsData): string { return $contactUsData->email; }

call('contact', [['email' => 'andre@example.com']]); // andre@example.com
```

### Intersection hints in error messages

A native intersection hint used to report itself as `mixed`:

```php
class Collection extends BaseModel
{
    public Countable&ArrayAccess $collection;
}

validate(['collection' => new stdClass()], new Collection());
// before: ['collection' => ['Must be mixed']]
// now:    ['collection' => ['Must be Attributes\App\Countable&Attributes\App\ArrayAccess']]
```

- Members keep their declaration order and are joined with `&`, the way PHP writes the hint; class names are fully qualified, like every other class arm in a message.
- DNF hints such as `(Countable&ArrayAccess)|null` failed while rendering the message itself — a `TypeError` out of the type-name helper — and now report `Must be null or Attributes\App\Countable&Attributes\App\ArrayAccess`.
- A `#[Union]` that does not repeat the native hint now names the intersection it missed: `must contain the same type-hints as the native union hint (null or Attributes\App\Countable&Attributes\App\ArrayAccess)`.

### `toDict()` json and php modes

`json` mode now emits a structure that `json_encode()` accepts as-is, while `php` mode keeps the values that carry a type:

```php
$model->toDict();
// ['color' => 'Red', 'at' => '1994-01-01T10:00:00+01:00']

$model->toDict(mode: 'php');
// ['color' => Color::Red, 'at' => DateTimeImmutable('1994-01-01T09:00:00+00:00')]
```

- A `DateTimeImmutable` takes the property's `#[DateTime]` timezone like a `DateTime` does, and the dates of a list use the property's format and timezone. Neither is mutated: the conversion goes through an immutable copy.
- `JsonSerializable` values are asked for their own form and the result is recursed, so a model or a date inside it is serialized too; `Stringable` values become their string; any other object is recursed through its public properties. `php` mode keeps all three untouched.
- Dynamic properties stored by `#[ModelConfigs(extra: 'allow')]` are included under their own name: they carry no `#[Alias]`, never go through the alias generator and can never be `#[Sensitive]`.
- `NAN`, `INF`, resources and closures raise `ValueError` in `json` mode instead of returning a dict `json_encode()` refuses; `php` mode copies them.
- A cyclic object graph stops with `MaxDepthException` — the same 512-level guard `validate()` uses, in both modes — instead of exhausting the stack.
- An enum without a backing type keeps its case name as its json form, since PHP has no default there (`json_encode()` returns `false` for it).

### `BaseConstraint` and `NativeConstraint`

`BaseConstraint` roots the two constraint kinds and extends `Field`: `Constraint` extends it for a class the engine runs through `validate()`/`message()`, and the new `NativeConstraint` extends it for a built-in constraint. Every built-in constraint now implements `NativeConstraint`, so `$constraint instanceof BaseConstraint` accepts every constraint while `NativeConstraint` alone narrows to the built-ins — a userland class never matches it.

```php
new Min(5) instanceof NativeConstraint; // true
new Min(5) instanceof BaseConstraint;   // true
```

### `call()` parameter resolution

`call()` resolves every parameter from `$params` first: the entry named after the parameter, then the positional entries in declaration order. A parameter with no `$params` entry takes a dependency named after it, then the next positional dependency.

- **BC note:** a `BaseModel` parameter used to hydrate from the whole `$params` array; it now reads the entry named after it or the next positional entry. A flat payload must be keyed by the parameter name, or wrapped in a list.

  ```php
  call('registerUser', ['user' => ['age' => 30, 'name' => 'Andre']]); // named
  call('registerUser', [['age' => 30, 'name' => 'Andre']]);          // positional
  ```

- A `BaseModel` parameter with no source at all reports the same type error as a source that is not an array: the parameter name maps to `Must be <model class>`.

  ```php
  call('registerUser', [], ['id' => 20]);
  // ValidationException: ['user' => ['Must be Attributes\Strictify\Tests\Integration\User']]
  ```

- A declared default fills a skipped parameter, and the arguments after it are passed by name. A variadic target receives the leftover positional entries of `$params` first, then those of `$dependencies`.

- `call()` honours `#[Alias]` on a parameter. The parameter reads its `$params` entry under the alias name. Its errors are reported under the alias too, for models and dependencies alike. **BC note:** an aliased parameter no longer answers to its own name. Model errors carry their field name as a prefix again, so `{"age": [...]}` becomes `{"user.age": [...]}`.

  ```php
  call('contact', ['form' => ['email' => 'andre@example.com']]);   // #[Alias('form')] Contact $contactUsData
  // ValidationException: ['form.email' => ['Must be ...']]
  ```

- A parameter whose type hint names a class that does not exist is reported as a field error. Such a hint can never be satisfied. The engine used to fail inside the call, on a library line.

  ```php
  call('contact', ['form' => ['email' => 'andre@example.com']]);
  // ValidationException: ['form' => ['The type hint class Unknown of parameter $contactUsData of contact() does not exist.']]
  ```

- `call()` hydrates a model parameter whose class the run has not loaded yet. The hint resolves with autoloading, so a model reached only through the classmap still fills in.

### `ModelConfigs` constructor

`new ModelConfigs(...)` accepts the same seven options as the attribute, normalizes the two string options and rejects an unknown one with a `ValueError`. The getters return the normalized spelling, so `'SNAKE'` reports as `'snake'`.

### Constraints restricted to the type hints they can check

**BC note:** a constraint now applies only to the type hints whose values it can check, else the model throws an `InvalidBaseModelException`: a pair that cannot overlap fails every input. String constraints take `string`, numeric constraints take `int`/`float`, `PrimeNumber` takes `int`, `Size`/`Contains`/`ContainsAny` take `string`/`array`, `DateTime` takes `string`/`array`/`object`, and `#[In(...)]` takes the types of its declared values. A hint only has to be able to produce an accepted type, so a union stays legal; `mixed`, untyped properties and userland constraints stay unchecked.

```php
#[Uuid] public int $id;             // InvalidBaseModelException: can only be declared on string properties
#[Max(10)] public string|int $code; // valid
#[In(1, 2)] public float $ratio;    // InvalidBaseModelException: 1.0 !== 1
```

### `#[Union]` and `#[Intersection]` need at least two types

**BC note:** `#[Union(...)]` and `#[Intersection(...)]` now declare at least two types, else the model throws an `InvalidBaseModelException` with the `at least two types are required` reason. A bitmask arm counts one type per bit, so `T_BOOL | T_INT` is valid while a lone `T_INT` is not. The rule covers the nested form too (`Sequence(of: new Intersection(...))`, `Dict(of: new Intersection(...))`). Constructing either attribute in userland is unchanged.

```php
#[Union(Type::int)] public mixed $value;      // InvalidBaseModelException
#[Union(T_BOOL | T_INT)] public mixed $value; // valid
#[Intersection(Countable::class)] public array $items;                     // InvalidBaseModelException
#[Intersection(Countable::class, Traversable::class)] public array $items; // valid
```

### Loose-mode coercion order and boolean/null-to-string

- **BC note:** a union of basic types coerces in the loose-mode order `int` → `float` → `string` → `bool`, so a numeric string is no longer taken by the boolean arm: `bool|int` reads `'1'` as `int(1)` instead of `bool(true)`. The same order picks the arms of a `#[Union]` bitmask argument and of a `Sequence`/`Dict` element spec. A `new Union(...)` argument list still follows the order it declares, and a `#[Union(...)]` declared directly on a property now coerces arm by arm in its declared order once no arm matches the value as it is.
- **BC note:** a failed union hint lists its types in the loose-mode coercion order, `integer, float, string, boolean`, instead of `boolean` first. A `#[Union]` attribute keeps the arm order it declares.
- **BC note:** a coerced boolean or null becomes the string it stands for: `true` → `'true'`, `false` → `'false'`, `null` → `''`. Loose mode used to follow the engine, write `'1'` and `''`, and reject the null. The rule covers string elements of `Sequence`, `Dict` and `Union` specs too. An arm that also accepts an integer or a float still prefers the number for a boolean, so `int|string` reads `true` as `int(1)`.

  ```php
  #[ModelConfigs(strict: false)]
  class Flag extends BaseModel
  {
      public string $label;
  }

  validate(['label' => true], new Flag())->label;  // 'true', was '1'
  validate(['label' => null], new Flag())->label;  // '', used to fail
  ```

### Error message changes

- `#[Ip('v4')]` and `#[Ip('v6')]` name the family in the error: `Must be a valid IPv4 address` and `Must be a valid IPv6 address`. A bare `#[Ip]` keeps `Must be a valid IP address`. The `ip` catalog key is unchanged: its template is now `Must be a valid {expected} address` and `{expected}` carries the family, so a translator or an `#[ErrorMessage(ip: ...)]` override still applies. **BC note:** code matching the old message on a versioned `Ip` must match the new one.
- A class arm of a type hint resolves with autoloading, so a scalar coerces to an enum case even when no earlier code loaded that enum.
- A malformed declaration keeps the engine `TypeError`/`ValueError` it wraps as the previous exception of `InvalidBaseModelException`.

## 1.0.0 — 2026-11-27

Strictify 1.0.0 is the first stable release, and it is a different library from the 0.9 line. The pre-1.0 `attributes-php/validation` engine — respect/validation rules, `attributes-php/options`, `Context`, a configurable `Validator` chain — is gone. What ships now is a pure-PHP port of the [Strictify Extension](https://github.com/Attributes-PHP/strictify-ext) API: two functions, one base class, attributes on your properties, and the type hints you already wrote as the schema.

- **Package:** `attributes-php/validation` → `attributes-php/strictify`
- **Namespace:** `Attributes\Validation` → `Attributes\Strictify`
- **PHP:** 8.1 → 8.2 minimum
- **Runtime dependencies:** two → none
- **Tests:** 1,741 passing, 2,302 assertions on PHP 8.2, the minimum supported version

```php
use Attributes\Strictify\BaseModel;
use Attributes\Strictify\Fields\Constraints\{Between, Email, In};

use function Attributes\Strictify\validate;

class Signup extends BaseModel
{
    public string $name;

    #[Email]
    public string $email;

    #[Between(18, 99)]
    public int $age;

    #[In('free', 'pro')]
    public string $plan = 'free';

    public ?DateTime $birthday = null;
}

$signup = validate([
    'name' => 'Andre',
    'email' => 'andre@example.com',
    'age' => 30,
    'birthday' => '1994-01-01T09:00:00+00:00',
], new Signup());

$signup->birthday;        // DateTime
$signup->toDict();
// ['name' => 'Andre', 'email' => 'andre@example.com', 'age' => 30,
//  'plan' => 'free', 'birthday' => '1994-01-01T09:00:00+00:00']
```

## Highlights

- `validate()` hydrates a model, `call()` validates a callable's parameters and injects the rest — no `new Validator()` to wire up.
- 38 built-in constraint attributes, so validation rules no longer come from a third-party rule set.
- Nested shapes on real type hints: `#[Sequence]`, `#[Dict]`, `#[Union]`, `#[Intersection]`, nestable and recursive.
- Per-model configuration through `#[ModelConfigs]`: strict/loose scalars, alias generators, string normalization, extra-key policy, stop-at-first-error.
- `beforeValidation` / `afterValidation` hooks, `toDict()` with alias and sensitive-data handling, `#[Sensitive]` masking in debug output.
- Translatable error catalog: stable camelCase keys, per-property `#[ErrorMessage]` overrides, `ErrorTranslator`.
- Every error the library raises implements `Exceptions\StrictifyThrowable`.
- One catchable exception, `MaxDepthException`, instead of a stack overflow on hostile payloads.

## Install or upgrade

```bash
composer require attributes-php/strictify
```

```bash
composer remove attributes-php/validation
composer require attributes-php/strictify
```

The native extension is a drop-in alternative with the same API, behavior and documentation, for when you want the speed:

```bash
pie install attributes-php/strictify-ext
```

## Migrating from `attributes-php/validation` 0.9

| | 0.9 | 1.0 |
| --- | --- | --- |
| Package | `attributes-php/validation` | `attributes-php/strictify` |
| Namespace | `Attributes\Validation` | `Attributes\Strictify` |
| Entry point | `(new Validator())->validate($data, $model)` | `validate($data, $model)` |
| Callables | `$validator->validateCallable($data, $fn)` | `call($fn, $params, $dependencies)` |
| Model base | none (plain classes) | `extends BaseModel` |
| Rules | Respect\Validation attributes (`#[Rules\Min(0)]`) | built-in attributes (`#[Min(0)]`) |
| Configuration | `new Validator(stopFirstError: …, strict: …)`, `Context` | `#[ModelConfigs(…)]` on the model |
| Input | `array`, `ArrayObject`, or a class name | `array`, and a `BaseModel` instance |
| Scalar coercion | on by default (`strict: false`) | **off** by default (`strict: true` in the default `ModelConfigs`) |
| PHP | 8.1+ | 8.2+ |
| Runtime deps | `respect/validation`, `attributes-php/options` | none |

```php
// 0.9
use Attributes\Validation\Validator;
use Respect\Validation\Rules;

class Person
{
    #[Rules\Min(0)]
    public float|int $age;
}

$person = (new Validator())->validate($rawData, new Person);

// 1.0
use Attributes\Strictify\BaseModel;
use Attributes\Strictify\Fields\Constraints\Min;

use function Attributes\Strictify\validate;

class Person extends BaseModel
{
    #[Min(0)]
    public float|int $age;
}

$person = validate($rawData, new Person());
```

### Breaking changes

These all follow from the rewrite, plus the changes that landed between the extension split and 1.0:

- The old engine is removed, not deprecated: `Validator`, `Validatable`, `Context`, `Property`, `ErrorHolder`, the `Types\*` and `Validators\*` classes, and the `StopValidationException` / `ContinueValidationException` flow. Constraints are returning-`bool` attribute classes now; stop-at-first-error is `ModelConfigs(stopAtFirstError: true)`.
- Exception hierarchy follows PHP's data-error / programming-error split. `ValidationException` extends `\Exception`; `InvalidBaseModelException` and `MaxDepthException` extend `\Error`; `CallException` extends `\ArgumentCountError`. `BaseException` is removed — catch `Exceptions\StrictifyThrowable` to cover all four. A `catch (\Exception $e)` no longer swallows a malformed model.
- A malformed model declaration always throws `InvalidBaseModelException`, never `ValueError` or `TypeError`: inverted or `NAN` numeric bounds, an inverted `Size` range, an empty `In` / `StartsWith` / `EndsWith` list, a `Regex` that does not compile, two properties resolving to the same input key, an empty `#[Alias('')]`, `#[Sequence]` on a non-array property, `#[Union]` that does not repeat the native hint's arms.
- The type constants carry a `T_` prefix so they stop colliding with PHP's reserved type-hint words: `T_BOOL`, `T_INT`, `T_FLOAT`, `T_STRING`, `T_NULL`, `T_SEQUENCE`, `T_DICT`, `T_OBJECT`. The unprefixed names still resolve, but new code should import the `T_*` ones.
- The default message translator moved off `ModelConfigs` onto `ErrorTranslator::set()` / `get()`. The callable is now `fn (?string $key, string $message): ?string`, with `null` as the key for custom `#[ErrorMessage]` text.
- Error catalog keys are camelCase everywhere — `#[ErrorMessage]` arguments and the key handed to a translator: `alphaDash`, `sequenceKeys`, `uniqueValues`, `urlProtocol`. A snake_case key no longer matches.
- `#[ModelConfigs]` is inherited through the class hierarchy only. A nested model does not inherit its parent's configs; `aliasGenerator`, `strict`, `extra`, the string normalizations and `stopAtFirstError` each resolve per model class.
- `toDict()` keys by property name by default. Pass `useAlias: true` for alias keys, including per-model generators through nested models.
- `#[Sequence]` requires integer keys and is sequential by default (keys must run `0, 1, 2, …`); `sequential: false` allows gaps. The `Sorted` constraint is gone, replaced by `#[Sequence(sorted: 'asc'|'desc')]`.
- `#[Union]` on a union-typed property must list the native hint's arms exactly. A subset or an extra arm throws instead of narrowing or widening; a nullable hint needs `T_NULL` in the list.
- Constraints are skipped for an explicit `null`, the same as a missing key.
- `#[Sensitive]` properties are masked as `***` in `var_dump()`, `print_r()` and exception traces; property access, `json_encode()` and `serialize()` keep the real values.

## What's new

### `validate()` and `call()`

Both are plain functions, and both take an optional `$maxDepth` (`512` by default):

```php
validate(array $rawData, BaseModel $model, int $maxDepth = 512): BaseModel
call(string|callable $function, array $params, array|ArrayAccess $dependencies = [], int $maxDepth = 512): mixed
```

`call()` hydrates every `BaseModel` parameter of the target through the same engine and takes everything else from what it is given. It respects `#[\SensitiveParameter]` on the target: a missing one is reported positionally and never appears in a trace.

```php
use function Attributes\Strictify\call;

function notify(Signup $user, Mailer $mailer): void { /* ... */ }

call('notify', ['user' => $payload], ['mailer' => $container->get(Mailer::class)]);
```

`$params` and `$dependencies` resolve a parameter in this order:

| Parameter | 1 | 2 | 3 | 4 |
|---|---|---|---|---|
| a `BaseModel` | `$params['user']` | next positional `$params` entry | `$dependencies['user']` | empty payload |
| anything else | `$params['name']` | next positional `$params` entry | `$dependencies['name']` | next positional dependency |

So `call($fn, [['name' => 'Andre']])` and `call($fn, ['user' => ['name' => 'Andre']])` both hydrate `$user`, and a model whose raw data comes from `$dependencies` works the same way. Keys no parameter asks for are ignored, and a dependency holding a closure is a factory: `['id' => fn (): int => 20]` injects `20`. Once an optional parameter keeps its default, the parameters after it are passed by name, so `['a', 'c' => 'C']` for `fn (string $a, string $b = 'd', string $c = 'e')` yields `'AdC'`.

### Type hints are the schema

Nested models, enums (backed and pure, with their cases listed in the error message), `DateTimeInterface`, `array`, `object`, unions, intersections, `mixed`, `callable`, nullable hints, defaults, and inheriting models declared across a class hierarchy. In strict mode the check mirrors PHP's `strict_types`; in loose mode it mirrors PHP's weak coercion, float-precision deprecations included. Either way an `int` satisfies a `float` hint, because PHP does that too.

```php
#[ModelConfigs(strict: false)]
class Form extends BaseModel
{
    public bool $active;      // 'yes', 'on', 1 ...
    public int $age;          // '30'
    public float $balance;    // '1250.50'
}
```

### Array shapes

```php
use Attributes\Strictify\Fields\{Dict, Intersection, Sequence, Union};

use const Attributes\Strictify\{T_INT, T_NULL, T_STRING};

#[Sequence(of: T_STRING)]                                    public array $tags;      // 0, 1, 2, …
#[Sequence(of: T_INT, uniqueValues: true, sorted: 'asc')]    public array $scores;
#[Sequence(of: Post::class)]                                 public array $posts;     // nested models
#[Sequence(of: new Union(T_INT, T_STRING))]                  public array $ids;
#[Dict(key: T_INT, of: T_STRING)]                            public array $labels;
#[Dict(key: new Union(T_INT, T_NULL), of: new Sequence(of: T_INT))] public array $matrix;
#[Intersection(Countable::class, ArrayAccess::class)]        public array $collection;
#[Union(T_INT, T_STRING, T_NULL)]                            public int|string|null $id;
```

`Dict` keys accept every PHP-castable key type (float and bool keys fold to int, `null` to `""`), matching the engine's own key casting. Errors are reported at dotted paths, so a bad element inside a nested shape keeps its location: `posts.0.title`.

### Constraint attributes

38 of them, each with its own default message and translation key:

`Alnum` `Alpha` `AlphaDash` `Ascii` `Base64` `Between` `Contains` `ContainsAny` `CreditCard` `DateTime` `Digit` `Domain` `Email` `EndsWith` `Even` `HexRgbColor` `Iban` `In` `Ip` `Isbn` `Json` `MacAddress` `Max` `Min` `MultipleOf` `Negative` `Odd` `Positive` `PrimeNumber` `Regex` `Size` `Slug` `StartsWith` `Ulid` `Url` `Uuid` `Version` `Xdigit`

```php
#[Email(domain: ['example.com', 'example.org'])]
#[Url(protocol: 'https', domain: 'example.com')]
#[Ip(version: 'v4')]
#[Between(18, 99)]
#[ContainsAny('admin', 'owner')]
#[DateTime('Y-m-d', 'UTC')]
#[Size(min: 3, max: 20)]
```

Restricted variants add keys instead of new attributes: `emailDomain`, `urlProtocol`, `urlDomain`.

Write your own by implementing `Fields\Constraint` (`validate(mixed $value): bool` and `message(): string`), or `ConfigAwareConstraint` when the rule needs the resolved `ModelConfigs`.

### Field attributes

```php
use Attributes\Strictify\Fields\{Alias, ErrorMessage, Sensitive};

#[Alias('user_name')]
public string $name;

#[Sensitive]
public string $password;

#[ErrorMessage(required: 'Name is mandatory', min: 'At least {expected}')]
public string $nickname;
```

`#[ErrorMessage]` takes every key of the default catalog as a named argument, `required`, `type`, `alphaDash`, `between`, `min`, `max`, `sequenceKeys` and the rest, and defaults to each key's message.

### `#[ModelConfigs]`

```php
use Attributes\Strictify\ModelConfigs;

#[ModelConfigs(
    aliasGenerator: 'snake',   // pascal, camel, snake, kebab
    strToLower: false,
    strToUpper: false,
    stripWhitespace: true,
    extra: 'forbid',           // ignore, forbid, allow
    strict: true,
    stopAtFirstError: false,
)]
class User extends BaseModel {}
```

`extra: 'forbid'` reports unknown input keys, `'allow'` stores them as dynamic properties, `'ignore'` drops them. Option values are type-checked, not cast: `strict: 1` throws.

### Hooks

```php
protected function beforeValidation(array $rawData, ModelConfigs $configs): array
protected function afterValidation(array $rawData, ModelConfigs $configs): void
```

`beforeValidation` may rewrite the payload, `afterValidation` runs once the model is populated. Models that declare neither pay nothing — the check is cached per class.

### Serialization

```php
$user->toDict();               // ['name' => 'John']
$user->toDict(useAlias: true); // ['user_name' => 'John']
$user->toDict(includeSensitive: true);
```

Public, initialized properties only. `DateTimeInterface` values are formatted with the property's `#[DateTime]` format and timezone, nested models serialize with their own generator, and alias output round-trips back through `validate()`.

### Errors

```php
use Attributes\Strictify\Exceptions\ValidationException;

try {
    validate($payload, new User());
} catch (ValidationException $e) {
    $e->getErrors(); // ['email' => ['Must be a valid email address']]
}
```

`ErrorTranslator::set(fn (?string $key, string $message): ?string => …)` translates templates by stable key, and registering one drops the per-property message cache so it takes effect immediately.

### Safety

- A payload nesting models or shapes more than 512 levels deep throws `MaxDepthException` instead of exhausting the stack; siblings do not add depth, and the counter unwinds on every exit path. Lower or raise it per call with `maxDepth:`.
- Malformed declarations fail at first compile with a message naming the attribute, model and property — before any data is validated.
- Alias collisions are a hard error: two properties resolving to one input key, or an empty alias, used to produce a field that could never be satisfied.

## Performance

Type hints are compiled once per property into plans, cached per class and alias generator along with field names, defaults, constraint instances and hook checks; values are written directly instead of through `ReflectionProperty::setValue()`. Steady-state cost of the benchmark scenarios in `tests/Benchmark`, microseconds per validation, same input data for every implementation:

| Scenario | Strictify | Symfony Validator | Laravel Validator |
| --- | --- | --- | --- |
| 5-field model | 8.7 | 13.7 | 28.4 |
| 15 fields, 15 constraints | 30.5 | 55.0 | 220.6 |
| Nested model | 63.2 | 73.1 | 206.0 |
| 32-field model | 16.6 | 77.3 | 161.9 |
| Nested sequences | 313.7 | 1,810.0 | 8,785.8 |

Measured on one machine with 5 iterations; treat it as a rough relative guide, not a guarantee. Each implementation does its idiomatic work — Strictify hydrates a model, the others return violation lists. The respect/validation suite is excluded from the table: its benchmark only returns a bool without building messages or hydrating.

```bash
composer benchmark
```

## Compatibility

- PHP 8.3 or later, no extensions beyond the defaults.
- PHP 8.4 property hooks: writes go through `set` hooks, virtual properties are skipped, `toDict()` reads through `get` hooks.
- Same API as [Strictify Extension](https://github.com/Attributes-PHP/strictify-ext); switching between the two needs no code changes.

## Documentation

- [Quickstart](https://strictify.attributes-php.com/quickstart/) and [Guides](https://strictify.attributes-php.com/guides/validating-payloads/)
- [Reference](https://strictify.attributes-php.com/validate/) for `validate()`, `toDict()`, `call()`, `ModelConfigs`, constraints, exceptions
- [Changelog](https://strictify.attributes-php.com/changelog/) for the itemized list of everything that changed
- [llms.txt](https://strictify.attributes-php.com/llms.txt) for agents

---

Strictify was created by **[André Gil](https://www.linkedin.com/in/andre-gil/)** and is open-sourced software licensed under the [MIT license](LICENSE).
