# TempDir suite

Isolated checks for `\CitOmni\Testing\TempDir` on real directories below the system's temporary directory. It needs nothing but PHP.

## Run

```
php tests/temp-dir/run.php
```

Expected result:

```
7 passed, 0 failed
```

On Windows, and when root runs the suite, no directory can be closed to the user, so that check is skipped: `6 passed, 0 failed, 1 skipped`.

`PASS` and `SKIP` lines go to stdout, `FAIL` lines to stderr. The last line holds the totals, and the exit code is 1 when a check fails.

## How it works

| File | Role |
|---|---|
| `run.php` | The suite. |
| `worker.php` | A process that serves an app from a directory of `TempDir` and ends without stopping the server or removing the directory, or that removes the directory while it may not look for it. |

The links in the check of links are junctions on Windows, because a junction needs no rights there and PHP does not report it as a link. On other systems they are symbolic links.

## Checks

| Check | Covers |
|---|---|
| create() makes an empty directory of its own, with its name in the path | The form of the path, which resolves to itself |
| remove() removes the directory with everything in it, and a second call does nothing | Folders in folders, a read-only file, a hidden one, a name that is not ASCII; a later directory at the same path stays |
| remove() waits for nothing when the suite has removed the directory itself | A directory that is gone already |
| remove() refuses a directory that create() did not make | The `\LogicException`; the directory stays |
| A link in the directory goes, also one that leads nowhere, and what it leads to stays | A link to a directory with files in it, as to the checkout of a package, and one to a directory that is gone |
| remove() waits for a directory that it may not look for, and does not take it for removed | A directory above that is closed for a moment, by POSIX file modes, in a process of its own |
| A directory that is left behind is removed when the suite ends, after all other shutdown functions, also through an uncaught exception | The end of a suite in a process of its own, with a server that holds a file open |

`php tests/run.php` runs every suite of the package.
