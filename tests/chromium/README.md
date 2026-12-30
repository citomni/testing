# Chromium suite

Checks for `\CitOmni\Testing\Chromium` in a real headless browser. The suite needs Chrome, Chromium or Edge and fails without one; the [README](../../README.md#where-it-looks-for-a-browser) of the package lists the places where the browser is looked for.

## Run

```
php tests/chromium/run.php
```

Expected result:

```
19 passed, 0 failed
```

One case is skipped without ext-openssl, and one on macOS. `PASS` and `SKIP` lines go to stdout, `FAIL` lines to stderr. The last line holds the totals, and the exit code is 1 when a check fails.

On Windows, making the test certificate needs an `openssl.cnf`. The suite takes the one in `extras\ssl\` next to `php.exe`, which the official PHP builds have. With another build, set `OPENSSL_CONF` to one.

## How it works

| File | Role |
|---|---|
| `run.php` | The suite. The cases about pages, input, dialogs and errors share one browser, each in a page of its own. |
| `site.php` | Front controller of the site that the browser visits, served with `HttpServer`. |
| `https.php` | HTTPS server with a self-signed certificate that it makes for the run. It ends itself after a minute when the suite did not. |
| `worker.php` | A process that starts a browser and ends without closing it. |

The error handler of the suite throws on every warning, also on one that `@` silences, so a warning that `Chromium` expects and leaves to the suite fails a case.

The cases about a deadline within a message and about an event from before a dialog have no browser, because a browser decides itself when it sends what. They connect the driver to a socket of the suite, by reflection, and send it the messages themselves.

The case without a browser runs `worker.php` with an empty `PATH` and without the folders of installed programs. On macOS, the browser is also looked for in `/Applications`, which no environment hides.

## Checks

| Check | Covers |
|---|---|
| navigate() loads a document, and evaluate() returns the values of its scripts | Objects as arrays, promises, `undefined` |
| awaitNewDocument() waits for the page that a form submission ends on, redirects included | `type()`, `click()` and a 303 |
| A page has cookies of its own | One browser context per page; a closed page answers no more |
| type() replaces the text of a field, and click() scrolls to an element and clicks it as a user does | `input` events, a trusted click with user activation, an element outside the viewport |
| Events wait until they are taken, each once and in order | `waitFor()` with a match, `takeEvents()` |
| awaitDialog() returns the dialog that a click opens, and the script goes on with the answer to it | `alert()`, `confirm()` and `prompt()`, accepted and dismissed, with and without a text, and no wait for a deadline |
| awaitDialog() waits for a dialog that opens later, and passes on every fault but the dialog | A second dialog after the first, one of a timer, no dialog, and a fault of the action while a dialog is open |
| A navigation gives the suite the question whether to leave, and the dialog of a page that loads | `beforeunload` with both answers, and `alert()` before the load event |
| A dialog that the suite does not expect ends the call that it holds back at once, and the exception names it | The call that opens the dialog, later ones, and another page |
| A page is held back until its dialog is answered, whatever the suite has taken | The event of the dialog taken with `takeEvents()` and `waitFor()`, `awaitDialog()`, another click in `awaitDialog()`, and the answer by a DevTools command |
| waitFor() returns an event that has arrived, also while a dialog is open, and waits for no other | An event from before the dialog, and one from after it has closed |
| A script error, a missing element, a refused address, an unknown command and an event that never comes throw | The messages; the page works afterwards |
| A certificate error stops a page, except for the key that start() is given | `start()` without and with the second argument |
| A deadline that passes within a frame loses nothing, and later commands get their own answers | A frame in each form of the length, cut after every byte of its head and in its payload, and an answer that comes after its deadline |
| A deadline that passes between two fragments loses nothing of the message | Three fragments with a ping between them, and the message after them |
| start() passes the flags of the suite on to the browser, after its own | The command line of the browser |
| close() ends the browser, and a second call does nothing | The DevTools port no longer answers; a command throws |
| A browser that is left open closes when its suite ends | The shutdown function, in a process of its own |
| Without a browser, start() throws with the places where it looked | The message |

`php tests/run.php` runs every suite of the package.
