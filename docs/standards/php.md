# PHP

## General

- Code style follows PSR-1, PSR-2 and PSR-12.
- Strings and identifiers that are not public-facing use camelCase.

## Class defaults

- Do not make classes `final` by default. We rarely rely on inheritance being blocked, and anyone who overrides behaviour is responsible for testing it.
- Do not make properties `readonly` by default. Read-only intent is usually clear from context (DTOs, resources).

## Nullable and union types

Prefer the short nullable syntax.

```php
// Good
public ?string $variable;

// Bad
public string|null $variable;
```

## Void return types

A method that returns nothing declares `void`, so the intent is visible to callers.

```php
public function scopeArchived(Builder $query): void
{
    $query->where('archived', true);
}
```

## Typed properties

Type every property where possible. Do not use a docblock in place of a type.

```php
// Good
class Foo
{
    public string $bar;
}

// Bad
class Foo
{
    /** @var string */
    public $bar;
}
```

## Enums

Enum cases use PascalCase.

```php
enum Suit
{
    case Clubs;
    case Diamonds;
    case Hearts;
    case Spades;
}

Suit::Diamonds;
```

## Class constants

Class constants also use PascalCase.

```php
class Foo
{
    public const SessionTokenHeader = 'X-Session-Token';
}
```

## Docblocks

- Do not add a docblock to a fully type-hinted method unless a description adds context. Descriptions are full sentences ending with a period.
- Import class names and use the short name in docblocks.

  ```php
  // Good
  use App\Support\Url;

  /** @return Url */

  // Bad
  /** @return \App\Support\Url */
  ```

- Keep docblocks on one line where possible.

  ```php
  // Good
  /** @var string */

  // Bad
  /**
   * @var string
   */
  ```

- When a value can have several types, list the most common type first.

  ```php
  // Good
  /** @var Collection|SomeVendor\Collection */

  // Bad
  /** @var SomeVendor\Collection|Collection */
  ```

- If one parameter or the return value needs a docblock, document all parameters and the return value.

  ```php
  // Good
  /**
   * @param string $url
   * @param array<string, string> $headers
   * @return Response
   */
  public function get(string $url, array $headers): Response

  // Bad: only part of the signature is documented
  /**
   * @param array<string, string> $headers
   */
  public function get(string $url, array $headers): Response
  ```

## Docblocks for iterables

Document the key and value types of iterables. This helps static analysis and IDE autocompletion.

```php
/**
 * @param array<int, Position> $positions
 * @param int $limit
 * @return Collection<int, Shift>
 */
public function build(array $positions, int $limit): Collection
```

Arrays with fixed keys use shape syntax.

```php
/** @return array{first: Shift, second: Shift} */
```

A single-line docblock is fine when only one annotation is needed.

## Constructor property promotion

Use constructor property promotion when all properties can be promoted. Put each parameter on its own line with a trailing comma. Do not mix promoted and manually assigned properties.

```php
class Booking
{
    public function __construct(
        protected string $callsign,
        protected Carbon $startsAt,
    ) {
    }
}
```

## Traits

Use one `use` statement per trait. It produces cleaner diffs.

```php
// Good
class User extends Model
{
    use HasFactory;
    use Notifiable;
}

// Bad
class User extends Model
{
    use HasFactory, Notifiable;
}
```

## Strings

Prefer string interpolation over `sprintf` and the `.` operator.

```php
// Good
$greeting = "Hi, I am {$name}.";

// Bad
$greeting = 'Hi, I am ' . $name . '.';
$greeting = sprintf('Hi, I am %s.', $name);
```

## Method chaining

Once a chain breaks across lines, every following `->` goes on its own line. Keeping the whole chain on one line is also fine, for example for short property access. Never mix the two.

```php
// Good
$events = Event::query()
    ->where('published', true)
    ->orderBy('starts_at')
    ->get();

$user->team->update(['name' => $name]);

// Bad
$events = Event::query()->where('published', true)
    ->orderBy('starts_at')->get();
```

## Ternary operators

Put each part of a ternary on its own line, unless the whole expression is very short.

```php
// Good
$result = $object instanceof Model
    ? $object->name
    : 'A default value';

$name = $isFoo ? 'foo' : 'bar';

// Bad
$result = $object instanceof Model ? $object->name : 'A default value';
```

## If statements

- Always use curly braces.
- Handle the unhappy path first and return or throw early. The happy path stays unindented at the end of the function.
- Avoid `else`. Use early returns. A simple two-way choice can be a ternary.
- Prefer separate `if` statements over one compound condition. They are easier to debug.

```php
// Good
if (! $user) {
    throw new UserNotFound();
}

if (! $user->isActive()) {
    return;
}

$user->notify(new EventPublished($event));

// Bad
if ($user && $user->isActive()) {
    $user->notify(new EventPublished($event));
} else {
    throw new UserNotFound();
}
```

## Comments

Avoid comments by writing expressive code. When a comment explains what a block does, extract that block into a well-named method instead.

When a comment is needed, format it like this:

```php
// There should be a space after the slashes.

/*
 * Multi-line comments start each line with an asterisk.
 */
```

## Tests

- Keep helper classes for a test in the same test file where possible. Give a helper its own class only when several tests reuse it.

## Whitespace

- Put a blank line between statements to let the code breathe, except for a run of equivalent single-line operations (for example a list of columns in a migration). This is a judgement call, not a rule that is enforced.
- No blank line directly after an opening `{` or before a closing `}`.

```php
// Good
public function getPage(string $url): Page
{
    $page = $this->pages()->where('slug', $url)->first();

    if (! $page) {
        return null;
    }

    return $page;
}

// Bad
public function getPage(string $url): Page
{

    $page = $this->pages()->where('slug', $url)->first();
    if (! $page) {
        return null;
    }
    return $page;

}
```
