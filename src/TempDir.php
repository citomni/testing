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

namespace CitOmni\Testing;

/**
 * TempDir: Directory of its own for the files of one suite run.
 *
 * Gives a suite that needs real files, such as an app or the profile of a browser, a place that no
 * other run uses, and leaves nothing of it behind.
 *
 * Rules:
 * - Remove only what create() made in this process, and never what a link in it leads to.
 */
class TempDir {

	/** Nanoseconds in which a process that has just ended lets go of its files. */
	private const int PATIENCE = 5_000_000_000;

	/** @var array<string,bool> Path of each directory of this process => whether it is still to be removed. */
	private static array $made = [];


	/**
	 * Create an empty directory, which is removed when the suite ends.
	 *
	 * Behavior:
	 * - The removal comes after the shutdown functions that are registered by the end of the suite,
	 *   such as those that stop a server or a browser. It also comes after an uncaught exception.
	 *
	 * @param  string  $name  Start of the directory's name, such as the package and the suite.
	 * @return string  Absolute path without links, with "/" as separator.
	 * @throws \RuntimeException  When the directory cannot be created.
	 */
	public static function create(string $name): string {
		$path = \str_replace('\\', '/', (string)\realpath(\sys_get_temp_dir())) . '/citomni_test_' . $name . '_' . \bin2hex(\random_bytes(6));

		if (!\mkdir($path, 0700)) {
			throw new \RuntimeException('Cannot create ' . $path . '.');
		}

		self::$made[$path] = true;
		// A shutdown function that is registered during the shutdown runs after all others.
		\register_shutdown_function(static fn() => \register_shutdown_function(self::remove(...), $path));

		return $path;
	}


	/**
	 * Remove a directory with everything in it. Safe to call more than once.
	 *
	 * Behavior:
	 * - Tries for up to 5 seconds. What is left then stays, and a line on stderr names the
	 *   directory: What cannot be removed says nothing about the code under test.
	 * - Once the directory is gone, leaves alone what someone else puts at its path.
	 *
	 * @param  string  $path  Path from create().
	 * @return void
	 * @throws \LogicException  When create() did not make the directory in this process.
	 */
	public static function remove(string $path): void {
		if (!isset(self::$made[$path])) {
			throw new \LogicException('Not a directory of TempDir: ' . $path);
		}

		if (!self::$made[$path]) {
			return;
		}

		$deadline = \hrtime(true) + self::PATIENCE;
		// Also forgets where the paths led earlier in the run.
		\clearstatcache(true);

		// On Windows, a process that has just ended can hold a file a moment longer.
		while (!self::delete($path)) {
			if (\hrtime(true) > $deadline) {
				\fwrite(\STDERR, 'Cannot remove ' . $path . "\n");

				return;
			}

			\usleep(100_000);
			\clearstatcache(true);
		}

		self::$made[$path] = false;
	}


	/**
	 * Delete a file, a link, or a directory with everything in it.
	 *
	 * @param  string  $path
	 * @return bool  False when anything is left, or may be.
	 */
	private static function delete(string $path): bool {
		// What is at the path itself, and not what it leads to.
		$status = self::quietly(static fn(): array|false => \lstat($path));

		if ($status === false) {
			// PHP says so also when it may not look, so the names in the directory above decide.
			$names = self::quietly(static fn(): array|false => \scandir(\dirname($path)));

			return $names !== false && !\in_array(\basename($path), $names, true);
		}

		$type = $status['mode'] & 0o170000;

		// Whatever leads to another directory has another type here. On Windows, a junction and a
		// mounted volume have none, and is_link() does not know them.
		if ($type !== 0o040000) {
			// On Windows, rmdir() removes what leads to a directory, and unlink() no file that is
			// read-only, as those in the repositories of git are. chmod() follows a link, so it is
			// for a file alone.
			return self::quietly(static fn(): bool => \unlink($path) || \rmdir($path) || ($type === 0o100000 && \chmod($path, 0600) && \unlink($path)));
		}

		foreach (self::quietly(static fn(): array|false => \scandir($path)) ?: [] as $name) {
			if ($name !== '.' && $name !== '..') {
				self::delete($path . '/' . $name);
			}
		}

		return self::quietly(static fn(): bool => \rmdir($path));
	}


	/**
	 * Call a function whose warning is an expected outcome, such as a file that is still in use.
	 *
	 * @param  \Closure  $call
	 * @return mixed  Its return value.
	 */
	private static function quietly(\Closure $call): mixed {
		// Not @: PHP calls an error handler for a silenced warning too, and a suite's may throw.
		\set_error_handler(static fn(): bool => true);

		try {
			return $call();
		} finally {
			\restore_error_handler();
		}
	}


}
