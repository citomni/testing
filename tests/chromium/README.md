# Chromium suite

Checks for `\CitOmni\Testing\Chromium` in a real headless browser. The suite needs Chrome, Chromium or Edge and fails without one; the [README](../../README.md#where-it-looks-for-a-browser) of the package lists the places where the browser is looked for.

## Run

```
php tests/chromium/run.php
```

Expected result:

```
10 passed, 0 failed
```

One case is skipped without ext-openssl, and one on macOS. `PASS` and `SKIP` lines go to stdout, `FAIL` lines to stderr. The last line holds the totals, and the exit code is 1 when a check fails.

On Windows, making the test certificate needs an `openssl.cnf`. The suite takes the one in `extras\ssl\` next to `php.exe`, which the official PHP builds have. With another build, set `OPENSSL_CONF` to one.

## How it works

| File | Role |
|---|---|
| `run.php` | The suite. The cases before close() share one browser, each in a page of its own. |
| `site.php` | Front controller of the site that the browser visits, served with `HttpServer`. |
| `https.php` | HTTPS server with a self-signed certificate that it makes for the run. It ends itself after a minute when the suite did not. |
| `worker.php` | A process that starts a browser and ends without closing it. |

The error handler of the suite throws on every warning, also on one that `@` silences, so a warning that `Chromium` expects and leaves to the suite fails a case.

The case without a browser runs `worker.php` with an empty `PATH` and without the folders of installed programs. On macOS, the browser is also looked for in `/Applications`, which no environment hides.

## Checks

| Check | Covers |
|---|---|
| navigate() loads a document, and evaluate() returns the values of its scripts | Objects as arrays, promises, `undefined` |
| awaitNewDocument() waits for the page that a form submission ends on, redirects included | `type()`, `click()` and a 303 |
| A page has cookies of its own | One browser context per page; a closed page answers no more |
| type() replaces the text of a field, and click() scrolls to an element and clicks it as a user does | `input` events, a trusted click with user activation, an element outside the viewport |
| Events wait until they are taken, each once and in order | `waitFor()` with a match, `takeEvents()` |
| A script error, a missing element, a refused address, an unknown command and an event that never comes throw | The messages; the page works afterwards |
| A certificate error stops a page, except for the key that start() is given | `start()` without and with the second argument |
| close() ends the browser, and a second call does nothing | The DevTools port no longer answers; a command throws |
| A browser that is left open closes when its suite ends | The shutdown function, in a process of its own |
| Without a browser, start() throws with the places where it looked | The message |

`php tests/run.php` runs every suite of the package.
