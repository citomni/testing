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
 * - Take nothing for a pass that a suite has not reported: An end without totals, totals of nothing,
 *   skips without a reason, and a suite or a package that cannot be read are failures.
 */
class Runner {

	/** Composer vendor names whose installed packages an app runs the suites of when it has no tests/vendors.php. */
	private const array DEFAULT_VENDORS = ['citomni'];

	/** Pattern of a Composer vendor name. */
	private const string VENDOR = '/^[a-z0-9]([_.-]?[a-z0-9]+)*$/D';

	/** Pattern of a Composer package name after the vendor, also with the uppercase letters of older ones. */
	private const string PACKAGE = '/^[a-z0-9]+(([_.]|-{1,2})[a-z0-9]+)*$/Di';

	/** Start of the run on the monotonic clock, in seconds. */
	private readonly float $runStart;

	/** @var array<string,float> Heading of each suite that has run => how long its process took, in seconds. */
	private array $times = [];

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

		// A float in seconds, because the nanoseconds of hrtime() are an int, but on 32-bit PHP a float.
		$this->runStart = \hrtime(true) / 1e9;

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
	 * - Lists, after the last suite, how long each one took, in the order in which they ran, and says
	 *   how long the whole run took in the line above the totals.
	 * - Ends stdout with a line with the number of checks that passed, failed and were skipped.
	 * - Fails when a check failed, when a suite ended without totals, against them or with two, when
	 *   the number of its SKIP lines is not that of its skipped checks or one has no name or no
	 *   reason, when a suite cannot be read, and when no check ran.
	 *
	 * @param  string  $root  Root of the package.
	 * @return int  Exit code of the run: 0 when nothing failed, 1 otherwise.
	 */
	public static function package(string $root): int {
		$runner = new self();

		return $runner->run($runner->find($root));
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
	 * - Fails when tests/vendors.php cannot be read, throws, ends the process or returns anything but
	 *   a list of names, when a listed vendor has no package in vendor/, when a package there cannot
	 *   be read, and when a package that an argument names is not installed or has no suites.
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
		$suites = $arguments === [] || \in_array('app', $arguments, true) ? $runner->find($root) : [];
		$packages = $arguments === [] ? $runner->packages($root) : \array_diff(\array_unique($arguments), ['app']);
		$without = [];

		foreach ($packages as $package) {
			$failed = $runner->failed;
			$found = $runner->find($vendor . '/' . $package, $package . ' ');
			$suites += $found;

			// What cannot be read is reported as that, and not as a package without suites.
			if ($found !== [] || $runner->failed > $failed) {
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
	 * Return the packages in vendor/ of an app whose vendor the app lists.
	 *
	 * Behavior:
	 * - A listed vendor without a package counts as a failure.
	 *
	 * @param  string  $root  Root of the app.
	 * @return list<string>  Composer names, in alphabetical order.
	 */
	private function packages(string $root): array {
		$packages = [];

		foreach (\array_unique($this->vendors($root)) as $vendor) {
			$failed = $this->failed;
			// File servers keep directories of their own beside others, such as @eaDir and lost+found.
			$names = \preg_grep(self::PACKAGE, $this->directories($root . '/vendor/' . $vendor, $vendor));
			$found = \array_map(static fn(string $name): string => $vendor . '/' . $name, $names);

			if ($found === [] && $this->failed === $failed) {
				$this->fail($vendor, 'has no package in vendor/');
			}

			\array_push($packages, ...$found);
		}

		\sort($packages);

		return $packages;
	}


	/**
	 * Return the vendors that an app lists, or DEFAULT_VENDORS when it has no list.
	 *
	 * Behavior:
	 * - A list that cannot be read or used counts as a failure, and has no vendors.
	 * - A list that ends the process ends this run as well, as a failure and with totals.
	 *
	 * @param  string  $root  Root of the app.
	 * @return list<string>
	 */
	private function vendors(string $root): array {
		$file = $root . '/tests/vendors.php';

		if (!\is_file($file)) {
			if (self::isAbsent($file)) {
				return self::DEFAULT_VENDORS;
			}

			$this->fail('tests/vendors.php', 'cannot be read');

			return [];
		}

		$ended = true;
		// An exit() in the file would end the run with exit code 0 and without a word. It runs no
		// finally block, but the shutdown functions.
		\register_shutdown_function(function () use (&$ended): void {
			if ($ended) {
				$this->fail('tests/vendors.php', 'ends the process');

				exit($this->run([]));
			}
		});

		try {
			// The closure keeps the variables of the app's file out of this method.
			$vendors = (static fn(): mixed => require $file)();
		} catch (\Throwable $e) {
			$this->fail('tests/vendors.php', $e::class . ': ' . $e->getMessage() . ' at ' . \basename($e->getFile()) . ':' . $e->getLine());

			return [];
		} finally {
			$ended = false;
		}

		if (!\is_array($vendors) || !\array_is_list($vendors) || \array_any($vendors, static fn(mixed $name): bool => !\is_string($name) || \preg_match(self::VENDOR, $name) !== 1)) {
			$this->fail('tests/vendors.php', 'must return a list of Composer vendor names');

			return [];
		}

		return $vendors;
	}


	/**
	 * Find the suites below tests/ of a directory.
	 *
	 * Behavior:
	 * - Each directory there that cannot be read counts as a failure.
	 *
	 * @param  string  $root
	 * @param  string  $prefix  Start of their headings.
	 * @return array<string,string>  Script by heading, in the order in which they run.
	 */
	private function find(string $root, string $prefix = ''): array {
		$suites = ['run.php' => [], 'database.php' => []];

		foreach ($this->directories($root . '/tests', $prefix . 'tests') as $suite) {
			$directory = $root . '/tests/' . $suite;

			foreach (\array_intersect(\array_keys($suites), $this->entries($directory, $prefix . 'tests/' . $suite)) as $script) {
				$suites[$script][$prefix . $suite . '/' . $script] = $directory . '/' . $script;
			}
		}

		return $suites['run.php'] + $suites['database.php'];
	}


	/**
	 * Return the names of the directories in a directory, in alphabetical order.
	 *
	 * Behavior:
	 * - An entry that leads nowhere, such as a link to a checkout that has moved, counts as a
	 *   failure.
	 *
	 * @param  string  $path
	 * @param  string  $name  What a report calls the directory.
	 * @return list<string>
	 * @see self::entries()  For a directory that does not exist or cannot be read.
	 */
	private function directories(string $path, string $name): array {
		$directories = [];

		foreach ($this->entries($path, $name) as $entry) {
			if (\is_dir($path . '/' . $entry)) {
				$directories[] = $entry;
			} elseif (!\is_file($path . '/' . $entry)) {
				$this->fail($name . '/' . $entry, 'cannot be read');
			}
		}

		return $directories;
	}


	/**
	 * Return the names in a directory, in alphabetical order.
	 *
	 * Behavior:
	 * - A directory that cannot be read counts as a failure, and so does one that may be there. One
	 *   that does not exist is empty, and so is a file.
	 *
	 * @param  string  $path
	 * @param  string  $name  What a report calls the directory.
	 * @return list<string>
	 */
	private function entries(string $path, string $name): array {
		if (!\is_dir($path)) {
			if (!\is_file($path) && !self::isAbsent($path)) {
				$this->fail($name, 'cannot be read');
			}

			return [];
		}

		// Not glob(), which reads brackets in the path as a pattern and says nothing of what it cannot read.
		$entries = @\scandir($path);

		if ($entries === false) {
			$this->fail($name, 'cannot be read');

			return [];
		}

		return \array_values(\array_diff($entries, ['.', '..']));
	}


	/**
	 * Tell whether nothing is at a path, not even a link that leads nowhere.
	 *
	 * PHP says that a file does not exist also when it may not look, so the names in the directory
	 * above decide.
	 *
	 * @param  string  $path
	 * @return bool  False also when those names cannot be read.
	 */
	private static function isAbsent(string $path): bool {
		$parent = \dirname($path);

		if (!\is_dir($parent)) {
			return $parent !== $path && self::isAbsent($parent);
		}

		$names = @\scandir($parent);

		return $names !== false && !\in_array(\basename($path), $names, true);
	}


	/**
	 * Run the suites, and report their times and the totals.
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

			if ($this->times !== []) {
				\fwrite(\STDOUT, "\n== time of each suite\n");

				foreach ($this->times as $heading => $time) {
					// One unit in one column, so the longest ones stand out. %F, because %f follows the locale.
					\fwrite(\STDOUT, \sprintf("%7.2F s  %s\n", $time, $heading));
				}
			}

			if ($without !== []) {
				\fwrite(\STDOUT, "\n== packages without suites\n" . \implode("\n", $without) . "\n");
			}

			if ($this->passed + $this->failed === 0) {
				$this->fail('This run', $suites === [] ? 'found no suites in tests/*/run.php or tests/*/database.php' : 'ran no check, because every suite was skipped');
			}

			$count = \count($this->times);
			\fwrite(\STDOUT, "\n== total ({$count} " . ($count === 1 ? 'suite' : 'suites') . ') in ' . self::duration(\hrtime(true) / 1e9 - $this->runStart) . "\n{$this->passed} passed, {$this->failed} failed, {$this->skipped} skipped\n");
		} finally {
			\restore_error_handler();
		}

		return $this->failed === 0 ? 0 : 1;
	}


	/**
	 * Run one suite, count what it reports and record how long it took.
	 *
	 * A suite is not taken at its word: Its totals count, but they have to agree with its exit code
	 * and its SKIP lines.
	 *
	 * Behavior:
	 * - Counts at most one fault besides the failed checks of the suite.
	 * - Records the time from the start of the process to its end, however the suite ends.
	 *
	 * @param  string  $heading
	 * @param  string  $script  Absolute path.
	 * @return void
	 * @throws \RuntimeException  When the process cannot be started.
	 */
	private function suite(string $heading, string $script): void {
		\fwrite(\STDOUT, ($this->times === [] ? '' : "\n") . "== {$heading}\n");
		$start = \hrtime(true) / 1e9;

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
		$totals = [];
		$summaries = 0;
		$skips = 0;
		$unexplained = 0;

		while (($line = \fgets($pipes[1])) !== false) {
			\fwrite(\STDOUT, $line);

			// Each line that is not empty replaces the totals, so those of the last one stay.
			if (\trim($line) !== '') {
				$summaries += \preg_match('/^(\d+) passed, (\d+) failed(?:, (\d+) skipped)?$/D', \rtrim($line, "\r\n"), $totals);

				if (\preg_match('/^SKIP\s/', $line) === 1) {
					++$skips;
					$unexplained += \preg_match('/^SKIP\h+\S.*:\h+\S/', $line) === 1 ? 0 : 1;
				}
			}
		}

		\fclose($pipes[1]);
		$exit = \proc_close($process);
		$this->times[$heading] = \hrtime(true) / 1e9 - $start;

		if ($totals === []) {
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
		} elseif ($summaries > 1) {
			$this->fail($heading, "printed its totals {$summaries} times");
		} elseif ($skips !== $skipped) {
			$this->fail($heading, "the totals say {$skipped} skipped, the SKIP lines {$skips}");
		} elseif ($unexplained > 0) {
			$this->fail($heading, 'has a SKIP line without a name or without a reason');
		}
	}


	/**
	 * Format how long something took.
	 *
	 * @param  float  $seconds
	 * @return string  Seconds, such as 4.07 s, and from a minute on minutes and seconds, such as 13 min 16 s.
	 */
	private static function duration(float $seconds): string {
		if ($seconds < 60) {
			return \sprintf('%.2F s', $seconds);
		}

		$whole = (int)\round($seconds);

		return \sprintf('%d min %d s', \intdiv($whole, 60), $whole % 60);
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
