# Page suite

Checks for `\CitOmni\Testing\Page` in a real headless browser. The suite needs Chrome, Chromium or Edge and fails without one; the [README](../../README.md#where-it-looks-for-a-browser) of the package lists the places where the browser is looked for.

## Run

```
php tests/page/run.php
```

Expected result:

```
24 passed, 0 failed
```

`PASS` lines go to stdout, `FAIL` lines to stderr. The last line holds the totals, and the exit code is 1 when a check fails.

## How it works

| File | Role |
|---|---|
| `run.php` | The suite. The cases share one browser, each in a page of its own. |
| `site.php` | Front controller of the site that the pages belong to, served with `HttpServer`. Its pages keep what happens to them, so a case can tell a real event from one that a script made. |

The error handler of the suite throws on every warning, also on one that `@` silences, so a warning that `Page` expects and leaves to the suite fails a case.

## Checks

| Check | Covers |
|---|---|
| js() passes values both ways, waits for a promise, and has the helpers in dom | `js()`, `address()` and `src/Page.js` |
| An element that is not there is named together with what the page shows | The message, without hidden text |
| texts() returns what the page shows, and no hidden element | `texts()` |
| problems() takes the scripts that failed and the dialogs that opened, each once | `problems()` while a dialog holds the page back |
| until() waits for a state | `until()` |
| click() clicks an element far down as a user does, and returns the place for the next click of a row | Trusted events, `clickAt()` with the number of a click, a hidden element |
| click() waits until a click hits the element, and says what it hits instead | An element under another one for a while and for good, and a field under its label |
| doubleClick() clicks twice in the same place, whatever the first click puts there | An element that goes after the first click |
| pointAt() moves the mouse and clicks nothing | `:hover` |
| tap() touches an element of a page with a touch screen | The setting `touch` |
| type() replaces the text of a field, and an empty text clears it | `input` events, the Delete key |
| press() presses a key with its modifiers, and a letter with Control types nothing | Control, Shift+Tab, and Enter that sends a form |
| choose() chooses an option, and refuses one that is not there | `choose()` |
| attach() chooses files in place of those that a field has | `attach()` with one and several files |
| arrive() waits for the page that a click leads to | `arrive()` |
| travel() goes back and forward to pages that the browser has kept, and says so | The back/forward cache, which `chrome-headless-shell` does not have |
| travel() goes back and forward to pages that the browser loads again, and says so | Pages that the browser cannot keep |
| reload() loads the page again | `reload()` |
| The question whether to leave a page is answered, and it is a fault when the browser does not ask | `clickAndAnswer()` with both answers, `gotoAndLeave()`, another dialog instead of the question, and an element that is not there |
| awaitDialog() returns the dialog that a click, a key or a page opens, and answerDialog() answers it | `prompt()` with and without a text, and `alert()` |
| A dialog that the suite does not expect holds the page back until it is answered, also after problems() has named it | The call that opens the dialog, a later one, and `awaitDialog()` afterwards |
| A page has the viewport and the preferences that it is given, and both can change | `resize()`, `media()` and their settings |
| Without scripts, those of the page do not run, and js() does | The setting `scripts` |
| Without native dialogs, a page has no showModal(), and shows a dialog that is closed | The setting `dialogs` |

`php tests/run.php` runs every suite of the package.
