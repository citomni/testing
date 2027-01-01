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
	\file_put_contents($directory . '/a/readonly', 'x');
	\chmod($directory . '/a/readonly', 0400);
	\file_put_contents($directory . '/.hidden', 'x');
	\mkdir($directory . '/Æblegrød og kaffe');
	\file_put_contents($directory . '/Æblegrød og kaffe/fil', 'x');
	TempDir::remove($directory);

	check(!\file_exists($directory), 'The directory is still there');
	TempDir::remove($directory);
	// Someone else's directory, which happens to be at the same path.
	\mkdir($directory);
	\file_put_contents($directory . '/file', 'x');
	TempDir::remove($directory);
	check(\is_file($directory . '/file'), 'A later directory at the same path is gone');
	\unlink($directory . '/file');
	\rmdir($directory);
});

test('remove() waits for nothing when the suite has removed the directory itself', function (): void {
	$directory = TempDir::create('testing_example');
	\rmdir($directory);
	$start = \hrtime(true);
	TempDir::remove($directory);

	check(\hrtime(true) - $start < 1_000_000_000, 'It took more than a second');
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

test('A link in the directory goes, also one that leads nowhere, and what it leads to stays', function (): void {
	$checkout = tempDir();
	\mkdir($checkout . '/src');
	\file_put_contents($checkout . '/src/file', 'x');
	$gone = tempDir();
	$directory = TempDir::create('testing_example');
	\mkdir($directory . '/vendor');
	linkTo($checkout, $directory . '/vendor/package');
	linkTo($gone, $directory . '/vendor/gone');
	check(\is_file($directory . '/vendor/package/src/file') && \is_dir($directory . '/vendor/gone'), 'There are no links');
	\rmdir($gone);
	TempDir::remove($directory);

	check(\is_file($checkout . '/src/file'), 'The file behind the link is gone');
	check(!\file_exists($directory), 'The directory is still there');
});

$closed = 'remove() waits for a directory that it may not look for, and does not take it for removed';

// The owner of what root makes is 0, and Windows reports 0 for everything.
if (\fileowner(tempDir()) === 0) {
	skip($closed, 'needs POSIX file modes and a user other than root');
} else {
	test($closed, function (): void {
		$parent = tempDir();
		$worker = runPhp(__DIR__ . '/worker.php', ['closed', $parent], ini: ['sys_temp_dir' => $parent]);

		check($worker['exit'] === 0 && \trim($worker['out']) === 'directory is gone', 'The worker says: ' . $worker['out']);
	});
}

test('A directory that is left behind is removed when the suite ends, after all other shutdown functions, also through an uncaught exception', function (): void {
	foreach (['return' => 0, 'throw' => 255] as $end => $exit) {
		$worker = runPhp(__DIR__ . '/worker.php', [$end]);

		check($worker['exit'] === $exit && \preg_match('/^directory=(.+) was there at the end$/m', $worker['out'], $m) === 1, "The worker failed ({$end}): " . $worker['out']);
		check(!\file_exists($m[1]), "The directory is still there after the worker ended ({$end})");
	}
});

done();
