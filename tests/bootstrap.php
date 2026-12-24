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
use CitOmni\Testing\Tests\Support\CheckFailed;

/*
 * Shared bootstrap of the suites, not a suite of its own. A suite installs its CLI guard and
 * its error handler, then requires this file.
 *
 * Notes:
 * - Shared by the suites and their worker processes.
 * - The tools need nothing but PHP, so no suite loads another package.
 * - The files of a run are in one directory, citomni_testing_<suite>_test_<random> in the
 *   system's temp directory, which is made on first use and removed at shutdown.
 */


// -- 1. Autoloader -----------------------------------------------

\spl_autoload_register(static function (string $class): void {
	// Longest prefix first: CitOmni\Testing\Tests\ is also under CitOmni\Testing\.
	static $roots = [
		'CitOmni\\Testing\\Tests\\' => __DIR__ . '/',
		'CitOmni\\Testing\\'        => __DIR__ . '/../src/',
	];

	foreach ($roots as $prefix => $dir) {
		if (\str_starts_with($class, $prefix)) {
			$file = $dir . \str_replace('\\', '/', \substr($class, \strlen($prefix))) . '.php';
			if (\is_file($file)) {
				require $file;
			}
			return;
		}
	}
});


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
 * Create an empty directory in the run directory.
 *
 * @return string  Absolute path.
 */
function tempDir(): string {
	static $run = null;
	static $count = 0;

	if ($run === null) {
		$run = \sys_get_temp_dir() . '/citomni_testing_' . \basename(\dirname(\get_included_files()[0])) . '_test_' . \bin2hex(\random_bytes(6));
		\mkdir($run, 0700);
		\register_shutdown_function(static function () use ($run): void {
			removeDir($run);
		});
	}

	$dir = $run . '/' . ++$count;
	\mkdir($dir);

	return $dir;
}


/**
 * Remove a directory with everything in it, as far as the system lets go of it.
 *
 * A browser may still hold or remove files of its profile for a moment after it has exited. What
 * is left behind must not fail a suite whose cases have passed.
 *
 * @param  string  $dir
 * @return void
 */
function removeDir(string $dir): void {
	\set_error_handler(static fn(): bool => true);

	try {
		foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST) as $entry) {
			$entry->isDir() && !$entry->isLink() ? \rmdir($entry->getPathname()) : \unlink($entry->getPathname());
		}
	} catch (\UnexpectedValueException) {
		// A folder was gone before the iterator opened it.
	}

	\rmdir($dir);
	\restore_error_handler();
}


/**
 * Run a PHP script to its end, on the PHP binary and php.ini of the suite.
 *
 * @param  string  $script  Absolute path.
 * @param  list<string>  $args
 * @param  array<string,string>|null  $env  Whole environment of the script, or null for that of the suite.
 * @return array{exit:int,out:string}  Exit code, and what the script wrote to stdout and stderr.
 */
function runPhp(string $script, array $args, ?array $env = null): array {
	// A file instead of a pipe, so a script that writes much cannot block on a full pipe. One
	// handle for both outputs, because on Windows two would overwrite each other.
	$out = tempDir() . '/out';
	$process = \proc_open([...HttpServer::phpCommand(), $script, ...$args], [0 => ['pipe', 'r'], 1 => ['file', $out, 'a'], 2 => ['redirect', 1]], $pipes, null, $env);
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
