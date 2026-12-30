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
use CitOmni\Testing\TempDir;
use CitOmni\Testing\Tests\Support\CheckFailed;

/*
 * Shared bootstrap of the suites, not a suite of its own. A suite installs its CLI guard and
 * its error handler, then requires this file.
 *
 * Notes:
 * - Shared by the suites and their worker processes.
 * - Only TestApp needs other packages, so only its suites start with skipWithout().
 * - The files of a run are in one directory of TempDir, which is made on first use and removed
 *   when the suite ends.
 */


// -- 1. Autoloader -----------------------------------------------

require __DIR__ . '/autoload.php';


// -- 2. Case runner ----------------------------------------------

$passed  = 0;
$failed  = 0;
$skipped = 0;


/**
 * Run one case and report it.
 *
 * Behavior:
 * - A PASS line with the case name on stdout when the case returns.
 * - A FAIL line with the case name and the reason on stderr when a check fails or anything
 *   else is thrown. The suite goes on with the next case either way.
 *
 * @param  string  $name  Case name, shown in the report.
 * @param  \Closure  $case  The case.
 * @return void
 */
function test(string $name, \Closure $case): void {
	global $passed, $failed;

	try {
		$case();
		++$passed;
		\fwrite(\STDOUT, "PASS {$name}\n");
	} catch (CheckFailed $e) {
		++$failed;
		\fwrite(\STDERR, "FAIL {$name} - " . oneLine($e->getMessage()) . "\n");
	} catch (\Throwable $e) {
		++$failed;
		\fwrite(\STDERR, "FAIL {$name} - " . oneLine($e::class . ': ' . $e->getMessage() . ' at ' . \basename($e->getFile()) . ':' . $e->getLine()) . "\n");
	}
}


/**
 * Report a check that did not run.
 *
 * @param  string  $name  Case name.
 * @param  string  $reason  Why it did not run, with what enables it when anything does.
 * @return void
 */
function skip(string $name, string $reason): void {
	global $skipped;

	++$skipped;
	\fwrite(\STDOUT, "SKIP {$name}: {$reason}\n");
}


/**
 * Print the totals and end the suite.
 *
 * Behavior:
 * - Exit code 0 when no case failed, 1 otherwise.
 *
 * @return never
 */
function done(): never {
	global $passed, $failed, $skipped;

	\fwrite(\STDOUT, "{$passed} passed, {$failed} failed" . ($skipped > 0 ? ", {$skipped} skipped" : '') . "\n");
	exit($failed === 0 ? 0 : 1);
}


/**
 * End the suite as skipped unless every package it loads is in CITOMNI_TEST_VENDOR.
 *
 * Behavior:
 * - Returns when CITOMNI_TEST_VENDOR holds every package as <vendor>/<name>.
 * - Otherwise reports one SKIP that names the missing packages and says why, prints the
 *   totals and exits 0.
 *
 * @param  string  ...$names  Composer names, such as citomni/kernel.
 * @return void
 */
function skipWithout(string ...$names): void {
	// getenv() returns false when the variable is unset; the cast makes that ''.
	$vendor = (string)\getenv('CITOMNI_TEST_VENDOR');
	$missing = \array_filter($names, static fn(string $name): bool => $vendor === '' || !\is_file($vendor . '/' . $name . '/composer.json'));

	if ($missing === []) {
		return;
	}

	$reason = $vendor === ''
		? "set CITOMNI_TEST_VENDOR to a directory that holds the packages as <vendor>/<name>, such as an app's vendor/."
		: 'not found in ' . $vendor . '.';
	// The main script is the suite.
	$script = \get_included_files()[0];

	skip(\basename(\dirname($script)) . '/' . \basename($script), 'Needs ' . \implode(', ', $missing) . '; ' . $reason);
	done();
}


/**
 * Fail the current case unless the condition holds.
 *
 * @param  bool  $condition  Condition that must hold.
 * @param  string  $message  Reason reported when it does not.
 * @return void
 * @throws \CitOmni\Testing\Tests\Support\CheckFailed  When the condition is false.
 */
function check(bool $condition, string $message): void {
	if (!$condition) {
		throw new CheckFailed($message);
	}
}


/**
 * Fail the current case unless the action throws a \RuntimeException with the given text.
 *
 * @param  string  $text  Text that the message must hold.
 * @param  \Closure  $action  Code that must throw.
 * @return string  The whole message, for further checks.
 * @throws \CitOmni\Testing\Tests\Support\CheckFailed  When nothing or something else is thrown.
 */
function throws(string $text, \Closure $action): string {
	try {
		$action();
	} catch (CheckFailed $e) {
		throw $e;
	} catch (\Throwable $e) {
		check($e::class === \RuntimeException::class && \str_contains($e->getMessage(), $text), "Expected a RuntimeException with '{$text}', got " . $e::class . ': ' . $e->getMessage());

		return $e->getMessage();
	}

	throw new CheckFailed("Expected a RuntimeException with '{$text}', nothing was thrown");
}


/**
 * Collapse a multi-line message to one line.
 *
 * @param  string  $text
 * @return string
 */
function oneLine(string $text): string {
	return \trim((string)\preg_replace('/\s*\R\s*/', ' | ', $text));
}


// -- 3. Files and processes --------------------------------------

/**
 * Create an empty directory in the directory of the run.
 *
 * @return string  Absolute path.
 */
function tempDir(): string {
	static $run = null;
	static $count = 0;

	$run ??= TempDir::create('testing_' . \strtr(\basename(\dirname(\get_included_files()[0])), '-', '_'));
	$dir = $run . '/' . ++$count;
	\mkdir($dir);

	return $dir;
}


/**
 * Make a link to a directory in the way that needs no rights on the operating system.
 *
 * @param  string  $target
 * @param  string  $link
 * @return void
 */
function linkTo(string $target, string $link): void {
	if (\PHP_OS_FAMILY !== 'Windows') {
		\symlink($target, $link);

		return;
	}

	// A junction. PHP makes none itself.
	\exec('mklink /J ' . \escapeshellarg(\strtr($link, '/', '\\')) . ' ' . \escapeshellarg(\strtr($target, '/', '\\')));
	\clearstatcache(true);
}


/**
 * Run a PHP script to its end, on the PHP binary of the suite, and on its php.ini unless another is given.
 *
 * @param  string  $script  Absolute path.
 * @param  list<string>  $args
 * @param  array<string,string>|null  $env  Whole environment of the script, or null for that of the suite.
 * @param  array<string,string>  $ini  INI settings of the script, over those of php.ini.
 * @param  string|null  $iniFile  Absolute path of a php.ini that takes the place of what the suite runs on, also when that is none.
 * @return array{exit:int,out:string}  Exit code, and what the script wrote to stdout and stderr.
 */
function runPhp(string $script, array $args, ?array $env = null, array $ini = [], ?string $iniFile = null): array {
	// A file instead of a pipe, so a script that writes much cannot block on a full pipe. One
	// handle for both outputs, because on Windows two would overwrite each other.
	$out = tempDir() . '/out';
	// Not -c after the command of the suite: Its -n would still keep PHP from the additional ini files.
	$command = $iniFile === null ? HttpServer::phpCommand() : [\PHP_BINARY, '-c', $iniFile];

	foreach ($ini as $name => $value) {
		\array_push($command, '-d', $name . '=' . $value);
	}

	$process = \proc_open([...$command, $script, ...$args], [0 => ['pipe', 'r'], 1 => ['file', $out, 'a'], 2 => ['redirect', 1]], $pipes, null, $env);
	\fclose($pipes[0]);
	$exit = \proc_close($process);

	return ['exit' => $exit, 'out' => (string)\file_get_contents($out)];
}


/**
 * Tell whether something accepts connections on a port of 127.0.0.1.
 *
 * @param  int  $port
 * @return bool
 */
function answers(int $port): bool {
	\set_error_handler(static fn(): bool => true);
	$socket = \stream_socket_client('tcp://127.0.0.1:' . $port, timeout: 1.0);
	\restore_error_handler();

	if ($socket === false) {
		return false;
	}
	\fclose($socket);

	return true;
}


/**
 * Write an app whose front controller is a copy of the given script.
 *
 * @param  string  $script  Absolute path of the front controller.
 * @return string  App root.
 */
function writeApp(string $script): string {
	$dir = tempDir();
	\mkdir($dir . '/public');
	\copy($script, $dir . '/public/index.php');

	return $dir;
}


/**
 * Read the DevTools port of the browser that Chromium::start() started.
 *
 * @param  string  $dir  Directory that start() was given.
 * @return int
 */
function devToolsPort(string $dir): int {
	// A browser reports its port in its output, or else in a file of its profile.
	if (\preg_match('~ws://127\.0\.0\.1:(\d+)/~', (string)\file_get_contents($dir . '/browser.log'), $m) === 1) {
		return (int)$m[1];
	}

	return (int)\file_get_contents($dir . '/profile/DevToolsActivePort');
}
