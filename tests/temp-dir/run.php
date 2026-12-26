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

use CitOmni\Testing\TempDir;

/*
 * Isolated suite for TempDir: What it creates and removes, and what it leaves alone.
 *
 * Usage:
 *   php tests/temp-dir/run.php
 */

if (\PHP_SAPI !== 'cli') {
	throw new \RuntimeException('CLI only.');
}

\set_error_handler(static function (int $errno, string $errstr, string $errfile, int $errline): bool {
	throw new \ErrorException($errstr, 0, $errno, $errfile, $errline);
});

require \dirname(__DIR__) . '/bootstrap.php';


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


test('create() makes an empty directory of its own, with its name in the path', function (): void {
	$first = TempDir::create('testing_example');
	$second = TempDir::create('testing_example');

	check(\is_dir($first) && \scandir($first) === ['.', '..'], 'Not an empty directory: ' . $first);
	check($first !== $second, 'Two directories are the same');
	check(\preg_match('~/citomni_test_testing_example_[0-9a-f]{12}$~D', $first) === 1 && \strtr((string)\realpath($first), '\\', '/') === $first, 'Wrong path: ' . $first);
});

test('remove() removes the directory with everything in it, and a second call does nothing', function (): void {
	$directory = TempDir::create('testing_example');
	\mkdir($directory . '/a/b', 0700, true);
	\file_put_contents($directory . '/a/b/file', 'x');
	\file_put_contents($directory . '/.hidden', 'x');
	\mkdir($directory . '/Æblegrød og kaffe');
	\file_put_contents($directory . '/Æblegrød og kaffe/fil', 'x');
	TempDir::remove($directory);

	check(!\file_exists($directory), 'The directory is still there');
	TempDir::remove($directory);
});

test('remove() refuses a directory that create() did not make', function (): void {
	$directory = tempDir();

	try {
		TempDir::remove($directory);
	} catch (\LogicException) {
		check(\is_dir($directory), 'The directory is gone');

		return;
	}

	check(false, 'Nothing was thrown');
});

test('A link in the directory goes, and what it leads to stays', function (): void {
	$checkout = tempDir();
	\mkdir($checkout . '/src');
	\file_put_contents($checkout . '/src/file', 'x');
	$directory = TempDir::create('testing_example');
	\mkdir($directory . '/vendor');
	linkTo($checkout, $directory . '/vendor/package');
	check(\is_file($directory . '/vendor/package/src/file'), 'There is no link');
	TempDir::remove($directory);

	check(!\file_exists($directory), 'The directory is still there');
	check(\is_file($checkout . '/src/file'), 'The file behind the link is gone');
});

test('A directory that is left behind is removed when the suite ends, after all other shutdown functions, also through an uncaught exception', function (): void {
	foreach (['return' => 0, 'throw' => 255] as $end => $exit) {
		$worker = runPhp(__DIR__ . '/worker.php', [$end]);

		check($worker['exit'] === $exit && \preg_match('/^directory=(.+) was there at the end$/m', $worker['out'], $m) === 1, "The worker failed ({$end}): " . $worker['out']);
		check(!\file_exists($m[1]), "The directory is still there after the worker ended ({$end})");
	}
});

done();
