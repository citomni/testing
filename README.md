# CitOmni Testing

Shared, development-only test tools for CitOmni packages and apps.

`citomni/testing` holds the tools that the suites of several repositories need, so that no repository keeps a copy of its own. Each tool is one class, which a suite creates and calls. The package is no test framework and no provider: It has no Registry, contributes nothing to an app, and belongs only in development.

| Tool | Does |
|---|---|
| [`\CitOmni\Testing\HttpServer`](#httpserver) | Serves an app with PHP's built-in web server and sends it raw HTTP requests |
| [`\CitOmni\Testing\Chromium`](#chromium) | Drives headless Chrome, Chromium or Edge, without Node.js or a browser automation package |

How a suite is written, how it reports and when it fails is in the [CitOmni testing guide](https://github.com/citomni/docs/blob/main/contribute/testing-guide.md).

---

## Requirements

- PHP 8.5+
- For `Chromium`: Chrome, Chromium or Edge

---

## Installation

An app takes the package as a development dependency, so `composer install --no-dev` leaves it out of production:

```bash
composer require --dev citomni/testing
```

A package has no `vendor/`. Its suites find citomni/testing where they find every other package, in the directory in `CITOMNI_TEST_VENDOR`, as [Other packages](https://github.com/citomni/docs/blob/main/contribute/testing-guide.md#other-packages) in the testing guide describes. Suites with an autoloader of their own add the namespace to it:

```php
'CitOmni\\Testing\\' => $vendor . '/citomni/testing/src/',
```

A suite that uses the tools fails without them. It is not skipped, because the tools are part of the suite and not of the code under test.

---

## HttpServer

`HttpServer::start()` serves `public/` of an app on a free port of 127.0.0.1, with `public/index.php` as the front controller of every path. The suite writes the app:

```php
use CitOmni\Testing\HttpServer;

$server = HttpServer::start($appDir, ['memory_limit' => '64M']);

$response = $server->request('POST', '/items.json', ['Content-Type' => 'application/json'], '{"name":"Ada"}');
// ['status' => 201, 'headers' => ['content-type' => 'application/json', ...], 'body' => '...']

$server->stop();
```

- Every request is a new PHP request in the server's process, so only files survive between requests, as under PHP-FPM.
- The server runs on the PHP binary and the php.ini of the suite, plus the INI settings that the suite gives it. `HttpServer::phpCommand()` returns that command for other PHP processes of a suite, such as the workers of a race.
- The output of the server goes to `server.log` in the app root. A server that does not start, and a request that gets no HTTP response, throw a `\RuntimeException` with the end of it.
- The server ends with `stop()`, or when the suite ends, also through an uncaught exception.

---

## Chromium

`Chromium::start()` starts a headless browser with a profile of its own and speaks the DevTools protocol with it:

```php
use CitOmni\Testing\Chromium;

$browser = Chromium::start($dir);  // An empty directory for the profile and browser.log.
$page = $browser->newPage();       // Shares no cookies, storage or cache with other pages.

$browser->navigate($page, $url);
$browser->type($page, '#name', 'Ada');
$browser->click($page, 'button[type="submit"]');
$browser->awaitNewDocument($page);
$heading = $browser->evaluate($page, 'document.querySelector("h1").textContent');

$browser->closePage($page);
$browser->close();
```

- `click()` scrolls to the element and sends real mouse events, so user activation and focus work as in normal use. `type()` replaces the text of a field as an input method does, with `input` events but no key events.
- `evaluate()` waits for promises and returns objects as arrays.
- `send()` sends any [DevTools command](https://chromedevtools.github.io/devtools-protocol/), and `waitFor()` and `takeEvents()` read the events. What has no method of its own, such as screenshots, key presses and color schemes, goes through them.
- Nothing waits without a deadline. A script error, a missing element, a failed navigation and a timeout throw a `\RuntimeException`.
- The browser ends with `close()`, or when the suite ends, also through an uncaught exception.

### Certificates

A certificate error stops a page, as it does for a user. For a self-signed test certificate, give `start()` the base64 SHA-256 of the certificate's SubjectPublicKeyInfo as its second argument. The browser then ignores certificate errors for that key only.

### Where it looks for a browser

`start()` takes the first browser it finds:

| System | Places, in order |
|---|---|
| Windows | `Google\Chrome\Application\chrome.exe`, `Chromium\Application\chrome.exe` and `Microsoft\Edge\Application\msedge.exe`, each in `%ProgramFiles%`, `%ProgramFiles(x86)%` and `%LOCALAPPDATA%`; then `chrome.exe` and `msedge.exe` on `PATH` |
| macOS | Google Chrome, Chromium and Microsoft Edge in `/Applications`; then `google-chrome` and `chromium` on `PATH` |
| Others | `google-chrome`, `google-chrome-stable`, `chromium`, `chromium-browser`, `chrome`, `microsoft-edge` and `microsoft-edge-stable` on `PATH` |

No setting and no environment variable selects the browser. Without one, `start()` throws with the places where it looked, and the suite fails.

---

## Tests

```bash
php tests/run.php
php tests/http-server/run.php    # one suite alone
```

The tools need nothing but PHP and a browser, so the suites load no other package and need no `CITOMNI_TEST_VENDOR`.

| Suite | Covers |
|---|---|
| [`tests/http-server`](tests/http-server/README.md) | `HttpServer`: requests, responses, start and stop |
| [`tests/chromium`](tests/chromium/README.md) | `Chromium`: pages, input, events, errors, certificates, start and end, in a real browser |

---

## Coding conventions

See the [CitOmni Coding & Documentation Conventions](https://github.com/citomni/docs/blob/main/contribute/CONVENTIONS.md).

---

## License

citomni/testing is released under the MIT License.
See [`LICENSE`](./LICENSE) and [`NOTICE`](./NOTICE).

## Trademarks

See [`TRADEMARKS.md`](./TRADEMARKS.md) for the CitOmni trademark notice
applicable to this package.
