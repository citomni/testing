# Runner suite

Isolated checks for `\CitOmni\Testing\Runner`: Packages and apps with small suites, which the suite writes and then runs with a `tests/run.php` like that of a real repository. It needs nothing but PHP.

## Run

```
php tests/runner/run.php
```

Expected result:

```
28 passed, 0 failed
```

On Windows, and when root runs the suite, no directory can be closed to the user, so that check is skipped: `27 passed, 0 failed, 1 skipped`.

`PASS` and `SKIP` lines go to stdout, `FAIL` lines to stderr. The last line holds the totals, and the exit code is 1 when a check fails.

## Checks

| Check | Covers |
|---|---|
| Every suite runs under a heading, run.php before database.php and each in alphabetical order, and the totals add up | The order, the headings, the last line with a zero, exit code 0; a script with another name is no suite |
| A failed check fails the run, and the suites after it run | Exit code 1, and what a suite writes to stderr |
| Skipped checks do not fail a run in which another check has passed | The totals with skips |
| A suite runs on the PHP binary, the php.ini and the environment of the run, and without input | `HttpServer::phpCommand()`, an inherited variable, an empty stdin |
| Nine ways to end that count as one failure each | No totals, output after the totals, an uncaught exception, an exit code without a failed check, no check at all, totals that are printed twice, and skips that do not match the `SKIP` lines with a reason |
| A run in which every suite is skipped fails, because no check ran | The run as a whole |
| A run without suites fails | The run as a whole |
| What cannot be read fails the run: a link that leads nowhere among the suites or the packages | A junction on Windows, a symbolic link elsewhere |
| A directory that the user may not read fails the run: one suite, or all of a package | POSIX file modes |
| An app runs its own suites and then those of its citomni packages, with its own vendor/ in CITOMNI_TEST_VENDOR | `Runner::app()`: the order, the variable over an inherited one, packages of other vendors, packages without suites |
| A package whose suites are all skipped does not fail the run of the app | Skips in an app |
| tests/vendors.php says which vendors an app runs the suites of | The list |
| Six files that fail the run, and the suites that are found run | No list, names that are no Composer vendor names, an exception, and a vendor without a package in `vendor/` |
| An app in a directory whose name is a pattern runs its own suites, and not those of the directory beside it | Brackets in the path, for the suites and for the packages |
| Arguments choose the suites of the app or of a package, whatever its vendor | `app`, `<vendor>/<package>`, and a package that is not installed or has no suites |

`php tests/run.php` runs every suite of the package.
