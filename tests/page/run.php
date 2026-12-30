<?php
declare(strict_types=1);
/*
 * This file is part of the CitOmni framework.
 * Low overhead, high performance, ready for anything.
 *
 * For more information, visit https://github.com/citomni
 *
 * Copyright (c) 2012-present Lars Grove Mortensen
 * SPDX-License-Identifier: MIT
 *
 * For full copyright, trademark, and license information,
 * please see the LICENSE file distributed with this source code.
 */

namespace CitOmni\Testing\Tests;

use CitOmni\Testing\Chromium;
use CitOmni\Testing\HttpServer;
use CitOmni\Testing\Page;

/*
 * Suite for Page: What a user can do in a page, and what the page says about it, in a real
 * headless browser.
 *
 * The suite's error handler throws on every warning, silenced ones included, so every case also
 * shows that Page leaves no expected warning to the suite.
 *
 * Usage:
 *   php tests/page/run.php
 *
 * Notes:
 * - Needs Chrome, Chromium or Edge, and fails without one. The README of the package says where
 *   Chromium looks.
 */

if (\PHP_SAPI !== 'cli') {
	throw new \RuntimeException('CLI only.');
}

\set_error_handler(static function (int $errno, string $errstr, string $errfile, int $errline): bool {
	throw new \ErrorException($errstr, 0, $errno, $errfile, $errline);
});

require \dirname(__DIR__) . '/bootstrap.php';


/**
 * Fail the current case unless two values are identical.
 *
 * @param  mixed  $expected
 * @param  mixed  $actual
 * @param  string  $what  What was compared, for the report.
 * @return void
 * @throws \CitOmni\Testing\Tests\Support\CheckFailed  When the values differ.
 */
function same(mixed $expected, mixed $actual, string $what): void {
	check($actual === $expected, $what . ': Expected ' . \json_encode($expected) . ', got ' . \json_encode($actual));
}


/**
 * Take what has happened to a page, and leave out how the mouse has moved.
 *
 * @param  Page  $page
 * @return list<array{0:string,1:string,2:int|string,3:bool}>  Event, id of the element, the number of the click, the key or the value, and whether a user did it.
 */
function seen(Page $page): array {
	return $page->js('const seen = window.seen.filter((event) => event[0] !== "mousemove"); window.seen = []; return seen;');
}


$server = HttpServer::start(writeApp(__DIR__ . '/site.php'));
$browser = Chromium::start(tempDir());

// Makes a case for test() that gets a page of its own. The arguments after the case are those of
// Page after its first two.
$inPage = static fn(\Closure $case, mixed ...$settings): \Closure => static function () use ($browser, $server, $case, $settings): void {
	$page = new Page($browser, $server->origin, ...$settings);

	try {
		$case($page);
	} finally {
		$page->close();
	}
};


// -- 1. What the page says ---------------------------------------

test('js() passes values both ways, waits for a promise, and has the helpers in dom', $inPage(function (Page $page): void {
	$page->goto('/items?a=1');

	same(['a' => [1, 'æ', null], 'b' => 'two'], $page->js('return new Promise((resolve) => { setTimeout(() => { resolve({ a: args[0], b: args[1] }); }, 20); });', [1, 'æ', null], 'two'), 'Values');
	same([null, '/items?a=1'], [$page->js('window.kept = 1;'), $page->address()], 'No value, and the address');
	same(['Items of today', 3, true, false, false], $page->js('return [dom.text("h1"), dom.all(".note").length, dom.shown("h1"), dom.shown("#hidden"), dom.shown(dom.all(".note")[1])];'), 'Helpers');
	$page->js('dom.set("#name", "set");');
	same([['input', 'name', 'set', false]], seen($page), 'Events of set()');
}));

test('An element that is not there is named together with what the page shows', $inPage(function (Page $page): void {
	$page->goto('/items?a=1');
	$message = throws('No element matches #none on /items?a=1: Items of today', fn() => $page->js('return dom.one("#none");'));

	check(\str_contains($message, 'Third') && !\str_contains($message, 'Second'), 'Not the text that the page shows: ' . $message);
	throws('No element matches #none', fn() => $page->click('#none'));
	throws('No element matches #none', fn() => $page->nodes('#none'));
}));

test('texts() returns what the page shows, and no hidden element', $inPage(function (Page $page): void {
	$page->goto('/items');

	same(['First', 'Third'], $page->texts('.note'), 'Texts');
	same([], $page->texts('.none'), 'No match');
}));

test('problems() takes the scripts that failed and the dialogs that opened, each once', $inPage(function (Page $page): void {
	$page->goto('/items');
	same([], $page->problems(), 'A page without problems');
	$page->goto('/throw');
	same([['Error: Broken on purpose.'], []], [$page->problems(), $page->problems()], 'A script that failed');
	$page->goto('/alert');
	$page->settle();
	same([['The browser has opened a dialog: alert: Look out'], []], [$page->problems(), $page->problems()], 'A dialog');
}));

test('until() waits for a state', $inPage(function (Page $page): void {
	$page->goto('/items');
	$page->js('setTimeout(() => { document.title = "Ready"; }, 60);');
	$page->until('document.title === "Ready" && dom.shown("h1")', 'the title');

	same('Ready', $page->js('return document.title;'), 'Title');
}));


// -- 2. Mouse, touch, keyboard and fields ------------------------

test('click() clicks an element far down as a user does, and returns the place for the next click of a row', $inPage(function (Page $page): void {
	$page->goto('/items');
	$place = $page->click('#low');
	$page->clickAt(...$place, count: 2);
	$page->clickAt(1, 1);

	same([['click', 'low', 1, true], ['click', 'low', 2, true], ['dblclick', 'low', 2, true], ['click', '', 1, true]], seen($page), 'Clicks');
	throws('Hidden: #hidden', fn() => $page->click('#hidden'));
}));

test('click() waits until a click hits the element, and says what it hits instead', $inPage(function (Page $page): void {
	$page->goto('/items');
	$page->js('const cover = document.createElement("div"); cover.id = "cover"; cover.style = "position: fixed; inset: 0"; document.body.append(cover); setTimeout(() => cover.remove(), 300);');
	$page->click('#low');
	$page->js('dom.one("#low").outerHTML = "<label><input id=\\"low\\" type=\\"checkbox\\" style=\\"position: absolute; z-index: -1\\">Low</label>"; document.body.style = "position: relative; z-index: 0";');
	$page->click('#low');

	same([['click', 'low', 1, true]], \array_slice(seen($page), 0, 1), 'Clicks');
	$page->js('const cover = document.createElement("div"); cover.id = "cover"; cover.style = "position: fixed; inset: 0"; document.body.append(cover);');
	throws('Waited 5 seconds in vain for a click on #low to hit it. It hits this: <div id="cover"', fn() => $page->click('#low'));
}));

test('doubleClick() clicks twice in the same place, whatever the first click puts there', $inPage(function (Page $page): void {
	$page->goto('/items');
	$page->js('dom.one("#link").addEventListener("click", (event) => { event.preventDefault(); event.target.hidden = true; });');
	$page->doubleClick('#link');
	$seen = seen($page);

	same([['click', 'link', 1, true], 2], [$seen[0], $seen[1][2]], 'Clicks');
	check($seen[1][1] !== 'link', 'The second click hit the link that was gone');
}));

test('pointAt() moves the mouse and clicks nothing', $inPage(function (Page $page): void {
	$page->goto('/items');
	$place = $page->js('const box = dom.one("#link").getBoundingClientRect(); return [box.left + 2, box.top + 2];');
	$page->pointAt(...$place);

	same([true, []], [$page->js('return dom.one("#link").matches(":hover");'), seen($page)], 'Hovered, and what happened');
}));

test('tap() touches an element of a page with a touch screen', $inPage(function (Page $page): void {
	$page->goto('/items');
	$page->tap('#low');

	same([['touchend', 'low', 0, true], ['click', 'low', 1, true]], seen($page), 'Events');
}, touch: true));

test('type() replaces the text of a field, and an empty text clears it', $inPage(function (Page $page): void {
	$page->goto('/items');
	$page->type('#name', 'Ærø');
	same([['input', 'name', 'Ærø', true]], seen($page), 'A text');
	$page->type('#name', '');
	same([['keydown', 'name', 'Delete', true], ['input', 'name', '', true]], seen($page), 'An empty text');
}));

test('press() presses a key with its modifiers, and a letter with Control types nothing', $inPage(function (Page $page): void {
	$page->goto('/items');
	$page->type('#name', 'x');
	seen($page);
	$page->press('Control+s');
	$page->press('s');
	same([['keydown', 'name', 'Control+s', true], ['keydown', 'name', 's', true], ['keypress', 'name', 's', true], ['input', 'name', 'xs', true]], seen($page), 'A letter');
	$page->press('Tab');
	same('color', $page->js('return document.activeElement.id;'), 'After Tab');
	$page->press('Shift+Tab');
	same('name', $page->js('return document.activeElement.id;'), 'After Shift+Tab');
	$page->press('Enter');
	$page->arrive();
	same('/found?name=xs&color=red', $page->address(), 'After Enter');
}));

test('choose() chooses an option, and refuses one that is not there', $inPage(function (Page $page): void {
	$page->goto('/items');
	$page->choose('#color', 'blue');

	same([['change', 'color', 'blue', false]], seen($page), 'Events');
	throws('No option green in #color', fn() => $page->choose('#color', 'green'));
}));

test('attach() chooses files in place of those that a field has', $inPage(function (Page $page): void {
	$directory = tempDir();
	\file_put_contents($directory . '/one.txt', 'one');
	\file_put_contents($directory . '/two.txt', 'two');
	$page->goto('/items');
	$names = static fn(): array => $page->js('return Array.from(dom.one("#files").files).map((file) => file.name);');
	$page->attach('#files', $directory . '/one.txt', $directory . '/two.txt');
	same(['one.txt', 'two.txt'], $names(), 'Two files');
	$page->attach('#files', $directory . '/two.txt');
	same(['two.txt'], $names(), 'One file');
}));


// -- 3. Going somewhere ------------------------------------------

test('arrive() waits for the page that a click leads to', $inPage(function (Page $page): void {
	$page->goto('/items');
	$page->click('#link');
	$page->arrive();
	same('/other?a=1', $page->address(), 'After the click');
}));

test('travel() goes back and forward to pages that the browser has kept, and says so', $inPage(function (Page $page): void {
	$page->goto('/items');
	$page->js('window.kept = true;');
	$page->goto('/other?a=1');
	same([true, '/items', true], [$page->travel(-1), $page->address(), $page->js('return window.kept ?? false;')], 'Back');
	same([true, '/other?a=1'], [$page->travel(1), $page->address()], 'Forward');
}));

test('travel() goes back and forward to pages that the browser loads again, and says so', $inPage(function (Page $page): void {
	$page->goto('/unload');
	$page->goto('/unload?2');
	same([false, '/unload'], [$page->travel(-1), $page->address()], 'Back');
	same([false, '/unload?2'], [$page->travel(1), $page->address()], 'Forward');
}));

test('reload() loads the page again', $inPage(function (Page $page): void {
	$page->goto('/items');
	$page->js('window.kept = true;');
	$page->reload();

	same([false, '/items'], [$page->js('return window.kept ?? false;'), $page->address()], 'After the reload');
}));

test('The question whether to leave a page is answered, and it is a fault when the browser does not ask', $inPage(function (Page $page): void {
	$page->goto('/ask');
	$page->clickAndAnswer('#link', false);
	same('/ask', $page->address(), 'After no');
	$page->clickAndAnswer('#link', true);
	same('/other?a=1', $page->address(), 'After yes');
	$page->goto('/ask');
	$page->click('h1');
	$page->gotoAndLeave('/items');
	same([[], '/items'], [$page->problems(), $page->address()], 'After gotoAndLeave()');
	throws('The browser did not ask before it left the page.', fn() => $page->clickAndAnswer('#link', true));
	throws('No element matches #none', fn() => $page->clickAndAnswer('#none', true));
	$page->js('dom.one("#low").onclick = () => { confirm("Sure?"); };');
	throws('The browser did not ask before it left the page. It has opened another dialog: confirm: Sure?', fn() => $page->clickAndAnswer('#low', true));
}));


// -- 4. Dialogs of the browser -----------------------------------

test('awaitDialog() returns the dialog that a click, a key or a page opens, and answerDialog() answers it', $inPage(function (Page $page): void {
	$page->goto('/items');
	$page->js('dom.one("#low").onclick = () => { window.answer = prompt("Name?", "Ada"); };');
	$answer = static fn(): mixed => $page->js('return window.answer;');

	same(['type' => 'prompt', 'message' => 'Name?'], $page->awaitDialog(fn() => $page->click('#low')), 'Dialog of a click');
	$page->answerDialog(true, 'Grace');
	same('Grace', $answer(), 'Answer with a text');
	$page->awaitDialog(fn() => $page->press('Enter'));
	$page->answerDialog(true);
	same('Ada', $answer(), 'Answer without a text, after a key');
	same(['type' => 'alert', 'message' => 'Look out'], $page->awaitDialog(fn() => $page->goto('/alert')), 'Dialog of a page');
	$page->answerDialog(true);
	same([[], '/alert'], [$page->problems(), $page->address()], 'Problems and address afterwards');
}));

test('A dialog that the suite does not expect holds the page back until it is answered, also after problems() has named it', $inPage(function (Page $page): void {
	$page->goto('/items');
	$page->js('dom.one("#low").onclick = () => { confirm("Sure?"); };');

	throws('is held back. The browser has opened a dialog: confirm: Sure?', fn() => $page->click('#low'));
	same([['The browser has opened a dialog: confirm: Sure?'], []], [$page->problems(), $page->problems()], 'Problems');
	throws('is held back. The browser has opened a dialog: confirm: Sure?', fn() => $page->address());
	same(['type' => 'confirm', 'message' => 'Sure?'], $page->awaitDialog(), 'Dialog');
	$page->answerDialog(false);
	same('/items', $page->address(), 'Address');
}));


// -- 5. Settings -------------------------------------------------

test('A page has the viewport and the preferences that it is given, and both can change', $inPage(function (Page $page): void {
	$page->goto('/items');
	$state = static fn(): array => $page->js('return [innerWidth, innerHeight, matchMedia("(prefers-color-scheme: dark)").matches, matchMedia("(prefers-reduced-motion: reduce)").matches];');
	same([500, 400, true, true], $state(), 'At first');
	$page->resize(700, 600);
	$page->media('light', 'no-preference');
	same([700, 600, false, false], $state(), 'Afterwards');
}, width: 500, height: 400, scheme: 'dark', motion: 'reduce'));

test('Without scripts, those of the page do not run, and js() does', $inPage(function (Page $page): void {
	$page->goto('/items');

	same([true, 'Items of today'], [$page->js('return window.ran === undefined;'), $page->js('return dom.text("h1");')], 'The page');
}, scripts: false));

test('Without native dialogs, a page has no showModal(), and shows a dialog that is closed', $inPage(function (Page $page) use ($browser, $server): void {
	$state = static fn(Page $page): array => $page->js('return [typeof dom.one("#dialog").showModal, dom.shown("#dialog")];');
	$page->goto('/items');
	same(['undefined', true], $state($page), 'Without');

	$other = new Page($browser, $server->origin);
	$other->goto('/items');
	same(['function', false], $state($other), 'With');
	$other->close();
}, dialogs: false));

done();
