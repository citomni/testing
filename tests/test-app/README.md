# TestApp suites

Checks for `\CitOmni\Testing\TestApp`: An app with the small provider package `acme/shop` in [`tests/Support/Shop/`](../Support/Shop/), in the process of the suite and in PHP's built-in web server.

| Entry point | Needs |
|---|---|
| `run.php` | citomni/http, citomni/infrastructure and citomni/kernel in `CITOMNI_TEST_VENDOR` |
| `database.php` | The same, and the server and the user that [TestDatabase](../../README.md#testdatabase) describes |

## Run

```
php tests/test-app/run.php
php tests/test-app/database.php
```

Expected results:

```
14 passed, 0 failed
3 passed, 0 failed
```

Without the packages, each prints one `SKIP` line and ends with `0 passed, 0 failed, 1 skipped`. Without the server or the user, `database.php` fails. `PASS` and `SKIP` lines go to stdout, `FAIL` lines to stderr. The last line holds the totals, and the exit code is 1 when a check fails.

## How it works

`acme/shop` declares one of each thing that an app takes from a package: a service, cfg, a template layer, routes, a language file and a Controller. Its `composer.json` makes the folder a package for `TestApp`; it is never installed. `app/` holds the files that both entry points give to the app. Two of them, `citomni_http_cfg.dev.php` and `services_http.php`, are the ones that the kernel reads last.

The served apps load their classes through `tests/autoload.php`, like the suite. Two cases serve an app with an autoloader that loads nothing. One of them does so in `worker.php`, a process with a php.ini of its own, because a server gets the php.ini of the process that starts it.

## Checks

| Check | Covers |
|---|---|
| app() is the real App, whose cfg has the baselines of the packages, then the files of the suite and then its cfg | The order of the sources of cfg, also that the suite wins over the config file that the kernel reads last, and a new `App` for each call |
| app() gives cfg and services to one App, on top of what the suite has given all of them | The arguments of `app()`: They win over the files of the suite, what they leave out stays, and the next `App` does not get them |
| A config file of the suite is evaluated in the app, so it can use CITOMNI_APP_PATH and __DIR__ | Both lead to the root of the app, for every `App` and for one with cfg of its own |
| app() refuses cfg and services for one App while a compiled cache of the app would hide them | The `\LogicException`, with a cache of the cfg and with one of the services, and none after `App::clearCache()` |
| A template finds the templates, the texts and the icons of the packages, and the templates of the app | The files below `vendor/` of the root |
| The root holds copies of what it takes from a package, and no links | Every file and folder of the root |
| A process runs one app: app() refuses a second one | The `\LogicException` |
| A provider without a composer.json above it is refused | The `\RuntimeException` |
| serve() answers a request with the Kernel, the routes and the Controllers of the packages | A page, a missing page, and an app that logs nothing |
| A service of the suite replaces that of a package, with its options | A double through the service map |
| A file in public/ is sent as it is, and the server has the INI settings of the caller | A name with a space, and `memory_limit` |
| errors() takes what the served app has logged, each once | A Controller that throws |
| An app that fails before its error handler is in place answers 500, and server.log has the message, whatever php.ini says | A php.ini that shows errors, reports and logs none, and names another log |
| A suite can turn display_errors on, and gets the message of such an app in the answer | The second argument of `serve()` over the settings of `serve()` itself |
| The db service uses the database, in the process of the suite and in a web server | `database.php`: The database wins over the cfg and the files of the suite, whose other keys stay |
| The cfg of one App does not lead its db service to another database | `database.php`: The database also wins over the cfg that `app()` gets |
| No file of the app holds the password | `database.php`: Every file of the root, also those that the app has written |

`php tests/run.php` runs every suite of the package.
