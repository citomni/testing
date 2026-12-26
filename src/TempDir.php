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

	/** @var array<string,true> Directories of this process, by path. */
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
	 *
	 * @param  string  $path  Path from create().
	 * @return void
	 * @throws \LogicException  When create() did not make the directory in this process.
	 */
	public static function remove(string $path): void {
		if (!isset(self::$made[$path])) {
			throw new \LogicException('Not a directory of TempDir: ' . $path);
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
	}


	/**
	 * Delete a file, a link, or a directory with everything in it.
	 *
	 * @param  string  $path
	 * @return bool  False when anything is left.
	 */
	private static function delete(string $path): bool {
		if (\is_dir($path) && !self::isLink($path)) {
			foreach (self::quietly(static fn(): array|false => \scandir($path)) ?: [] as $name) {
				if ($name !== '.' && $name !== '..') {
					self::delete($path . '/' . $name);
				}
			}

			return self::quietly(static fn(): bool => \rmdir($path));
		}

		// Nothing there is what the caller wants. On Windows, rmdir() removes a link to a directory.
		return (!\file_exists($path) && !\is_link($path)) || self::quietly(static fn(): bool => \unlink($path) || \rmdir($path));
	}


	/**
	 * Tell whether a directory is a link to another one.
	 *
	 * A junction of Windows counts too. is_link() does not know it, so a removal that relied on that
	 * would empty the directory that the junction leads to.
	 *
	 * @param  string  $path
	 * @return bool
	 */
	private static function isLink(string $path): bool {
		// Not dirname() and basename(), which read a name by the locale.
		$slash = (int)\strrpos($path, '/');

		return \realpath($path) !== \realpath(\substr($path, 0, $slash)) . \DIRECTORY_SEPARATOR . \substr($path, $slash + 1);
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
