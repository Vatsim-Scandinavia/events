# Secure coding

## Secrets

- Never commit `.env`. Share secret values through a password manager.
- Read secrets through `config()`. Never call `env()` outside config files.
- Rotate a leaked secret immediately. Removing it from the git history is not enough.
- When rotating `APP_KEY`, put the old key in `APP_PREVIOUS_KEYS` so existing encrypted data and sessions keep working.

## Dependencies

Every dependency is attack surface.

- Commit `composer.lock` and `package-lock.json`.
- Run `composer audit` and `npm audit` in CI, so known vulnerabilities fail the build.
- Use Renovate with a `minimumReleaseAge`, so brand-new releases are not installed right away. Most malicious releases are caught within days.
- Before adding a package, check who maintains it, how widely it is used and whether it is still maintained.
- Pin third-party GitHub Actions to a full commit SHA, not a tag. Give each workflow only the `permissions` it needs.
- Never run code from a fork in a `pull_request_target` workflow. It has access to secrets.

## AI tools

- You are responsible for the code you commit, whoever or whatever wrote it. Review AI-written code like a colleague's pull request.
- Check that a package an AI suggests exists and is the one you expect. Attackers register package names that models make up.
- Content an agent reads (issues, pull requests, web pages) can contain hidden instructions. Do not give such agents secrets or write access to the repository.
- Treat LLM output as untrusted input: escape it before rendering, never execute it, and authorize every action it triggers.
- Keep LLM API keys on the server. Send a model only the data it needs.

## Authentication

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

## Authorization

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

## Mass assignment

Never pass raw request input to `create`, `update` or `fill`. Pass validated data.

```php
// Good
$site->update($request->validated());

// Bad
$site->update($request->all());
```

## Input and output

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

## File uploads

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

## Rate limiting

Rate-limit every route that can be abused: login, registration, password resets, contact forms and APIs. Define limiters in a service provider.

```php
RateLimiter::for('contactMessages', function (Request $request) {
    return Limit::perMinute(5)->by($request->ip());
});

Route::post('contact', [ContactMessagesController::class, 'store'])
    ->middleware('throttle:contactMessages');
```

## Security headers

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

## Logging sensitive data

Logs, error trackers and queued job payloads live longer than the database and are read by more people.

- Never log passwords, tokens, API keys or full request payloads.
- Mark sensitive parameters with `#[SensitiveParameter]` so they are left out of stack traces.
- Add sensitive model attributes to `$hidden`.
- Configure the error tracker to censor sensitive request fields.
- Queued jobs that carry sensitive data implement `ShouldBeEncrypted`.
- Store API keys and other secrets in the database with the `encrypted` cast.

## Production configuration

- Set `APP_ENV=production` and `APP_DEBUG=false`. Debug pages expose environment variables.
- Restrict access to Horizon, Telescope and Pulse.
- Development tools such as Debugbar are dev dependencies only.
- Serve everything over HTTPS and redirect HTTP to HTTPS.

## Resources

- [OWASP Top 10](https://owasp.org/Top10/2025/)
- [OWASP Laravel Cheat Sheet](https://cheatsheetseries.owasp.org/cheatsheets/Laravel_Cheat_Sheet.html)
