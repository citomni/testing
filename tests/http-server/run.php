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

use CitOmni\Testing\HttpServer;

/*
 * Isolated suite for HttpServer: PHP's built-in web server on a small app, the requests that
 * reach it, and its start and stop.
 *
 * The suite's error handler throws on every warning, silenced ones included, so every case also
 * shows that HttpServer leaves no expected warning to the suite.
 *
 * Usage:
 *   php tests/http-server/run.php
 */

if (\PHP_SAPI !== 'cli') {
	throw new \RuntimeException('CLI only.');
}

\set_error_handler(static function (int $errno, string $errstr, string $errfile, int $errline): bool {
	throw new \ErrorException($errstr, 0, $errno, $errfile, $errline);
});

require \dirname(__DIR__) . '/bootstrap.php';


/**
 * Send a request to the reporting app and decode its report.
 *
 * @param  HttpServer  $server
 * @param  string  $method
 * @param  string  $path  Path and query.
 * @param  array<string,string>  $headers
 * @param  string  $body
 * @return array<string,mixed>  Report of site.php.
 */
function report(HttpServer $server, string $method, string $path, array $headers = [], string $body = ''): array {
	return \json_decode($server->request($method, $path, $headers, $body)['body'], true, 4, \JSON_THROW_ON_ERROR);
}


$appDir = writeApp(__DIR__ . '/site.php');
$server = HttpServer::start($appDir, ['memory_limit' => '77M']);


// -- 1. Requests -------------------------------------------------

test('Every path reaches public/index.php with its method, headers and body', function () use ($server): void {
	$report = report($server, 'POST', '/any/path.html?a=1&b=%20', ['X-Test' => 'value'], "one\r\ntwo");

	check($report['method'] === 'POST' && $report['uri'] === '/any/path.html?a=1&b=%20', 'Wrong request: ' . \json_encode($report));
	check($report['test'] === 'value', 'Wrong header: ' . \json_encode($report['test']));
	check($report['body'] === "one\r\ntwo", 'Wrong body: ' . \json_encode($report['body']));
});

test('Host is the address of the server, unless the request names another', function () use ($server): void {
	check(report($server, 'GET', '/')['host'] === '127.0.0.1:' . $server->port, 'Wrong default Host');
	check(report($server, 'GET', '/', ['Host' => 'www.example.com'])['host'] === 'www.example.com', 'The given Host was not sent');
});

test('A response has its status, header names in lowercase and repeated headers joined', function () use ($server): void {
	$response = $server->request('GET', '/headers');

	check($response['status'] === 202, 'Wrong status: ' . $response['status']);
	check(($response['headers']['x-twice'] ?? null) === 'one, two', 'Wrong headers: ' . \json_encode($response['headers']));
});

test('A chunked body is decoded', function () use ($server): void {
	check($server->request('GET', '/chunked')['body'] === 'Hello chunked world', 'Wrong body: ' . \json_encode($server->request('GET', '/chunked')['body']));
});


// -- 2. Processes ------------------------------------------------

test('The server runs on the PHP binary and php.ini of the suite, with the INI settings of the caller', function () use ($server): void {
	$report = report($server, 'GET', '/');
	// PHP resolves links in a path that it gets through -c, but not in the one that it finds itself.
	$ini = \php_ini_loaded_file() === false ? false : \realpath(\php_ini_loaded_file());

	check($report['version'] === \PHP_VERSION, 'Another PHP version: ' . $report['version']);
	check($report['ini'] === $ini, 'Another php.ini: ' . \json_encode($report['ini']));
	check($report['memory'] === '77M', 'memory_limit is ' . $report['memory']);
});

test('The log holds what the server writes to stdout and stderr, in order', function () use ($server, $appDir): void {
	$server->request('GET', '/log');
	$log = (string)\file_get_contents($appDir . '/server.log');

	// The first line of the server is on stderr, so output that starts over from the top overwrites it.
	check(\preg_match('/Development Server .* started\R.*^A line on stdout\R.*^A line on stderr\R/ms', $log) === 1, 'The log holds: ' . $log);
});

test('Two servers run side by side, each with its own app', function () use ($server, $appDir): void {
	$otherDir = writeApp(__DIR__ . '/site.php');
	$other = HttpServer::start($otherDir);

	check(report($other, 'GET', '/')['app'] === \basename($otherDir), 'The second server serves another app');
	check(report($server, 'GET', '/')['app'] === \basename($appDir), 'The first server serves another app');
	$other->stop();
});

test('stop() ends the server, and a second call does nothing', function (): void {
	$server = HttpServer::start(writeApp(__DIR__ . '/site.php'));
	check(answers($server->port), 'The server does not answer');

	$server->stop();
	check(!answers($server->port), 'The server still answers');
	throws('No HTTP response.', fn() => $server->request('GET', '/'));
	$server->stop();
});

test('A server that is left running stops when its suite ends, also through an uncaught exception', function (): void {
	foreach (['return' => 0, 'throw' => 255] as $end => $exit) {
		$worker = runPhp(__DIR__ . '/worker.php', [writeApp(__DIR__ . '/site.php'), $end]);

		check($worker['exit'] === $exit && \preg_match('/^port=(\d+) answers=yes$/m', $worker['out'], $m) === 1, "The worker failed ({$end}): " . $worker['out']);
		check(!answers((int)$m[1]), "The server still answers after the worker ended ({$end})");
	}
});

test('A server that does not start throws with its output', function (): void {
	// No public/ to serve.
	$message = throws("PHP's built-in web server did not start in three attempts.", fn() => HttpServer::start(tempDir()));

	check(\str_contains($message, 'does not exist'), 'The output of the server is missing: ' . $message);
});

$server->stop();
done();
