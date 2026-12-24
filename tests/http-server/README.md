# HttpServer suite

Isolated checks for `\CitOmni\Testing\HttpServer`: PHP's built-in web server on a small app, driven with real requests. It needs nothing but PHP.

## Run

```
php tests/http-server/run.php
```

Expected result:

```
10 passed, 0 failed
```

`PASS` lines go to stdout, `FAIL` lines to stderr. The last line holds the totals, and the exit code is 1 when a check fails.

## How it works

| File | Role |
|---|---|
| `run.php` | The suite. |
| `site.php` | Front controller of the app that is served. Reports the request as JSON. |
| `worker.php` | A process that starts a server and ends without stopping it. |

The error handler of the suite throws on every warning, also on one that `@` silences. A server takes a moment to answer, so its start always meets refused connections: `HttpServer` must not leave their warnings to the suite, or every case fails.

## Checks

| Check | Covers |
|---|---|
| Every path reaches public/index.php with its method, headers and body | The router, the request line, headers, `Content-Length` |
| Host is the address of the server, unless the request names another | The default header |
| A response has its status, header names in lowercase and repeated headers joined | The shape of the response |
| A chunked body is decoded | `Transfer-Encoding: chunked` |
| The server runs on the PHP binary and php.ini of the suite, with the INI settings of the caller | `phpCommand()` and the second argument of `start()` |
| The log holds what the server writes to stdout and stderr, in order | `server.log`; on Windows, two handles on the file would overwrite each other |
| Two servers run side by side, each with its own app | Free ports |
| stop() ends the server, and a second call does nothing | The port no longer answers; a request throws |
| A server that is left running stops when its suite ends, also through an uncaught exception | The shutdown function, in a process of its own |
| A server that does not start throws with its output | An app without `public/` |

`php tests/run.php` runs every suite of the package.
