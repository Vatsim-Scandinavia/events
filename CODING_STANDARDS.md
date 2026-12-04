# Coding Standards

These standards keep the codebase consistent and maintainable. They are a living document: when the team agrees on something new, write it down here with the reason behind it.

Laravel gives the most value when we follow its conventions. Deviating from them needs a good reason.

- [PHP](#php)
- [Laravel](#laravel)
- [JavaScript](#javascript)
- [Secure coding](#secure-coding)
- [Version control](#version-control)
- [Emergencies](#emergencies)

---

## PHP

### General

- Code style follows PSR-1, PSR-2 and PSR-12.
- Strings and identifiers that are not public-facing use camelCase.

### Class defaults

- Do not make classes `final` by default. We rarely rely on inheritance being blocked, and anyone who overrides behaviour is responsible for testing it.
- Do not make properties `readonly` by default. Read-only intent is usually clear from context (DTOs, resources).

### Nullable and union types

Prefer the short nullable syntax.

```php
// Good
public ?string $variable;

// Bad
public string|null $variable;
```

### Void return types

A method that returns nothing declares `void`, so the intent is visible to callers.

```php
public function scopeArchived(Builder $query): void
{
    $query->where('archived', true);
}
```

### Typed properties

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

### Enums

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

### Class constants

Class constants also use PascalCase.

```php
class Foo
{
    public const SessionTokenHeader = 'X-Session-Token';
}
```

### Docblocks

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

### Docblocks for iterables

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

### Constructor property promotion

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

### Traits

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

### Strings

Prefer string interpolation over `sprintf` and the `.` operator.

```php
// Good
$greeting = "Hi, I am {$name}.";

// Bad
$greeting = 'Hi, I am ' . $name . '.';
$greeting = sprintf('Hi, I am %s.', $name);
```

### Method chaining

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

### Ternary operators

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

### If statements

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

### Comments

Avoid comments by writing expressive code. When a comment explains what a block does, extract that block into a well-named method instead.

When a comment is needed, format it like this:

```php
// There should be a space after the slashes.

/*
 * Multi-line comments start each line with an asterisk.
 */
```

### Tests

- Keep helper classes for a test in the same test file where possible. Give a helper its own class only when several tests reuse it.

### Whitespace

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

---

## Laravel

### Configuration

- Config file names are kebab-case: `pdf-generator.php`.
- Config keys are snake_case: `'chrome_path' => env('CHROME_PATH')`.
- Never call `env()` outside config files. Read the value into config and use `config()`.
- Credentials for third-party services go in `config/services.php` under the service's key. Do not create a new config file per service.

### Artisan commands

- Command names are kebab-case: `php artisan delete-old-records`, not `deleteOldRecords`.
- A command always reports its result. End `handle()` with a message such as `$this->comment('All ok!');`.
- When a command loops over items, print a line before each item so a failure can be traced, and print a summary at the end.

```php
public function handle(): void
{
    $items = Item::all();

    $items->each(function (Item $item) {
        $this->info("Processing item id `{$item->id}`...");

        $this->processItem($item);
    });

    $this->comment("Processed {$items->count()} items.");
}
```

### Routing

- Public URLs are kebab-case: `/open-source`.
- Use the tuple syntax for controller actions, also in `action()`.

  ```php
  // Good
  Route::get('open-source', [OpenSourceController::class, 'index']);

  // Bad
  Route::get('open-source', 'OpenSourceController@index');
  ```

- Route names are camelCase: `->name('openSource')`.
- Put the HTTP verb first: `Route::get(...)->name(...)`, not `Route::name(...)->get(...)`.
- Route parameters are camelCase: `{newsItem}`.
- Route URLs do not start with `/`, unless the URL would otherwise be an empty string.

  ```php
  // Good
  Route::get('/', [HomeController::class, 'index']);
  Route::get('open-source', [OpenSourceController::class, 'index']);

  // Bad
  Route::get('', [HomeController::class, 'index']);
  Route::get('/open-source', [OpenSourceController::class, 'index']);
  ```

### API routing

- Resource names are plural and kebab-case: `/error-occurrences`.
- Limit nesting. Prefer `/error-occurrences/1` over `/projects/1/errors/1/error-occurrences/1`. Nest only when the parent gives context the child needs, for example `/errors/1/occurrences`.

### Controllers

- Controllers for a resource use the plural resource name: `PostsController`.
- Stick to the CRUD actions: `index`, `create`, `store`, `show`, `edit`, `update` and `destroy`. When you need another action, extract a new controller. For example, `favorite` and `unfavorite` on `PostsController` become `store` and `destroy` on `FavoritePostsController`. This is a guideline, not a hard rule.

```php
// Good
Route::post('posts/{post}/favorite', [FavoritePostsController::class, 'store']);
Route::delete('posts/{post}/favorite', [FavoritePostsController::class, 'destroy']);

// Bad
Route::post('posts/{post}/favorite', [PostsController::class, 'favorite']);
Route::delete('posts/{post}/favorite', [PostsController::class, 'unfavorite']);
```

### Validation

- Use array syntax for rules. It makes adding custom rule objects easy.

  ```php
  // Good
  'email' => ['required', 'email'],

  // Bad
  'email' => 'required|email',
  ```

- Custom validation rule names are snake_case: `Validator::extend('organisation_type', ...)`.

### Authorization

- Policies and abilities are camelCase: `Gate::define('editPost', ...)`.
- Use CRUD words for abilities, with two exceptions: use `view` instead of `show`, and `viewEmail` for seeing Members' email addresses, which no CRUD word describes.

### Translations

Use the `__()` helper for translations. It works everywhere.

### Naming classes

| Type | Convention | Examples |
| --- | --- | --- |
| Controllers | Plural resource name + `Controller`, to avoid clashes with models | `UsersController`, `EventDaysController` |
| Invokable controllers | Action + `Controller` | `PerformCleanupController` |
| Resources and transformers | Plural + `Resource` / `Transformer` | `UsersResource` |
| Jobs | The action they perform, no suffix | `CreateUser`, `PerformDatabaseCleanup` |
| Events | Tense shows timing: before or after the action | `ApprovingLoan`, `LoanApproved` |
| Listeners | Action + `Listener`, to avoid clashes with jobs | `SendInvitationMailListener` |
| Commands | Action + `Command`, to distinguish them from jobs | `PublishScheduledPostsCommand` |
| Mailables | Purpose + `Mail` | `AccountActivatedMail`, `NewEventMail` |
| Enums | No prefix or suffix | `OrderStatus`, `BookingType` |

---

## JavaScript

### Code style

Prettier decides code style. Use its defaults, with a few overrides to stay close to our PHP style.

`.editorconfig`:

```ini
indent_size = 4
```

`.prettierrc`:

```json
{
    "printWidth": 120,
    "singleQuote": true
}
```

- `printWidth: 120`: with four-space indentation and JSX, 80 characters is too short.
- `singleQuote: true`: matches our PHP.

### Variable assignment

Prefer `const`. Use `let` only when the variable is reassigned. Never use `var`.

```js
// Good
const person = { name: 'Sebastian' };
person.name = 'Seb';

// Bad: the variable is never reassigned
let person = { name: 'Sebastian' };
person.name = 'Seb';
```

### Variable names

Do not abbreviate variable names. Abbreviations are hard to follow once a block grows.

An exception: a short parameter name in a single-line arrow callback is fine when the collection name makes its meaning clear.

```js
// Good
function saveUserSessions(userSessions) {
    userSessions.forEach((userSession) => {
        saveUserSession(userSession);
    });
}

// Good
userSessions.forEach((s) => saveUserSession(s));

// Bad
function saveUserSessions(us) {
    us.forEach((s) => {
        saveUserSession(s);
    });
}
```

### Comparisons

Always use `===`. If the types may differ, convert explicitly first. Do not rely on `==` coercion.

```js
// Good
if (one === parseInt(another)) {
}

// Bad
if (one == another) {
}
```

### Function keyword vs. arrow functions

- Declare named functions with the `function` keyword.

  ```js
  // Good
  function scrollTo(offset) {
      // ...
  }

  // Bad
  const scrollTo = (offset) => {
      // ...
  };
  ```

- Very short, single-expression functions may be arrow functions.

  ```js
  const sum = (a, b) => a + b;
  ```

  Longer one-liners are harder to read. Give them a block body.

- Higher-order functions may use arrows when that is clearer.

  ```js
  const adder = (a) => (b) => sum(a, b);
  ```

- Anonymous callbacks use arrow functions, unless the callback needs its own `this`.

  ```js
  ['a', 'b'].map((a) => a.toUpperCase());
  ```

- Keep functions pure and limit the use of `this`.
- Object methods use the shorthand syntax.

  ```js
  // Good
  export default {
      handleClick(event) {
          // ...
      },
  };

  // Bad
  export default {
      handleClick: function (event) {
          // ...
      },
  };
  ```

### Destructuring

Prefer destructuring over reading from a temporary array or object.

```js
// Good
const [hours, minutes] = '12:00'.split(':');

// Bad
const time = '12:00'.split(':');
const hours = time[0];
const minutes = time[1];
```

Destructuring works well for configuration objects with defaults.

```js
function uploader({ element, url, multiple = false, beforeUpload = noop, afterUpload = noop }) {
    // ...
}
```

---

## Secure coding

### Secrets

- Never commit `.env`. Share secret values through a password manager.
- Read secrets through `config()`. Never call `env()` outside config files.
- Rotate a leaked secret immediately. Removing it from the git history is not enough.
- When rotating `APP_KEY`, put the old key in `APP_PREVIOUS_KEYS` so existing encrypted data and sessions keep working.

### Dependencies

Every dependency is attack surface.

- Commit `composer.lock` and `package-lock.json`.
- Run `composer audit` and `npm audit` in CI, so known vulnerabilities fail the build.
- Use Dependabot with a `cooldown`, so brand-new releases are not installed right away. Most malicious releases are caught within days.
- Before adding a package, check who maintains it, how widely it is used and whether it is still maintained.
- Pin third-party GitHub Actions to a full commit SHA, not a tag. Give each workflow only the `permissions` it needs.
- Never run code from a fork in a `pull_request_target` workflow. It has access to secrets.

### AI tools

- You are responsible for the code you commit, whoever or whatever wrote it. Review AI-written code like a colleague's pull request.
- Check that a package an AI suggests exists and is the one you expect. Attackers register package names that models make up.
- Content an agent reads (issues, pull requests, web pages) can contain hidden instructions. Do not give such agents secrets or write access to the repository.
- Treat LLM output as untrusted input: escape it before rendering, never execute it, and authorize every action it triggers.
- Keep LLM API keys on the server. Send a model only the data it needs.

### Authentication

- Use Laravel's own authentication building blocks instead of writing your own.
- In a custom login flow, regenerate the session after a successful login to prevent session fixation.

  ```php
  if (! Auth::attempt($credentials)) {
      throw ValidationException::withMessages([
          'email' => __('auth.failed'),
      ]);
  }

  $request->session()->regenerate();
  ```

- Define password rules once, in a service provider, and reject passwords that appear in known leaks. Use `Password::defaults()` in validation.

  ```php
  Password::defaults(fn () => Password::min(12)->uncompromised());
  ```

- Use the `hashed` cast for password attributes. Never hash passwords by hand.
- In production, set `SESSION_SECURE_COOKIE=true`, keep `http_only` enabled and set `same_site` to `lax` or `strict`.
- Admin panels and accounts with access to member data require two-factor authentication.
- API tokens get only the abilities they need and an expiry date. Sanctum tokens never expire by default.

  ```php
  $user->createToken('deploy-script', ['sites:read'], now()->addDays(30));
  ```

- When signing in through an external OAuth provider, verify everything that restricts who may sign in in the callback, on the server. A parameter sent to the provider only to preselect an account or domain is not a security check.
- Suspending an account at the identity provider does not end existing sessions. Keep session lifetimes short and do not log users in with "remember me".

### Authorization

- Check that the user is allowed to perform every read and write. Use policies from controllers and form requests.
- Never load a model from an ID in the request without checking ownership.

  ```php
  // Good
  $site = $request->user()->sites()->findOrFail($siteId);

  // Bad
  $site = Site::findOrFail($siteId);
  ```

- For nested route parameters, use `->scopeBindings()` so the child must belong to the parent.
- Test that unauthorized users cannot view or change data.

  ```php
  public function test_a_user_cannot_view_another_users_site(): void
  {
      $site = Site::factory()->create();

      $this->actingAs(User::factory()->create())
          ->get(route('sites.show', $site))
          ->assertForbidden();
  }
  ```

### Mass assignment

Never pass raw request input to `create`, `update` or `fill`. Pass validated data.

```php
// Good
$site->update($request->validated());

// Bad
$site->update($request->all());
```

### Input and output

- Blade's `{{ }}` escapes output. Use `{!! !!}` only for content you fully control. The same applies to React's `dangerouslySetInnerHTML`.
- Render user-supplied Markdown with HTML stripped and unsafe links disallowed.

  ```php
  Str::markdown($body, [
      'html_input' => 'strip',
      'allow_unsafe_links' => false,
  ]);
  ```

- Always bind values in raw queries.

  ```php
  // Good
  DB::select('select * from users where email = ?', [$email]);

  // Bad
  DB::select("select * from users where email = '{$email}'");
  ```

- Column names cannot be bound. Validate sort, group and select input against an allow-list.

  ```php
  'sort' => ['required', Rule::in(['name', 'created_at'])],
  ```

- Routes that change state use `POST`, `PUT`, `PATCH` or `DELETE`, never `GET`. CSRF protection only applies to those methods.
- Do not exclude a route from CSRF protection unless it is verified another way, for example with a webhook signature.
- Verify the signature of every incoming webhook.
- When the application fetches a URL a user supplied, make sure it cannot reach internal services (localhost, private IP ranges, cloud metadata endpoints).

### File uploads

- Validate the type and size of every upload.
- Never use the client's file name or extension. Let Laravel generate the name.

  ```php
  // Good
  $request->validate([
      'invoice' => ['required', File::types(['pdf'])->max(10 * 1024)],
  ]);

  $path = $request->file('invoice')->store('invoices', 'local');

  // Bad
  $file->storeAs('invoices', $file->getClientOriginalName(), 'public');
  ```

- Store private files on a disk that is not public, and serve them through a temporary signed URL (`URL::temporarySignedRoute()`).
- SVG files can contain JavaScript. Do not accept SVG uploads unless they are sanitized or served from a separate domain.

### Rate limiting

Rate-limit every route that can be abused: login, registration, password resets, contact forms and APIs. Define limiters in a service provider.

```php
RateLimiter::for('contactMessages', function (Request $request) {
    return Limit::perMinute(5)->by($request->ip());
});

Route::post('contact', [ContactMessagesController::class, 'store'])
    ->middleware('throttle:contactMessages');
```

### Security headers

Send these headers from the web server or a middleware:

```
Strict-Transport-Security: max-age=31536000; includeSubDomains
X-Content-Type-Options: nosniff
Referrer-Policy: strict-origin-when-cross-origin
```

For a Content Security Policy:

- Start with `Content-Security-Policy-Report-Only`, and enforce it only once there are no more violations.
- Add `frame-ancestors 'self'` to prevent the site being embedded in iframes.
- Call `Vite::useCspNonce()`.

### Logging sensitive data

Logs, error trackers and queued job payloads live longer than the database and are read by more people.

- Never log passwords, tokens, API keys or full request payloads.
- Mark sensitive parameters with `#[SensitiveParameter]` so they are left out of stack traces.
- Add sensitive model attributes to `$hidden`.
- Configure the error tracker to censor sensitive request fields.
- Queued jobs that carry sensitive data implement `ShouldBeEncrypted`.
- Store API keys and other secrets in the database with the `encrypted` cast.

### Production configuration

- Set `APP_ENV=production` and `APP_DEBUG=false`. Debug pages expose environment variables.
- Restrict access to Horizon, Telescope and Pulse.
- Development tools such as Debugbar are dev dependencies only.
- Serve everything over HTTPS and redirect HTTP to HTTPS.

### Resources

- [OWASP Top 10](https://owasp.org/Top10/2025/)
- [OWASP Laravel Cheat Sheet](https://cheatsheetseries.owasp.org/cheatsheets/Laravel_Cheat_Sheet.html)

---

## Version control

### Branches

Once a project is live, `master` must always be stable and safe to deploy. Clean up stale branches.

- Do not commit directly to `master`. Every change reaches `master` through a branch, usually squash-merged.
- Branch names use lowercase letters and hyphens, and make their purpose clear.

  ```
  Good: feature-mailchimp, fix-delivery-costs, updates-june-2026
  Bad:  random-things, develop
  ```

### Pull requests

Pull requests are useful for peer review, for checking that a branch merges cleanly, for squashing through the GitHub UI and for finding why a change was made later.

### Merging and rebasing

- Rebase your branch on `master` regularly to keep conflicts small.
- If a push is rejected, rebase first with `git rebase`.

### Commits

- Commit messages are descriptive and in the present tense.

  ```
  Good: Update deps, Fix VAT calculation in delivery costs
  Bad:  wip, commit, a lot, solid
  ```

- Prefer small, focused commits.

  ```
  Acceptable: Cart fixes
  Better:     Fix add to cart button
              Fix cart count on home
  ```

### Git tips

- Split your changes into separate commits with `git add -p`.
- Move recent commits to a new branch (only for commits nobody else has pulled):

  ```bash
  git branch new-branch
  git reset --hard HEAD~3
  git checkout new-branch
  ```

- Squash commits you already pushed, only if nobody else has pushed to the branch:

  ```bash
  git reset --soft <sha-before-your-commits>
  git commit -m "Your new message"
  git push --force-with-lease
  ```

- Remove references to deleted remote branches with `git remote prune origin` (add `--dry-run` to preview).

---

## Emergencies

We do not assign blame. The whole team owns what reaches production, and every emergency is a chance to learn.

### During an emergency

- Keep a cool head. A correct fix beats a fast one that might be wrong.
- Have a colleague review every change, however small.
- Make only the minimal fix. No unrelated changes, no performance work.
- If a bug exposes data publicly or to people who should not see it, take the application down immediately with `php artisan down`.

### After an emergency

Meet with the people involved and discuss:

- What went wrong.
- How it could have been prevented.
- What changes to the application will stop it happening again.
- How our procedures should change.
