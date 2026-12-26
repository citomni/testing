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
 * Runner: Runs the suites of a package or an app, each in a PHP process of its own, and adds up what they report.
 *
 * Gives a passing run the same meaning in every repository. How a suite tests is left to the suite:
 * The runner starts its script, passes its output on and reads the totals from its last line.
 *
 * Rules:
 * - Need nothing but PHP and this package: No App, no cfg, no autoloader and no other package, so
 *   the suites of a broken kernel run as well.
 * - Take nothing for a pass that a suite has not reported: An end without totals, totals of nothing
 *   and skips without a reason are failures.
 */
class Runner {

	/** Composer vendor names whose installed packages an app runs the suites of when it has no tests/vendors.php. */
	private const array DEFAULT_VENDORS = ['citomni'];

	/** Suites started. */
	private int $suites = 0;

	/** Checks that passed. */
	private int $passed = 0;

	/** Checks that failed, and other faults of a suite or of the run. */
	private int $failed = 0;

	/** Checks that did not run. */
	private int $skipped = 0;


	/**
	 * Prepare a run.
	 *
	 * @param  array<string,string>|null  $environment  Whole environment of the suites, or null for that of this process.
	 * @throws \RuntimeException  Outside the command line.
	 */
	private function __construct(private readonly ?array $environment = null) {
		if (\PHP_SAPI !== 'cli') {
			throw new \RuntimeException('CLI only.');
		}

		// A tests/run.php has no autoloader, and this class uses one other.
		require_once __DIR__ . '/HttpServer.php';
	}


	/**
	 * Run the suites of a package.
	 *
	 * Behavior:
	 * - Runs tests/<suite>/run.php of every suite and then tests/<suite>/database.php of every
	 *   suite, each group in alphabetical order.
	 * - Passes the output of each suite on under a heading with its path below tests/.
	 * - Ends stdout with a line with the number of checks that passed, failed and were skipped.
	 * - Fails when a check failed, when a suite ended without totals or against them, when a suite
	 *   counts skips and gives no reason, and when no check ran.
	 *
	 * @param  string  $root  Root of the package.
	 * @return int  Exit code of the run: 0 when nothing failed, 1 otherwise.
	 */
	public static function package(string $root): int {
		return new self()->run(self::find($root));
	}


	/**
	 * Run the suites of an app and of the packages it has installed.
	 *
	 * Behavior:
	 * - Runs the suites of the app and then those of each package in vendor/, in alphabetical
	 *   order, as package() does.
	 * - Without arguments, takes the packages of the vendors that tests/vendors.php returns, or
	 *   those of citomni when the app has no such file, and lists the packages that have no
	 *   suites.
	 * - Fails when tests/vendors.php returns anything but a list of names, and when a package that
	 *   an argument names is not installed or has no suites.
	 *
	 * Notes:
	 * - Sets CITOMNI_TEST_VENDOR to the app's vendor/ for every suite, also over an inherited
	 *   value. PHP resolves the path of a linked package to its checkout, so the suites of a
	 *   package learn the app's vendor/ from nothing else.
	 *
	 * @param  string  $root  Root of the app.
	 * @param  list<string>  $arguments  What to run: app for the app's own suites, and <vendor>/<package> for those of a package. Empty for all.
	 * @return int  Exit code of the run: 0 when nothing failed, 1 otherwise.
	 */
	public static function app(string $root, array $arguments): int {
		$vendor = $root . '/vendor';
		$runner = new self(['CITOMNI_TEST_VENDOR' => $vendor] + \getenv());
		$suites = $arguments === [] || \in_array('app', $arguments, true) ? self::find($root) : [];
		$packages = \array_diff(\array_unique($arguments), ['app']);
		$without = [];

		if ($arguments === []) {
			$file = $root . '/tests/vendors.php';
			// The closure keeps the variables of the app's file out of this method.
			$vendors = \is_file($file) ? (static fn(): mixed => require $file)() : self::DEFAULT_VENDORS;

			if (!\is_array($vendors) || !\array_is_list($vendors) || \array_any($vendors, static fn(mixed $name): bool => !\is_string($name) || $name === '')) {
				$runner->fail('tests/vendors.php', 'must return a list of Composer vendor names');
				$vendors = [];
			}

			foreach ($vendors as $name) {
				foreach (\glob($vendor . '/' . $name . '/*', \GLOB_ONLYDIR) ?: [] as $directory) {
					$packages[] = $name . '/' . \basename($directory);
				}
			}

			\sort($packages);
		}

		foreach ($packages as $package) {
			$found = self::find($vendor . '/' . $package, $package . ' ');
			$suites += $found;

			if ($found !== []) {
				continue;
			}

			if ($arguments === []) {
				$without[] = $package;
			} else {
				$runner->fail($package, \is_dir($vendor . '/' . $package) ? 'has no suites' : 'is not installed in vendor/');
			}
		}

		return $runner->run($suites, $without);
	}


	/**
	 * Find the suites below tests/ of a directory.
	 *
	 * @param  string  $root
	 * @param  string  $prefix  Start of their headings.
	 * @return array<string,string>  Script by heading, in the order in which they run.
	 */
	private static function find(string $root, string $prefix = ''): array {
		$suites = [];

		foreach (['run.php', 'database.php'] as $name) {
			$scripts = \glob($root . '/tests/*/' . $name) ?: [];
			\sort($scripts);

			foreach ($scripts as $script) {
				$suites[$prefix . \basename(\dirname($script)) . '/' . $name] = $script;
			}
		}

		return $suites;
	}


	/**
	 * Run the suites, and report the totals.
	 *
	 * @param  array<string,string>  $suites  Script by heading.
	 * @param  list<string>  $without  Packages to list as those without suites.
	 * @return int  Exit code.
	 */
	private function run(array $suites, array $without = []): int {
		// A warning is a fault of the run itself, such as output that nobody reads any longer.
		\set_error_handler(static function (int $errno, string $errstr, string $errfile, int $errline): bool {
			throw new \ErrorException($errstr, 0, $errno, $errfile, $errline);
		});

		try {
			foreach ($suites as $heading => $script) {
				$this->suite($heading, $script);
			}

			if ($without !== []) {
				\fwrite(\STDOUT, "\n== packages without suites\n" . \implode("\n", $without) . "\n");
			}

			if ($this->passed + $this->failed === 0) {
				$this->fail('This run', $suites === [] ? 'found no suites in tests/*/run.php or tests/*/database.php' : 'ran no check, because every suite was skipped');
			}

			\fwrite(\STDOUT, "\n== total (" . $this->suites . ($this->suites === 1 ? ' suite' : ' suites') . ")\n{$this->passed} passed, {$this->failed} failed, {$this->skipped} skipped\n");
		} finally {
			\restore_error_handler();
		}

		return $this->failed === 0 ? 0 : 1;
	}


	/**
	 * Run one suite and count what it reports.
	 *
	 * @param  string  $heading
	 * @param  string  $script  Absolute path.
	 * @return void
	 * @throws \RuntimeException  When the process cannot be started.
	 */
	private function suite(string $heading, string $script): void {
		\fwrite(\STDOUT, ($this->suites++ > 0 ? "\n" : '') . "== {$heading}\n");

		// Stdout is piped, so the totals can be read. Stderr goes straight through, as a fresh
		// php://stderr and not as STDERR: proc_open() first seeks a stream to the position that PHP
		// recorded for it, 0 for an unused STDERR, which would rewind out.txt in
		// "php tests/run.php > out.txt 2>&1".
		$process = \proc_open([...HttpServer::phpCommand(), $script], [
			0 => ['pipe', 'r'],
			1 => ['pipe', 'w'],
			2 => ['file', 'php://stderr', 'w'],
		], $pipes, null, $this->environment);

		if (!\is_resource($process)) {
			throw new \RuntimeException('Cannot start ' . $script . '.');
		}

		\fclose($pipes[0]);
		$last = '';
		$reasons = 0;

		while (($line = \fgets($pipes[1])) !== false) {
			\fwrite(\STDOUT, $line);

			if (\trim($line) !== '') {
				$last = \rtrim($line, "\r\n");
				$reasons += \preg_match('/^SKIP \S/', $line);
			}
		}

		\fclose($pipes[1]);
		$exit = \proc_close($process);

		if (\preg_match('/^(\d+) passed, (\d+) failed(?:, (\d+) skipped)?$/D', $last, $totals) !== 1) {
			$this->fail($heading, "ended without totals, with exit code {$exit}");

			return;
		}

		[$passed, $failed, $skipped] = [(int)$totals[1], (int)$totals[2], (int)($totals[3] ?? 0)];
		$this->passed += $passed;
		$this->failed += $failed;
		$this->skipped += $skipped;

		if ($exit !== 0 && $failed === 0) {
			$this->fail($heading, "exit code {$exit}, although no check failed");
		} elseif ($passed + $failed + $skipped === 0) {
			$this->fail($heading, 'ran no check');
		} elseif ($skipped > 0 && $reasons === 0) {
			$this->fail($heading, 'skipped a check without a SKIP line that says why');
		}
	}


	/**
	 * Count and report a fault that is no failed check of a suite.
	 *
	 * @param  string  $name
	 * @param  string  $reason
	 * @return void
	 */
	private function fail(string $name, string $reason): void {
		++$this->failed;
		\fwrite(\STDERR, "FAIL {$name} - {$reason}\n");
	}


}
