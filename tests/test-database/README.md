# TestDatabase suite

Checks for `\CitOmni\Testing\TestDatabase` on a real MySQL or MariaDB server. The suite needs the server at 127.0.0.1:3306 and the user `citomni_test`, which [The user of the test databases](../../README.md#the-user-of-the-test-databases) describes, and fails without them.

## Run

```
php tests/test-database/database.php
```

Expected result:

```
7 passed, 0 failed
```

`PASS` lines go to stdout, `FAIL` lines to stderr. The last line holds the totals, and the exit code is 1 when a check fails.

The suite creates and drops databases whose names start with `citomni_test_testing_` and `citomni_test_x`. If a run is interrupted, drop what is left of them. It reads the codes of the server and not its texts, so the server can be set to any language.

## How it works

| File | Role |
|---|---|
| `database.php` | The suite. |
| `worker.php` | A process that creates a database and ends without dropping it, or prints the code of a server that refuses it. |

## Checks

| Check | Covers |
|---|---|
| create() makes an empty utf8mb4 database of its own and selects it | The name, the character set and collation, the charset of the connection |
| create() takes only a name that fits | Characters that a name cannot have, and the 64 characters that a server allows |
| import() runs every statement of a script, whatever it returns, and throws at the first that fails | Several statements, a result that nobody reads, an error in the middle |
| connect() opens a second connection, and says which database is missing | Two sessions on one database, the code of the server and the message |
| drop() drops the database and no other, and a second call does nothing | Two databases at once |
| A database that is left behind is dropped when the suite ends, also through an uncaught exception | The shutdown function, in a process of its own |
| A server that refuses the user is named with the user, and the password is not | The code and the message of a server that answers, with a wrong password in a process of its own |

`php tests/run.php` runs every suite of the package.
