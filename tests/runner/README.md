# Runner suite

Isolated checks for `\CitOmni\Testing\Runner` and for `\CitOmni\Testing\Checkout`, which the runner asks about the code: Packages and apps with small suites, which the suite writes and then runs with a `tests/run.php` like that of a real repository. It needs PHP, and git on `PATH`. Without git, the checks that make a repository fail.

## Run

```
php tests/runner/run.php
```

Expected result:

```
50 passed, 0 failed
```

On Windows, and when root runs the suite, no directory can be closed to the user, so that check is skipped: `49 passed, 0 failed, 1 skipped`.

`PASS` and `SKIP` lines go to stdout, `FAIL` lines to stderr. The last line holds the totals, and the exit code is 1 when a check fails.

## How it works

A check compares the output of a run line by line, without the times, because they differ from one run to the next. `run()` takes them out, and fails the check unless every suite that ran has a time, in the order in which they ran, and the run has one. So the checks of what fails a run also show that a suite has its time however it ends. What the run says about itself goes the same way: `run()` fails the check unless it is there before the first suite and above the totals, and nowhere else. `introductions()` returns it to the checks that are about it.

The runs get an environment without the packages in `CITOMNI_TEST_VENDOR`, without the git config of the developer and without the variables that git sets for a hook. The repositories of the checks are made in the same environment, so the suite commits nothing to the repository of a hook that runs it.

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
| A run with arguments does not run tests/vendors.php | A file that leaves a trace |
| A run ends with the time of each suite, also of one that fails, is skipped or ends without totals, and with its own | The end of the output as it stands: the list, the packages without suites, the time of the run and the totals |
| The time of a suite is that of its own process, and the time of the run is not less than theirs together | A suite that sleeps before one that does not, against the time that the check measures itself |
| A run of a minute or more has its time in minutes and seconds | The format below, at and above a minute, and the rounding, without a run that long |
| A run says before the first suite and above the totals when it started, on what, what was asked for and on which code | The whole output as it stands, with the order of its parts; the start in UTC under another timezone, the system without the name of the computer, and every suite of an app |
| A changed working copy has the number of its changed and untracked files instead of a tree, also when its config hides them | An ignored file, which does not count; one untracked file alone; a changed, a deleted and a staged file; the files of an untracked directory one by one; `status.showUntrackedFiles` |
| A repository without a commit says so, with its files | `git init` and nothing more |
| Code that changes during the run stands at the end as it was before the first suite and after the last, and the run passes | A suite that writes to a file, one that commits in a package beside it, and a package that stays as it is |
| A package that is no checkout of its own says so, and does not have the commit of the app around it | A copy in an app that is a repository, one with an empty `.git`, and a link to a checkout |
| Without git, and when git fails, the code says so, and the run ends as it does otherwise | A `PATH` without git, and a config that git cannot read |
| A run does not wait for a git that does not answer in time, and the line says so | A status that waits for a filter, with a shorter deadline than a run has. The filter goes on until it ends by itself. |
| A process that has not ended by its deadline is killed | A sleeping PHP process in the place of git |
| A run leaves the index of a repository as it is, and does not start what core.fsmonitor names | A file with another time than in the index, which a plain `git status` writes there, and a program in `core.fsmonitor` |
| The variables of a git hook, and what git writes besides its answer, do not change what a run says about its code | `GIT_DIR`, `GIT_WORK_TREE` and `GIT_INDEX_FILE` of another repository, and what `GIT_TRACE` and `GIT_TRACE2` write before and after the answer |
| A run of a package names the packages of citomni and of its own vendor in CITOMNI_TEST_VENDOR, and neither itself again nor what is no package | Names from `composer.json` and from the directory, an app, a directory without `composer.json`, another vendor, and what a file server puts there |
| A run of an app says what was asked for, and names the packages of that and every other in vendor/ that is a checkout | No arguments, `app`, two packages, and one that is not installed; checkouts and copies, of a vendor that is listed and of one that is not |

`php tests/run.php` runs every suite of the package.
