# JavaScript

## Code style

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

## Variable assignment

Prefer `const`. Use `let` only when the variable is reassigned. Never use `var`.

```js
// Good
const person = { name: 'Sebastian' };
person.name = 'Seb';

// Bad: the variable is never reassigned
let person = { name: 'Sebastian' };
person.name = 'Seb';
```

## Variable names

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

## Comparisons

Always use `===`. If the types may differ, convert explicitly first. Do not rely on `==` coercion.

```js
// Good
if (one === parseInt(another)) {
}

// Bad
if (one == another) {
}
```

## Function keyword vs. arrow functions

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

## Destructuring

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
