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
9 passed, 0 failed
2 passed, 0 failed
```

Without the packages, each prints one `SKIP` line and ends with `0 passed, 0 failed, 1 skipped`. Without the server or the user, `database.php` fails. `PASS` and `SKIP` lines go to stdout, `FAIL` lines to stderr. The last line holds the totals, and the exit code is 1 when a check fails.

## How it works

`acme/shop` declares one of each thing that an app takes from a package: a service, cfg, a template layer, routes, a language file and a Controller. Its `composer.json` makes the folder a package for `TestApp`; it is never installed. `app/` holds the files that the suite gives to the app.

The served apps load their classes through `tests/autoload.php`, like the suite.

## Checks

| Check | Covers |
|---|---|
| app() is the real App, whose cfg has the baselines of the packages, then the files of the suite and then its cfg | The order of the four sources of cfg, and a new `App` for each call |
| A template finds the templates, the texts and the icons of the packages, and the templates of the app | The files below `vendor/` of the root |
| The root holds copies of what it takes from a package, and no links | Every file and folder of the root |
| A process runs one app: app() refuses a second one | The `\LogicException` |
| A provider without a composer.json above it is refused | The `\RuntimeException` |
| serve() answers a request with the Kernel, the routes and the Controllers of the packages | A page, a missing page, and an app that logs nothing |
| A service of the suite replaces that of a package, with its options | A double through `config/services.php` |
| A file in public/ is sent as it is, and the server has the INI settings of the caller | A name with a space, and `memory_limit` |
| errors() takes what the served app has logged, each once | A Controller that throws |
| The db service uses the database, in the process of the suite and in a web server | `database.php`: The database wins over the cfg of the suite, whose other keys stay |
| No file of the app holds the password | `database.php`: Every file of the root, also those that the app has written |

`php tests/run.php` runs every suite of the package.
