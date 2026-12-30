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

/*
 * Suite for Chromium: pages, input, dialogs, events and errors in a real headless browser, the
 * browser's start and end, and what the driver makes of a message that arrives in parts.
 *
 * The suite's error handler throws on every warning, silenced ones included, so every case also
 * shows that Chromium leaves no expected warning to the suite.
 *
 * Usage:
 *   php tests/chromium/run.php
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
 * Wrap a case so that it runs in a page of its own, which it closes again.
 *
 * @param  Chromium  $browser
 * @param  \Closure(string):void  $case  The case; it receives the page session.
 * @return \Closure():void  The case for test().
 */
function inPage(Chromium $browser, \Closure $case): \Closure {
	return static function () use ($browser, $case): void {
		$page = $browser->newPage();
		try {
			$case($page);
		} finally {
			$browser->closePage($page);
		}
	};
}


/**
 * Start the HTTPS server of the suite.
 *
 * @param  string  $dir  Empty directory for its files.
 * @return array{process:resource,port:int,spki:string}
 * @throws \RuntimeException  When it does not listen within 15 seconds, with its output.
 */
function startHttps(string $dir): array {
	$out = $dir . '/out';
	$process = \proc_open([...HttpServer::phpCommand(), __DIR__ . '/https.php', $dir], [0 => ['pipe', 'r'], 1 => ['file', $out, 'a'], 2 => ['redirect', 1]], $pipes);
	\fclose($pipes[0]);
	$deadline = \microtime(true) + 15;

	while (!\is_file($dir . '/ready.json')) {
		if (!\proc_get_status($process)['running'] || \microtime(true) > $deadline) {
			\proc_terminate($process);
			throw new \RuntimeException('The HTTPS server did not start: ' . \file_get_contents($out));
		}
		\usleep(20_000);
	}

	return ['process' => $process] + \json_decode((string)\file_get_contents($dir . '/ready.json'), true, 2, \JSON_THROW_ON_ERROR);
}


/**
 * Make a click on the button of a page run a script instead of sending the form.
 *
 * @param  Chromium  $browser
 * @param  string  $page  Page session.
 * @param  string  $script  JavaScript expression, whose value goes to window.answer.
 * @return void
 */
function onClick(Chromium $browser, string $page, string $script): void {
	$browser->evaluate($page, 'document.querySelector("#send").onclick = event => { event.preventDefault(); window.answer = "none yet"; window.answer = ' . $script . '; }, 0');
}


/**
 * Measure how long an action takes.
 *
 * @param  \Closure():mixed  $action
 * @return float  Seconds.
 */
function seconds(\Closure $action): float {
	$start = \hrtime(true);
	$action();

	return (\hrtime(true) - $start) / 1e9;
}


/**
 * Connect a driver to the suite instead of a browser.
 *
 * A browser decides itself when it sends what. A case that depends on that sends the messages itself,
 * such as one whose deadline passes in the middle of a message.
 *
 * @return array{0:Chromium,1:resource}  The driver, and the end of the connection that a browser would have.
 */
function connectToSuite(): array {
	$listener = \stream_socket_server('tcp://127.0.0.1:0');
	$socket = \stream_socket_client('tcp://' . \stream_socket_get_name($listener, false));
	\stream_set_read_buffer($socket, 0);
	$class = new \ReflectionClass(Chromium::class);
	$driver = $class->newInstanceWithoutConstructor();
	$class->getProperty('socket')->setValue($driver, $socket);

	return [$driver, \stream_socket_accept($listener)];
}


/**
 * Write a WebSocket frame as a browser does, with its length in the shortest of the three forms.
 *
 * @param  string  $payload
 * @param  int  $opcode  1 text, 0 continuation, 9 ping.
 * @param  bool  $final  Whether the message ends with this frame.
 * @return string
 */
function frame(string $payload, int $opcode = 1, bool $final = true): string {
	$length = \strlen($payload);

	return \chr(($final ? 0x80 : 0) | $opcode) . match (true) {
		$length < 126   => \chr($length),
		$length < 65536 => \chr(126) . \pack('n', $length),
		default         => \chr(127) . \pack('J', $length),
	} . $payload;
}


$server = HttpServer::start(writeApp(__DIR__ . '/site.php'));
$site = 'http://127.0.0.1:' . $server->port;
$browserDir = tempDir();
$browser = Chromium::start($browserDir);


// -- 1. Pages ----------------------------------------------------

test('navigate() loads a document, and evaluate() returns the values of its scripts', inPage($browser, function (string $page) use ($browser, $site): void {
	$browser->navigate($page, $site . '/first');

	check($browser->evaluate($page, 'document.title') === 'Page /first', 'Wrong document: ' . \json_encode($browser->evaluate($page, 'document.title')));
	check($browser->evaluate($page, '({a: 1, b: [true, null, "\u00e6"]})') === ['a' => 1, 'b' => [true, null, 'æ']], 'An object did not arrive as an array');
	check($browser->evaluate($page, 'new Promise(resolve => setTimeout(() => resolve("later"), 20))') === 'later', 'A promise was not awaited');
	check($browser->evaluate($page, 'undefined') === null, 'undefined did not arrive as null');
}));

test('awaitNewDocument() waits for the page that a form submission ends on, redirects included', inPage($browser, function (string $page) use ($browser, $site): void {
	$browser->navigate($page, $site . '/form');
	$browser->type($page, '#name', 'Ærø & 1');
	$browser->click($page, '#send');
	$browser->awaitNewDocument($page);

	check($browser->evaluate($page, 'location.pathname + location.search') === '/done?name=%C3%86r%C3%B8%20%26%201', 'Wrong page: ' . \json_encode($browser->evaluate($page, 'location.href')));
}));

test('A page has cookies of its own', inPage($browser, function (string $page) use ($browser, $site): void {
	$browser->navigate($page, $site . '/cookie');
	$browser->navigate($page, $site . '/');
	check($browser->evaluate($page, 'document.querySelector("#cookies").textContent') === 'seen=yes', 'The page lost its cookie');

	$other = $browser->newPage();
	$browser->navigate($other, $site . '/');
	check($browser->evaluate($other, 'document.querySelector("#cookies").textContent') === 'none', 'Another page sent the cookie');
	$browser->closePage($other);
	throws('failed: ', fn() => $browser->evaluate($other, '1'));
}));


// -- 2. Input and events -----------------------------------------

test('type() replaces the text of a field, and click() scrolls to an element and clicks it as a user does', inPage($browser, function (string $page) use ($browser, $site): void {
	$browser->navigate($page, $site . '/');
	$browser->evaluate($page, '(() => { window.seen = {inputs: 0};'
		. 'document.querySelector("#name").addEventListener("input", () => window.seen.inputs++);'
		. 'document.querySelector("#send").addEventListener("click", event => { event.preventDefault();'
		. 'Object.assign(window.seen, {trusted: event.isTrusted, active: navigator.userActivation.isActive, scrolled: scrollY > 0}); }); })()');
	$browser->type($page, '#name', 'new');
	$browser->click($page, '#send');

	check($browser->evaluate($page, 'document.querySelector("#name").value') === 'new', 'The field holds ' . \json_encode($browser->evaluate($page, 'document.querySelector("#name").value')));
	$seen = $browser->evaluate($page, 'window.seen');
	check($seen === ['inputs' => 1, 'trusted' => true, 'active' => true, 'scrolled' => true], 'The page saw ' . \json_encode($seen));
}));

test('Events wait until they are taken, each once and in order', inPage($browser, function (string $page) use ($browser): void {
	$text = static fn(array $event): string => $event['args'][0]['value'];
	$browser->send('Runtime.enable', [], $page);
	$browser->evaluate($page, '["one", "two", "three"].forEach(word => console.log(word))');

	check($text($browser->waitFor('Runtime.consoleAPICalled', $page, 5.0, fn(array $event): bool => $text($event) === 'two')) === 'two', 'waitFor() returned another event');
	check(\array_map($text, $browser->takeEvents('Runtime.consoleAPICalled', $page)) === ['one', 'three'], 'The other events are not left in order');
	check($browser->takeEvents('Runtime.consoleAPICalled', $page) === [], 'An event was returned twice');
}));


// -- 3. Dialogs --------------------------------------------------

test('awaitDialog() returns the dialog that a click opens, and the script goes on with the answer to it', inPage($browser, function (string $page) use ($browser, $site): void {
	$browser->navigate($page, $site . '/');

	// Script, type, message, arguments for answerDialog(), and what the script gets.
	$dialogs = [
		['alert("Saved")', 'alert', 'Saved', [true], null],
		['confirm("Delete it?")', 'confirm', 'Delete it?', [true], true],
		['confirm("Delete it?")', 'confirm', 'Delete it?', [false], false],
		['prompt("Name?", "Ada")', 'prompt', 'Name?', [true], 'Ada'],
		['prompt("Name?", "Ada")', 'prompt', 'Name?', [true, 'Grace'], 'Grace'],
		['prompt("Name?", "Ada")', 'prompt', 'Name?', [true, ''], ''],
		['prompt("Name?", "Ada")', 'prompt', 'Name?', [false], null],
	];

	$took = seconds(function () use ($browser, $page, $dialogs): void {
		foreach ($dialogs as [$script, $type, $message, $answer, $result]) {
			onClick($browser, $page, $script);
			$dialog = $browser->awaitDialog($page, fn() => $browser->click($page, '#send'));
			check($dialog === ['type' => $type, 'message' => $message], $script . ' opened ' . \json_encode($dialog));

			$browser->answerDialog($page, ...$answer);
			$got = $browser->evaluate($page, 'window.answer');
			check($got === $result, $script . ' answered with ' . \json_encode($answer) . ' returned ' . \json_encode($got));
		}
	});
	check($took < 10, "Seven dialogs took {$took} seconds, so a click waited for its deadline");
}));

test('awaitDialog() waits for a dialog that opens later, and passes on every fault but the dialog', inPage($browser, function (string $page) use ($browser, $site): void {
	$click = fn() => $browser->click($page, '#send');
	$accept = fn() => $browser->answerDialog($page, true);
	$browser->navigate($page, $site . '/');

	// The answer to the first dialog opens the second one.
	onClick($browser, $page, 'confirm("Sure?") && (alert("Done"), "yes")');
	check($browser->awaitDialog($page, $click)['message'] === 'Sure?', 'Not the first dialog');
	check($browser->awaitDialog($page, $accept)['message'] === 'Done', 'Not the second dialog');
	$accept();
	check($browser->evaluate($page, 'window.answer') === 'yes', 'The script did not go on');

	// The action has returned long before the dialog opens.
	check($browser->awaitDialog($page, fn() => $browser->evaluate($page, 'setTimeout(() => alert("Later"), 100)'))['message'] === 'Later', 'Not the dialog of the timer');
	$browser->answerDialog($page, true);

	throws('Timed out waiting for a dialog.', fn() => $browser->awaitDialog($page, timeout: 0.1));
	throws('No element matches #missing', fn() => $browser->awaitDialog($page, fn() => $browser->click($page, '#missing')));
	throws('No dialog is showing', fn() => $browser->answerDialog($page, true));

	// A fault of the action itself, although the dialog is open as well.
	onClick($browser, $page, 'confirm("Sure?")');
	throws('A fault of the suite', fn() => $browser->awaitDialog($page, function () use ($click): void {
		throws('confirm: Sure?', $click);

		throw new \RuntimeException('A fault of the suite');
	}));
	check($browser->awaitDialog($page)['message'] === 'Sure?', 'The dialog is gone');
	$browser->answerDialog($page, false);
	check($browser->evaluate($page, 'window.answer') === false, 'The script did not get the answer');
}));

test('A navigation gives the suite the question whether to leave, and the dialog of a page that loads', inPage($browser, function (string $page) use ($browser, $site): void {
	$leave = fn() => $browser->navigate($page, $site . '/alert');
	$path = fn(): string => $browser->evaluate($page, 'location.pathname');

	$took = seconds(function () use ($browser, $leave, $page, $path, $site): void {
		$browser->navigate($page, $site . '/asks');
		$browser->evaluate($page, 'addEventListener("beforeunload", event => event.preventDefault())');
		onClick($browser, $page, '0');
		// The browser asks only about a page that the user has touched.
		$browser->click($page, '#send');

		check($browser->awaitDialog($page, $leave) === ['type' => 'beforeunload', 'message' => ''], 'The browser did not ask');
		$browser->answerDialog($page, false);
		check($path() === '/asks', 'After Stay, the page is ' . $path());

		$browser->awaitDialog($page, $leave);
		$browser->answerDialog($page, true);
		check($browser->awaitDialog($page) === ['type' => 'alert', 'message' => 'Look out'], 'The page that loads opened no dialog');
		$browser->answerDialog($page, true);
		$browser->awaitNewDocument($page);
		check($path() === '/alert', 'After Leave, the page is ' . $path());
	});
	check($took < 10, "It took {$took} seconds, so a navigation waited for its deadline");
}));

test('A dialog that the suite does not expect ends the call that it holds back at once, and the exception names it', inPage($browser, function (string $page) use ($browser, $site): void {
	$click = fn() => $browser->click($page, '#send');
	$browser->navigate($page, $site . '/');
	onClick($browser, $page, 'confirm("Delete it?")');

	$took = seconds(function () use ($browser, $click, $page, $site): void {
		throws('Input.dispatchMouseEvent is held back. The browser has opened a dialog: confirm: Delete it?', $click);
		// Until the dialog is answered, nothing else in the page starts.
		throws('Runtime.evaluate is held back. The browser has opened a dialog: confirm: Delete it?', fn() => $browser->evaluate($page, '1'));
		throws('Page.lifecycleEvent is held back. The browser has opened a dialog: confirm: Delete it?', fn() => $browser->awaitNewDocument($page));

		// Another page goes on.
		$other = $browser->newPage();
		throws('is held back. The browser has opened a dialog: alert: Look out', fn() => $browser->navigate($other, $site . '/alert'));
		$browser->closePage($other);
	});
	check($took < 5, "It took {$took} seconds, so a call waited for its deadline");
}));

test('A page is held back until its dialog is answered, whatever the suite has taken', inPage($browser, function (string $page) use ($browser, $site): void {
	$click = fn() => $browser->click($page, '#send');
	$browser->navigate($page, $site . '/');
	onClick($browser, $page, 'confirm("Delete it?")');

	foreach ([
		'takeEvents()'  => fn() => $browser->takeEvents('Page.javascriptDialogOpening', $page),
		'waitFor()'     => fn() => $browser->waitFor('Page.javascriptDialogOpening', $page),
		'awaitDialog()' => fn() => $browser->awaitDialog($page),
	] as $way => $take) {
		throws('confirm: Delete it?', $click);
		$take();
		throws('Runtime.evaluate is held back. The browser has opened a dialog: confirm: Delete it?', fn() => $browser->evaluate($page, '1'));
		// The dialog is not the one that this click opens.
		throws('is held back. The browser has opened a dialog: confirm: Delete it?', fn() => $browser->awaitDialog($page, $click));
		$browser->answerDialog($page, true);
		check($browser->evaluate($page, 'window.answer') === true, "After {$way} and the answer, the page does not go on");
	}

	// The command that answers goes through, also when the suite has taken nothing, and leaves it the event.
	throws('confirm: Delete it?', $click);
	$browser->send('Page.handleJavaScriptDialog', ['accept' => false], $page);
	check($browser->evaluate($page, 'window.answer') === false, 'The page does not go on after the command');
	$events = $browser->takeEvents('Page.javascriptDialogOpening', $page);
	check(\array_column($events, 'message') === ['Delete it?'], 'The events are ' . \json_encode($events));
}));

test('waitFor() returns an event that has arrived, also while a dialog is open, and waits for no other', function (): void {
	[$driver, $wire] = connectToSuite();
	$send = static function (string $method, array $params) use ($wire): void {
		\fwrite($wire, frame(\json_encode(['method' => $method, 'params' => $params, 'sessionId' => 'page'])));
	};
	// A wait outside the page reads what has arrived for it, and leaves it in the queue.
	$read = static fn() => throws('Timed out waiting for Suite.none.', fn() => $driver->waitFor('Suite.none', null, 0.05));

	$send('Suite.event', ['n' => 1]);
	$send('Page.javascriptDialogOpening', ['type' => 'alert', 'message' => 'Look out']);
	$read();
	check($driver->waitFor('Suite.event', 'page', 5.0) === ['n' => 1], 'The event from before the dialog is gone');
	throws('Suite.event is held back. The browser has opened a dialog: alert: Look out', fn() => $driver->waitFor('Suite.event', 'page', 5.0));

	$send('Page.javascriptDialogClosed', ['result' => true]);
	$read();
	$send('Suite.event', ['n' => 2]);
	check($driver->waitFor('Suite.event', 'page', 5.0) === ['n' => 2], 'The page is held back after the dialog has closed');
	\fclose($wire);
});


// -- 4. Errors ---------------------------------------------------

test('A script error, a missing element, a refused address, an unknown command and an event that never comes throw', inPage($browser, function (string $page) use ($browser, $site): void {
	$gone = HttpServer::start(writeApp(__DIR__ . '/site.php'));
	$gone->stop();

	throws('Error: Thrown in the page', fn() => $browser->evaluate($page, '(() => { throw new Error("Thrown in the page"); })()'));
	throws('Error: Rejected', fn() => $browser->evaluate($page, 'Promise.reject(new Error("Rejected"))'));
	throws('No element matches #missing', fn() => $browser->click($page, '#missing'));
	throws('net::ERR_CONNECTION_REFUSED', fn() => $browser->navigate($page, 'http://127.0.0.1:' . $gone->port . '/'));
	throws('Nope.nope failed: ', fn() => $browser->send('Nope.nope', [], $page));
	throws('Timed out waiting for Page.downloadWillBegin.', fn() => $browser->waitFor('Page.downloadWillBegin', $page, 0.2));

	$browser->navigate($page, $site . '/after');
	check($browser->evaluate($page, 'document.title') === 'Page /after', 'The page no longer works after the errors');
}));

$certificate = 'A certificate error stops a page, except for the key that start() is given';

if (!\extension_loaded('openssl')) {
	skip($certificate, 'needs ext-openssl for a test certificate');
} else {
	test($certificate, function () use ($browser): void {
		$https = startHttps(tempDir());
		try {
			$url = 'https://127.0.0.1:' . $https['port'] . '/';
			$page = $browser->newPage();
			throws('net::ERR_CERT_AUTHORITY_INVALID', fn() => $browser->navigate($page, $url));
			$browser->closePage($page);

			$trusting = Chromium::start(tempDir(), $https['spki']);
			$page = $trusting->newPage();
			$trusting->navigate($page, $url);
			check($trusting->evaluate($page, 'document.title') === 'Secure', 'Wrong document: ' . \json_encode($trusting->evaluate($page, 'document.title')));
			$trusting->close();
		} finally {
			\proc_terminate($https['process']);
			\proc_close($https['process']);
		}
	});
}


// -- 5. Messages in parts ----------------------------------------

test('A deadline that passes within a frame loses nothing, and later commands get their own answers', function (): void {
	[$driver, $wire] = connectToSuite();

	// One frame per form of the length, cut after each byte of its head and within its payload.
	foreach (['7 bits' => 1, '16 bits' => 200, '64 bits' => 66_000] as $form => $size) {
		$word = \str_repeat('x', $size);
		$frame = frame(\json_encode(['method' => 'Suite.event', 'params' => ['word' => $word]]));

		foreach ([...\range(1, 11), \strlen($frame) - 1] as $cut) {
			\fwrite($wire, \substr($frame, 0, $cut));
			throws('Timed out waiting for Suite.event.', fn() => $driver->waitFor('Suite.event', null, 0.01));
			\fwrite($wire, \substr($frame, $cut));
			check($driver->waitFor('Suite.event', null, 5.0) === ['word' => $word], "A length of {$form}, cut after byte {$cut}: The event is another one");
		}
	}

	// The answer to the first command arrives in two parts, the second one after its deadline.
	$late = frame('{"id":1,"result":{"of":"first"}}');
	\fwrite($wire, \substr($late, 0, 20));
	throws('Timed out waiting for Suite.first.', fn() => $driver->send('Suite.first', timeout: 0.05));
	\fwrite($wire, \substr($late, 20) . frame('{"id":2,"result":{"of":"second"}}'));
	$answer = $driver->send('Suite.second', timeout: 5.0);
	check($answer === ['of' => 'second'], 'The second command got ' . \json_encode($answer));
	\fclose($wire);
});

test('A deadline that passes between two fragments loses nothing of the message', function (): void {
	[$driver, $wire] = connectToSuite();
	[$first, $second, $third] = \str_split('{"method":"Suite.event","params":{"word":"whole"}}', 20);

	\fwrite($wire, frame($first, final: false));
	throws('Timed out waiting for Suite.event.', fn() => $driver->waitFor('Suite.event', null, 0.05));
	// A ping may come between two fragments, and is no part of the message.
	\fwrite($wire, frame('ping', 9) . frame($second, 0, false));
	throws('Timed out waiting for Suite.event.', fn() => $driver->waitFor('Suite.event', null, 0.05));
	\fwrite($wire, frame($third, 0) . frame('{"method":"Suite.event","params":{"word":"next"}}'));

	$words = [$driver->waitFor('Suite.event', null, 5.0)['word'], $driver->waitFor('Suite.event', null, 5.0)['word']];
	check($words === ['whole', 'next'], 'The driver read ' . \json_encode($words));
	\fclose($wire);
});


// -- 6. Start and end --------------------------------------------

test('start() passes the flags of the suite on to the browser, after its own', function (): void {
	$flagged = Chromium::start(tempDir(), flags: ['--force-color-profile=srgb', '--enable-automation']);
	// The browser tells its command line only with --enable-automation.
	$arguments = $flagged->send('Browser.getBrowserCommandLine')['arguments'];
	$flagged->close();
	$own = \array_search('--password-store=basic', $arguments, true);
	$added = \array_search('--force-color-profile=srgb', $arguments, true);

	check(\is_int($own) && \is_int($added) && $own < $added, 'The browser was started with ' . \implode(' ', $arguments));
});

test('close() ends the browser, and a second call does nothing', function () use ($browser, $browserDir): void {
	$port = devToolsPort($browserDir);
	check(answers($port), 'The browser does not answer on its DevTools port');

	$browser->close();
	check(!answers($port), 'The browser still answers');
	throws('The browser is closed.', fn() => $browser->newPage());
	$browser->close();
});

test('A browser that is left open closes when its suite ends', function (): void {
	$worker = runPhp(__DIR__ . '/worker.php', [tempDir()]);

	check($worker['exit'] === 0 && \preg_match('/^port=(\d+) answers=yes$/m', $worker['out'], $m) === 1, 'The worker failed: ' . $worker['out']);
	check(!answers((int)$m[1]), 'The browser still answers after the worker ended');
});

$missing = 'Without a browser, start() throws with the places where it looked';

if (\PHP_OS_FAMILY === 'Darwin') {
	skip($missing, 'on macOS, a browser in /Applications cannot be hidden from the case');
} else {
	test($missing, function (): void {
		// Without PATH and the folders of installed programs. Windows needs SystemRoot to run PHP.
		$worker = runPhp(__DIR__ . '/worker.php', [tempDir()], ['PATH' => '', 'SystemRoot' => (string)\getenv('SystemRoot')]);

		check($worker['exit'] === 3 && \str_contains($worker['out'], 'failed: No Chrome, Chromium or Edge found. Searched: '), 'Unexpected: ' . $worker['out']);
		check(\str_contains($worker['out'], \PHP_OS_FAMILY === 'Windows' ? 'chrome.exe on PATH' : 'google-chrome on PATH'), 'The places are missing: ' . $worker['out']);
	});
}

$server->stop();
done();
