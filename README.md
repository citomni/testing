# CitOmni Testing

Shared, development-only test tools for CitOmni packages and apps.

`citomni/testing` holds the tools that the suites of several repositories need, so that no repository keeps a copy of its own. Each tool is one class, which a suite creates and calls. The package is no test framework and no provider: It has no Registry, contributes nothing to an app, and belongs only in development.

| Tool | Does |
|---|---|
| [`\CitOmni\Testing\Runner`](#runner) | Runs the suites of a package or an app, each in a process of its own, and adds up what they report |
| [`\CitOmni\Testing\TestApp`](#testapp) | Makes an app for a suite, with the real `App` and the Registries that the suite names |
| [`\CitOmni\Testing\TestDatabase`](#testdatabase) | Creates a database for a suite and drops it again |
| [`\CitOmni\Testing\HttpServer`](#httpserver) | Serves an app with PHP's built-in web server and sends it raw HTTP requests |
| [`\CitOmni\Testing\Chromium`](#chromium) | Drives headless Chrome, Chromium or Edge, without Node.js or a browser automation package |
| [`\CitOmni\Testing\Page`](#page) | Uses one page of that browser as a user does, with mouse, keyboard, history and files |
| [`\CitOmni\Testing\TempDir`](#tempdir) | Makes a directory for a suite and removes it again |

How a suite is written, how it reports and when it fails is in the [CitOmni testing guide](https://github.com/citomni/docs/blob/main/contribute/testing-guide.md).

---

## Requirements

- PHP, in the version that `composer.json` requires
- For `TestApp`: citomni/kernel and citomni/http, loaded by the autoloader of the suite, and citomni/infrastructure when the app has a database. `composer.json` names the releases that are too old, under `conflict`.
- For `TestDatabase`: ext-mysqli and a local MySQL or MariaDB server with the user [`citomni_test`](#the-user-of-the-test-databases)
- For `Chromium` and `Page`: Chrome, Chromium or Edge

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

## Quick start

A suite is a PHP script that calls the tools it needs. This one makes an app of citomni/http alone, serves it and sends it a request. In an app, it is `tests/ping/run.php`:

```php
<?php
declare(strict_types=1);

namespace App\Tests;

use CitOmni\Testing\TempDir;
use CitOmni\Testing\TestApp;

if (\PHP_SAPI !== 'cli') {
	throw new \RuntimeException('CLI only.');
}

\set_error_handler(static function (int $errno, string $errstr, string $errfile, int $errline): bool {
	if ((\error_reporting() & $errno) === 0) {
		return false;
	}

	throw new \ErrorException($errstr, 0, $errno, $errfile, $errline);
});

require \dirname(__DIR__) . '/autoload.php';
require \dirname(__DIR__) . '/Support/cases.php';

// The server and the directory are gone when the suite ends, also when a check fails.
$app = new TestApp(TempDir::create('app_ping') . '/app', []);
$server = $app->serve(\dirname(__DIR__) . '/autoload.php');

test('The app answers a ping and logs no error', function () use ($app, $server): void {
	$response = $server->request('GET', '/_system/ping');
	$errors = $app->errors();

	check($errors === [], 'Logged: ' . \implode(' | ', $errors));
	check(\str_starts_with($response['body'], 'OK '), 'Answered ' . $response['status'] . ': ' . $response['body']);
});

done();
```

The two files that it requires belong to the app: `tests/autoload.php` loads the classes, and `tests/Support/cases.php` has `test()`, `check()` and `done()`. Take [`autoload.php`](https://github.com/citomni/demo-app/blob/main/tests/autoload.php), [`Support/cases.php`](https://github.com/citomni/demo-app/blob/main/tests/Support/cases.php) and [`Support/CheckFailed.php`](https://github.com/citomni/demo-app/blob/main/tests/Support/CheckFailed.php) from citomni/demo-app, and list the packages of the app in the first one. Then run the suite:

```bash
php tests/ping/run.php
```

```text
PASS The app answers a ping and logs no error
1 passed, 0 failed
```

From here, the suite gives the app what the code under test needs: its packages, their cfg, a database, and routes and templates. [`article-controller/database.php`](https://github.com/citomni/demo-app/blob/main/tests/article-controller/database.php) in citomni/demo-app does so for a Controller of an app, and [`notice-management/run.php`](https://github.com/citomni/demo-provider/blob/main/tests/notice-management/run.php) in citomni/demo-provider for one of a package. A package takes the three files from citomni/demo-provider.

---

## Runner

The runner starts every suite of a repository in a PHP process of its own, passes its output on and adds up its totals. It needs no `App`, no cfg, no autoloader and no other package, so it also runs the suites of a broken kernel. A package hands its `tests/run.php` over to it:

```php
$runner = \getenv('CITOMNI_TEST_VENDOR') . '/citomni/testing/src/Runner.php';

if (!\is_file($runner)) {
	\fwrite(\STDERR, "FAIL tests/run.php - Needs citomni/testing. Set CITOMNI_TEST_VENDOR to a directory that holds the packages as <vendor>/<name>, citomni/testing included, such as an app's vendor/.\n");
	\fwrite(\STDOUT, "0 passed, 1 failed, 0 skipped\n");
	exit(1);
}

require $runner;

exit(\CitOmni\Testing\Runner::package(\dirname(__DIR__)));
```

An app gets the file from citomni/kernel, which calls `Runner::app()`: the suites of the app first, and then those of the packages it has installed. These are the packages of the vendor `citomni`, or of the vendors that the app lists in `tests/vendors.php`, as in `return ['acme', 'citomni'];`. `php tests/run.php app` runs the suites of the app alone, and `php tests/run.php <vendor>/<package>` those of one package, whatever its vendor.

- `tests/<suite>/run.php` of every suite runs before `tests/<suite>/database.php` of every suite, each group in alphabetical order.
- The last line has the totals, also when they are zero: `193 passed, 0 failed, 2 skipped`. The exit code is 0 when nothing failed and 1 otherwise.
- These count as a failure besides a failed check: a suite that ends without totals, prints them twice, ends with an exit code although no check failed, or runs no check; a number of skipped checks that is not that of the `SKIP <name>: <reason>` lines, and such a line without the name or the reason; a suite or a package that cannot be read; a `tests/vendors.php` of the app that cannot be read or used, and a vendor in it without a package in `vendor/`; and a run in which no check ran, such as one in which every suite was skipped. Skips alone do not fail a run in which another check has passed.

A suite that hangs is not stopped. It is the one below the last heading; end the run with Ctrl+C.

---

## TestApp

`TestApp` makes an application root for a suite and puts the packages in it that the suite names by their Registries. The app is the real one: The cfg is merged from the baselines, a service is found in the service map, and templates and language files are where every app has them.

```php
use CitOmni\Testing\TestApp;

$app = new TestApp($directory . '/app', [
	\CitOmni\Infrastructure\Boot\Registry::class,
	\Vendor\Package\Boot\Registry::class,
], [
	'locale' => ['language' => 'en'],
], services: [
	'auth' => ['class' => AuthDouble::class, 'options' => ['id' => 1]],
], database: $database, files: __DIR__ . '/app');

$pages = new PageRepository($app->app());                       // The App in the process of the suite.
$other = $app->app(['package' => ['page_size' => 1]]);          // One App with cfg of its own.
$server = $app->serve(\dirname(__DIR__) . '/autoload.php');     // The same app in a web server.
$response = $server->request('GET', '/items.html');
$errors = $app->errors();                                       // What the served app has logged.
```

- The providers are given in the order of a `config/providers.php`. citomni/http is always there, as in every app that answers requests.
- The `App` is one for HTTP. It has nothing that a package registers for CLI alone, such as its Commands.
- The cfg of the suite wins over the files of the suite, and those over the baselines. `files` is a directory with what else the app has, such as `config/citomni_cfg.php`, `config/citomni_http_routes.php`, `templates/` and `public/`.
- A service is replaced through the service map, like in an app. The options of a double are written to disk, so they never hold a secret.
- `app()` returns a new `App` for every call. A case that is about a cfg value, or that needs a double of its own, gives them to `app($cfg, $services)`: They are for that `App` alone, on top of those of the suite. It refuses them while the app has a compiled cache, which would hide them.
- The baselines name no mail server and hold no password, so the app reaches no mailbox and no database that the suite has not given it. Outbound HTTP is not held back: Replace `curl` when the code under test uses it.
- The environment is `dev`. `app()` defines `CITOMNI_APP_PATH` and `CITOMNI_ENVIRONMENT`, so one process calls it on one `TestApp` only. A served app has a process of its own, so a suite can serve several.
- Change no config of a served app, because OPcache may keep the earlier one. Serve another app instead.
- The classes come from the autoloader of the suite. Templates, language files and icons are copied from beside the Registry that it loads, so they are of the same version. They are copies and no links, so removing the root removes nothing of a checkout.
- `serve()` takes the file that registers this autoloader, for the process of the server. It must not put a double in place of a class of citomni/kernel.

---

## TestDatabase

`TestDatabase::create()` makes an empty database that no other run uses, on the MySQL or MariaDB server at 127.0.0.1:3306:

```php
use CitOmni\Testing\TestDatabase;

$database = TestDatabase::create('package_suite');           // citomni_test_package_suite_<random>
$database->import((string)\file_get_contents($root . '/sql/package.sql'));

$rows = $database->connection->query('SELECT * FROM items')->fetch_all(\MYSQLI_ASSOC);
$other = TestDatabase::connect($database->name);             // A second session, such as for a lock.

$database->drop();
```

- Give the database to a [`TestApp`](#testapp), and its `db` service uses it.
- The database is dropped with `drop()`, or when the suite ends, also through an uncaught exception.
- When the server is down or refuses the user, `create()` throws a `\RuntimeException`, and the suite fails.

### The user of the test databases

Suites connect as `citomni_test`, whose rights end at the databases whose names start with `citomni_test_`. A suite that selects a wrong database can then damage nothing but other test databases. Create the user once, as an administrator of the server:

```sql
CREATE USER 'citomni_test'@'127.0.0.1' IDENTIFIED BY '<password>';
GRANT ALL PRIVILEGES ON `citomni\_test\_%`.* TO 'citomni_test'@'127.0.0.1';
```

The password comes from `CITOMNI_TEST_PASSWORD`, as [Setting the variables on Windows](https://github.com/citomni/docs/blob/main/contribute/testing-guide.md#setting-the-variables-on-windows) in the testing guide describes. Suites that do not use `TestDatabase` yet connect as `root` with the same variable, so both users need the same password until every suite does.

MySQL has deprecated wildcards in such a grant since 8.0.35. There, use a server or an instance that holds nothing but test databases.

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

- `$server->origin` is the address, such as `http://127.0.0.1:49152`. The server speaks no HTTPS.
- Every request is a new PHP request in the server's process, so only files survive between requests, as under PHP-FPM.
- The server answers one request at a time. An app that sends a request to itself waits for it in vain.
- The server runs on the PHP binary and the php.ini of the suite, plus the INI settings that the suite gives it. `HttpServer::phpCommand()` returns that command for other PHP processes of a suite, such as the workers of a race.
- The output of the server goes to `server.log` in the app root, and `logTail()` returns the end of it. That end is also in the `\RuntimeException` of a server that does not start, and of a request that gets no HTTP response within 15 seconds.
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

No setting and no environment variable selects the browser. Without one, `start()` throws with the places where it looked, and the suite fails. `chrome-headless-shell` under one of these names is not enough: It keeps no page for Back and Forward, so checks of pages that are kept fail in it.

---

## Page

`Page` uses one page of the browser as a user does. It has a browser context of its own, so cases share nothing:

```php
use CitOmni\Testing\Page;

$page = new Page($browser, $server->origin, width: 360, scheme: 'dark');

$page->goto('/items.html');
$page->type('#name', 'Ada');
$page->press('Control+s');
$page->arrive();                                       // The page that the save leads to has loaded.

$address = $page->address();                           // Its path and query, as the address bar shows them.
$messages = $page->texts('.message');                  // What the page shows, without hidden elements.
$value = $page->js('return dom.one(args[0]).value;', '#name');
$problems = $page->problems();                         // Scripts that failed, and dialogs that nobody answered.

$page->close();
```

- `click()`, `doubleClick()`, `clickAt()`, `pointAt()`, `tap()`, `type()` and `press()` send real input events, so focus, user activation and default actions are the browser's own. An element that the page does not show cannot be clicked.
- `click()`, `doubleClick()` and `tap()` wait until a click hits the element, as after something that covered it for a moment. When it does not within 5 seconds, they say what the click hits instead. To click whatever is there, use `clickAt()`.
- `press()` knows the keys `Delete`, `Enter`, `Escape`, `Space`, `Tab` and `s`, also after `Control+` or `Shift+`. Another key goes through `send()`, with `Input.dispatchKeyEvent`.
- `choose()` chooses an option of a select element, and `attach()` chooses files.
- `goto()`, `reload()` and `travel()` load a page, and `travel()` says whether the browser had kept it in its back/forward cache. `depart()` is a `travel()` that does not wait for the page to load. `clickAndAnswer()` and `gotoAndLeave()` answer the browser's question whether to leave a page.
- `until()` waits for a state, and `settle()` gives something that must not happen the time to happen.
- `js()` runs the body of a function with two parameters. `args` has the further arguments, and `dom` the helpers of [`src/Page.js`](src/Page.js): `one()`, `all()`, `shown()`, `text()` and `set()`.
- The settings of a page are its size, color scheme and reduced motion, a touch screen, and a browser without scripts or without native dialogs. `resize()` and `media()` change the first three while the page is open.
- A missing element, a script error and a timeout throw a `\RuntimeException` that says what the page shows or which dialog holds it back. `send()`, `events()`, `awaitEvent()` and `nodes()` reach the DevTools protocol for the rest.

---

## TempDir

`TempDir::create()` makes an empty directory that no other run uses, for an app, the profile of a browser or other files of a suite:

```php
use CitOmni\Testing\TempDir;

$directory = TempDir::create('package_suite');           // <temp>/citomni_test_package_suite_<random>
```

The directory is removed with `TempDir::remove()`, or when the suite ends, after the servers and browsers that work in it have stopped. A link in it goes, and what it leads to stays. If a run is interrupted, remove leftover `citomni_test_*` directories yourself.

---

## Troubleshooting

Most messages of the tools say what is wrong. These symptoms have a cause elsewhere:

| Symptom | What to check |
|---|---|
| `Class "CitOmni\..." not found`, or `does not exist` | The autoloader of the suite has no line for the package, or the package is not where the line says. [Installation](#installation) shows the line of citomni/testing. A `TestApp` also needs those of citomni/http and citomni/kernel. |
| `Unknown app component: app->db`, or another service | The Registry with that service is not among the providers of the `TestApp`. Only that of citomni/http is always there. |
| A served app answers 404, or `Template '...@app' not found` | A `TestApp` has the routes and the templates of its packages, and those of an app only when `files` has them. |
| `errors()` is empty, but the answer is not the page | The app failed before its error handler was in place, such as on a class that the file given to `serve()` does not load. PHP's message is in the answer or in `server.log`, as `display_errors` and `log_errors` in php.ini say. With `display_errors` on, the status is 200, so check what a page holds and not its status alone. |
| `No HTTP response.` | The app took more than 15 seconds, such as by waiting for a request to itself, or it ended the process of the server. |
| `Cannot connect to the test server as citomni_test@127.0.0.1:3306` | The server is down, [the user](#the-user-of-the-test-databases) does not exist, or `CITOMNI_TEST_PASSWORD` does not hold its password in this process. A terminal from before the variable was set does not have it. |
| `Access denied for user 'citomni_test'@'127.0.0.1' to database '...'` | The user exists, but without the `GRANT` for [the test databases](#the-user-of-the-test-databases). |
| `Cannot drop citomni_test_..., which a transaction may still use` | A connection of the suite has a transaction open. That of an `App` stays open after the last use of the `App`, until `\gc_collect_cycles()` frees both, because the `App` and its `db` service refer to each other. |
| `Cannot remove ...` on stderr when the suite ends | A process still uses a file in the directory, such as one that the suite has started itself and not ended. It fails no check. Remove the directory yourself. |

[Troubleshooting](https://github.com/citomni/docs/blob/main/contribute/testing-guide.md#troubleshooting) in the testing guide is about every suite, such as one that ends without totals.

---

## Develop the package

Run every suite in the package root; `composer test` does the same:

```bash
php tests/run.php
php tests/http-server/run.php    # one suite alone
```

The suites of `TestApp` load citomni/http, citomni/infrastructure and citomni/kernel from the directory in `CITOMNI_TEST_VENDOR`, and are skipped without them. The others need no other package. The database suites need the server and the user that [TestDatabase](#testdatabase) describes, and those of `Chromium` and `Page` need [a browser](#where-it-looks-for-a-browser). Without them, they fail.

| Suite | Covers |
|---|---|
| [`tests/runner`](tests/runner/README.md) | `Runner`: the order of the suites, the totals, what fails a run, and the packages of an app |
| [`tests/test-app`](tests/test-app/README.md) | `TestApp`: cfg, services, templates and routes in the process of a suite and in a web server, and the database |
| [`tests/test-database`](tests/test-database/README.md) | `TestDatabase`: create, import, connect and drop, on a real server |
| [`tests/http-server`](tests/http-server/README.md) | `HttpServer`: requests, responses, start and stop |
| [`tests/chromium`](tests/chromium/README.md) | `Chromium`: pages, input, events, errors, certificates, start and end, in a real browser |
| [`tests/page`](tests/page/README.md) | `Page`: what a user can do in a page and what the page says about it, in a real browser |
| [`tests/temp-dir`](tests/temp-dir/README.md) | `TempDir`: what it removes, what it leaves alone, and the end of a suite |

Code and documentation follow the [CitOmni Coding & Documentation Conventions](https://github.com/citomni/docs/blob/main/contribute/CONVENTIONS.md).

---

## Copyright

© 2026-present Lars Grove Mortensen.

The underlying **CitOmni Framework** is © 2012-present **Lars Grove Mortensen**, licensed under the MIT License.

---

## Trademark notice

See [`TRADEMARKS.md`](./TRADEMARKS.md) for the CitOmni trademark notice applicable to this package.

---

## License

citomni/testing is released under the MIT License. See [`LICENSE`](./LICENSE) and [`NOTICE`](./NOTICE).
