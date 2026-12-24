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
 * Suite for Chromium: pages, input, events and errors in a real headless browser, and the
 * browser's start and end.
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
	$process = \proc_open([...HttpServer::phpCommand(), __DIR__ . '/https.php', $dir], [0 => ['pipe', 'r'], 1 => ['file', $out, 'a'], 2 => ['file', $out, 'a']], $pipes);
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


// -- 3. Errors ---------------------------------------------------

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


// -- 4. Start and end --------------------------------------------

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
