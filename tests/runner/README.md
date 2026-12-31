# Runner suite

Isolated checks for `\CitOmni\Testing\Runner`: Packages and apps with small suites, which the suite writes and then runs with a `tests/run.php` like that of a real repository. It needs nothing but PHP.

## Run

```
php tests/runner/run.php
```

Expected result:

```
37 passed, 0 failed
```

On Windows, and when root runs the suite, no directory can be closed to the user, so that check is skipped: `36 passed, 0 failed, 1 skipped`.

`PASS` and `SKIP` lines go to stdout, `FAIL` lines to stderr. The last line holds the totals, and the exit code is 1 when a check fails.

## How it works

A check compares the output of a run line by line, without the times, because they differ from one run to the next. `run()` takes them out, and fails the check unless every suite that ran has a time, in the order in which they ran, and the run has one. So the checks of what fails a run also show that a suite has its time however it ends.

## Checks

| Check | Covers |
|---|---|
| Every suite runs under a heading, run.php before database.php and each in alphabetical order, and the totals add up | The order, the headings, the last line with a zero, exit code 0; a script with another name is no suite |
| A failed check fails the run, and the suites after it run | Exit code 1, and what a suite writes to stderr |
| Skipped checks do not fail a run in which another check has passed | The totals with skips; a name with colons, and two spaces before the reason |
| A suite runs on the PHP binary, the php.ini and the environment of the run, and without input | `HttpServer::phpCommand()`, an inherited variable, an empty stdin |
| Eleven ways to end that count as one failure each | No totals, output after the totals, an uncaught exception, an exit code without a failed check, no check at all, totals that are printed twice, more or fewer skips than `SKIP` lines, and a `SKIP` line without a name or a reason |
| A run in which every suite is skipped fails, because no check ran | The run as a whole |
| A run without suites fails | The run as a whole |
| What cannot be read fails the run: a link that leads nowhere among the suites or the packages, or to the suites of one | A junction on Windows, a symbolic link elsewhere |
| A directory that the user may not read fails the run: one suite, all of a package, or the package itself | POSIX file modes |
| An app runs its own suites and then those of its citomni packages, with its own vendor/ in CITOMNI_TEST_VENDOR | `Runner::app()`: the order, the variable over an inherited one, packages of other vendors, packages without suites |
| A directory beside the packages with a name that no package can have is none | What a file server puts there, such as `@eaDir` and `lost+found`, and names that packages do have |
| A package whose suites are all skipped does not fail the run of the app | Skips in an app |
| tests/vendors.php says which vendors an app runs the suites of | The list |
| Six files that fail the run, and the suites that are found run | No list, names that are no Composer vendor names, an exception, and a vendor without a package in `vendor/` |
| A tests/vendors.php that is no file fails the run, and the suites of the app run | A directory with that name |
| A tests/vendors.php that ends the process fails the run | `exit(0)` in the file |
| An app without packages fails the run, and its own suites run | No `vendor/` |
| An app in a directory whose name is a pattern runs its own suites, and not those of the directory beside it | Brackets in the path, for the suites and for the packages |
| Arguments choose the suites of the app or of a package, whatever its vendor | `app`, `<vendor>/<package>`, and a package that is not installed or has no suites |
| A run ends with the time of each suite, also of one that fails, is skipped or ends without totals, and with its own | The end of the output as it stands: the list, the packages without suites, the time of the run and the totals |
| The time of a suite is that of its own process, and the time of the run is not less than theirs together | A suite that sleeps before one that does not, against the time that the check measures itself |
| A run of a minute or more has its time in minutes and seconds | The format below, at and above a minute, and the rounding, without a run that long |

`php tests/run.php` runs every suite of the package.
