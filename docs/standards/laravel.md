# Laravel

## Configuration

- Config file names are kebab-case: `pdf-generator.php`.
- Config keys are snake_case: `'chrome_path' => env('CHROME_PATH')`.
- Never call `env()` outside config files. Read the value into config and use `config()`.
- Credentials for third-party services go in `config/services.php` under the service's key. Do not create a new config file per service.

## Artisan commands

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

## Routing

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

## API routing

- Resource names are plural and kebab-case: `/error-occurrences`.
- Limit nesting. Prefer `/error-occurrences/1` over `/projects/1/errors/1/error-occurrences/1`. Nest only when the parent gives context the child needs, for example `/errors/1/occurrences`.

## Controllers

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

## Validation

- Use array syntax for rules. It makes adding custom rule objects easy.

  ```php
  // Good
  'email' => ['required', 'email'],

  // Bad
  'email' => 'required|email',
  ```

- Custom validation rule names are snake_case: `Validator::extend('organisation_type', ...)`.

## Authorization

- Policies and abilities are camelCase: `Gate::define('editPost', ...)`.
- Use CRUD words for abilities, with two exceptions: use `view` instead of `show`, and `viewEmail` for seeing Users' email addresses, which no CRUD word describes.

## Translations

Use the `__()` helper for translations. It works everywhere.

## Naming classes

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
