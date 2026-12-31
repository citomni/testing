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

use CitOmni\Testing\Runner;

/*
 * Isolated suite for Runner: Packages and apps with small suites of their own, run as their
 * tests/run.php runs them.
 *
 * Usage:
 *   php tests/runner/run.php
 */

if (\PHP_SAPI !== 'cli') {
	throw new \RuntimeException('CLI only.');
}

\set_error_handler(static function (int $errno, string $errstr, string $errfile, int $errline): bool {
	throw new \ErrorException($errstr, 0, $errno, $errfile, $errline);
});

require \dirname(__DIR__) . '/bootstrap.php';


/** Pattern of the time of a run. A slow or sleeping computer can take any of them past a minute. */
const RUN_TIME = '(?:\d+\.\d\d s|\d+ min \d+ s)';


/**
 * Write a file below a directory.
 *
 * @param  string  $root
 * @param  string  $path
 * @param  string  $content
 * @return void
 */
function put(string $root, string $path, string $content): void {
	if (!\is_dir(\dirname($root . '/' . $path))) {
		\mkdir(\dirname($root . '/' . $path), 0700, true);
	}

	\file_put_contents($root . '/' . $path, $content);
}


/**
 * Write a package, or an app, with a tests/run.php that calls the runner.
 *
 * @param  array<string,string>  $suites  Path below tests/ => what the script does, as PHP code.
 * @param  string  $call  Call of the runner.
 * @return string  Its root.
 */
function repository(array $suites, string $call = 'package(\dirname(__DIR__))'): string {
	$root = tempDir();
	put($root, 'tests/run.php', "<?php\nrequire " . \var_export(\dirname(__DIR__, 2) . '/src/Runner.php', true) . ";\nexit(\\CitOmni\\Testing\\Runner::" . $call . ");\n");

	foreach ($suites as $path => $code) {
		put($root, 'tests/' . $path, "<?php\n" . $code . "\n");
	}

	return $root;
}


/**
 * Write an app with installed packages.
 *
 * @param  array<string,string>  $suites  Suites of the app.
 * @param  array<string,array<string,string>>  $packages  Composer name => its suites.
 * @return string  Root of the app.
 */
function app(array $suites, array $packages): string {
	$root = repository($suites, 'app(\dirname(__DIR__), \array_slice($argv, 1))');

	foreach ($packages as $name => $scripts) {
		put($root, 'vendor/' . $name . '/composer.json', '{}');

		foreach ($scripts as $path => $code) {
			put($root, 'vendor/' . $name . '/tests/' . $path, "<?php\n" . $code . "\n");
		}
	}

	return $root;
}


/**
 * Return the code of a suite that prints some lines and ends.
 *
 * @param  string  $lines
 * @param  int  $exit  Exit code.
 * @return string
 */
function says(string $lines, int $exit = 0): string {
	return 'echo ' . \var_export($lines . "\n", true) . '; exit(' . $exit . ');';
}


/**
 * Run the suites of a repository, and return the exit code and the lines of its output.
 *
 * @param  string  $root
 * @param  list<string>  $arguments
 * @param  array<string,string>|null  $env  Whole environment, or null for that of this suite.
 * @return array{0:int,1:list<string>}  The lines of stdout and stderr, without empty ones and without the times.
 * @throws \CitOmni\Testing\Tests\Support\CheckFailed  When a time is missing.
 * @see \CitOmni\Testing\Tests\withoutTimes()  Which times a run must have.
 */
function run(string $root, array $arguments = [], ?array $env = null): array {
	$run = runPhp($root . '/tests/run.php', $arguments, $env);

	return [$run['exit'], withoutTimes(\array_values(\array_filter(\preg_split('/\R/', $run['out']), static fn(string $line): bool => $line !== '')))];
}


/**
 * Take the times out of the output of a run, because they differ from one run to the next.
 *
 * @param  list<string>  $lines
 * @return list<string>  The other lines, with the heading of the totals as it is without a time.
 * @throws \CitOmni\Testing\Tests\Support\CheckFailed  Unless every suite with a heading has a time, in the order of the headings, and the run has one.
 */
function withoutTimes(array $lines): array {
	$suites = \array_values(\preg_grep('/^== .+\.php$/D', $lines));

	// A run without suites has no list. If it had one, the list would stay among the lines.
	if ($suites !== []) {
		$list = \array_splice($lines, (int)\array_search('== time of each suite', $lines, true), \count($suites) + 1);
		check(\preg_replace('/^ *\d+\.\d\d s  /', '== ', $list) === ['== time of each suite', ...$suites], 'Not the time of each suite: ' . \json_encode($list));
	}

	$lines = \preg_replace('/^(== total \(\d+ suites?\)) in ' . RUN_TIME . '$/D', '$1', $lines, count: $times);
	check($times === 1, 'Not one time of the run: ' . \json_encode($lines));

	return $lines;
}


/**
 * Run the suites of a repository, and return the exit code and the headings.
 *
 * @param  string  $root
 * @param  list<string>  $arguments
 * @return array{0:int,1:list<string>}
 */
function headings(string $root, array $arguments = []): array {
	[$exit, $lines] = run($root, $arguments);

	return [$exit, \array_values(\preg_grep('/^==/', $lines))];
}


/**
 * Fail the current case unless a run ended as expected.
 *
 * @param  array{0:int,1:list<string>}  $expected
 * @param  array{0:int,1:list<string>}  $actual
 * @return void
 * @throws \CitOmni\Testing\Tests\Support\CheckFailed  When it did not.
 */
function same(array $expected, array $actual): void {
	check($actual === $expected, 'Expected ' . \json_encode($expected) . ', got ' . \json_encode($actual));
}


// -- 1. Suites of a package --------------------------------------

test('Every suite runs under a heading, run.php before database.php and each in alphabetical order, and the totals add up', function (): void {
	$root = repository([
		'b/run.php'      => says("PASS b\n1 passed, 0 failed"),
		'a/database.php' => says("PASS a, database\n1 passed, 0 failed"),
		'a/run.php'      => says("PASS a\nPASS a, too\n2 passed, 0 failed"),
		'a/worker.php'   => says('Not a suite'),
	]);

	same([0, ['== a/run.php', 'PASS a', 'PASS a, too', '2 passed, 0 failed', '== b/run.php', 'PASS b', '1 passed, 0 failed', '== a/database.php', 'PASS a, database', '1 passed, 0 failed', '== total (3 suites)', '4 passed, 0 failed, 0 skipped']], run($root));
});

test('A failed check fails the run, and the suites after it run', function (): void {
	$root = repository([
		'a/run.php' => 'fwrite(STDERR, "FAIL a - Reason\n"); ' . says("PASS b\n1 passed, 1 failed", 1),
		'b/run.php' => says("PASS c\n1 passed, 0 failed"),
	]);
	[$exit, $lines] = run($root);

	same([1, ['== b/run.php', 'PASS c', '1 passed, 0 failed', '== total (2 suites)', '2 passed, 1 failed, 0 skipped']], [$exit, \array_slice($lines, -5)]);
	check(\in_array('FAIL a - Reason', $lines, true), 'The output of the suite on stderr is missing');
});

test('Skipped checks do not fail a run in which another check has passed', function (): void {
	same([0, ['== a/run.php', 'SKIP a: Reason', '0 passed, 0 failed, 1 skipped', '== b/run.php', 'PASS b', 'SKIP c::d:  Reason', '1 passed, 0 failed, 1 skipped', '== total (2 suites)', '1 passed, 0 failed, 2 skipped']], run(repository([
		'a/run.php' => says("SKIP a: Reason\n0 passed, 0 failed, 1 skipped"),
		'b/run.php' => says("PASS b\nSKIP c::d:  Reason\n1 passed, 0 failed, 1 skipped"),
	])));
});

test('A suite runs on the PHP binary, the php.ini and the environment of the run, and without input', function (): void {
	$root = repository(['a/run.php' => 'echo json_encode([PHP_BINARY, php_ini_loaded_file(), getenv("CITOMNI_TEST_PARALLEL"), stream_get_contents(STDIN)]), "\n"; ' . says("PASS a\n1 passed, 0 failed")]);
	$ini = \php_ini_loaded_file() === false ? false : \realpath(\php_ini_loaded_file());
	[, $lines] = run($root, env: ['CITOMNI_TEST_PARALLEL' => 'x'] + \getenv());

	same([\PHP_BINARY, $ini, 'x', ''], \json_decode($lines[1], true, 2, \JSON_THROW_ON_ERROR));
});


// -- 2. What else fails a run ------------------------------------

foreach ([
	'A suite that ends without totals' => [says('PASS a'), 'FAIL a/run.php - ended without totals, with exit code 0', '1 passed, 1 failed, 0 skipped'],
	'A suite that writes after its totals' => [says("PASS a\n1 passed, 0 failed\nMore"), 'FAIL a/run.php - ended without totals, with exit code 0', '1 passed, 1 failed, 0 skipped'],
	'A suite that ends in an uncaught exception' => ['ini_set("display_errors", "0"); echo "PASS a\n"; throw new Exception("Reason");', 'FAIL a/run.php - ended without totals, with exit code 255', '1 passed, 1 failed, 0 skipped'],
	'A suite that has no failed check, and still an exit code' => [says("PASS a\n1 passed, 0 failed", 3), 'FAIL a/run.php - exit code 3, although no check failed', '2 passed, 1 failed, 0 skipped'],
	'A suite that runs no check' => [says('0 passed, 0 failed'), 'FAIL a/run.php - ran no check', '1 passed, 1 failed, 0 skipped'],
	'A suite that prints totals twice' => [says("1 passed, 1 failed\nPASS a\n1 passed, 0 failed"), 'FAIL a/run.php - printed its totals 2 times', '2 passed, 1 failed, 0 skipped'],
	'A suite that counts a skip without a line for it' => [says("SKIP a: Reason\n0 passed, 0 failed, 2 skipped"), 'FAIL a/run.php - the totals say 2 skipped, the SKIP lines 1', '1 passed, 1 failed, 2 skipped'],
	'A suite that skips a check without a reason' => [says("PASS a\nSKIP b\n1 passed, 0 failed, 1 skipped"), 'FAIL a/run.php - has a SKIP line without a name or without a reason', '2 passed, 1 failed, 1 skipped'],
	'A suite that skips a check without a name' => [says("PASS a\nSKIP : Reason\n1 passed, 0 failed, 1 skipped"), 'FAIL a/run.php - has a SKIP line without a name or without a reason', '2 passed, 1 failed, 1 skipped'],
	'A suite that skips a check and does not count it' => [says("PASS a\nSKIP b: Reason\n1 passed, 0 failed"), 'FAIL a/run.php - the totals say 0 skipped, the SKIP lines 1', '2 passed, 1 failed, 0 skipped'],
	'A suite that skips a check without a reason and does not count it' => [says("PASS a\nSKIP b\n1 passed, 0 failed"), 'FAIL a/run.php - the totals say 0 skipped, the SKIP lines 1', '2 passed, 1 failed, 0 skipped'],
] as $what => [$code, $message, $totals]) {
	test($what . ' counts as one failure', function () use ($code, $message, $totals): void {
		[$exit, $lines] = run(repository(['a/run.php' => $code, 'b/run.php' => says("PASS b\n1 passed, 0 failed")]));

		check(\in_array($message, $lines, true), 'No line "' . $message . '": ' . \json_encode($lines));
		same([1, [$totals]], [$exit, \array_slice($lines, -1)]);
	});
}

test('A run in which every suite is skipped fails, because no check ran', function (): void {
	[$exit, $lines] = run(repository(['a/run.php' => says("SKIP a: Reason\n0 passed, 0 failed, 1 skipped")]));

	same([1, ['FAIL This run - ran no check, because every suite was skipped', '== total (1 suite)', '0 passed, 1 failed, 1 skipped']], [$exit, \array_slice($lines, -3)]);
});

test('A run without suites fails', function (): void {
	same([1, ['FAIL This run - found no suites in tests/*/run.php or tests/*/database.php', '== total (0 suites)', '0 passed, 1 failed, 0 skipped']], run(repository([])));
});

test('What cannot be read fails the run: a link that leads nowhere among the suites or the packages, or to the suites of one', function (): void {
	$suite = says("PASS a\n1 passed, 0 failed");
	$root = app(['home/run.php' => $suite], ['citomni/one' => ['a/run.php' => $suite], 'citomni/two' => []]);

	foreach (['tests/gone', 'vendor/citomni/gone', 'vendor/citomni/two/tests'] as $link) {
		$target = tempDir();
		linkTo($target, $root . '/' . $link);
		\rmdir($target);
	}

	same([1, ['FAIL tests/gone - cannot be read', 'FAIL citomni/gone - cannot be read', 'FAIL citomni/two tests - cannot be read', '== home/run.php', 'PASS a', '1 passed, 0 failed', '== citomni/one a/run.php', 'PASS a', '1 passed, 0 failed', '== total (2 suites)', '2 passed, 3 failed, 0 skipped']], run($root));
});

$unreadable = 'A directory that the user may not read fails the run: one suite, all of a package, or the package itself';

// The owner of what root makes is 0, and Windows reports 0 for everything.
if (\fileowner(tempDir()) === 0) {
	skip($unreadable, 'needs POSIX file modes and a user other than root');
} else {
	test($unreadable, function (): void {
		$suite = says("PASS a\n1 passed, 0 failed");
		$root = app(['home/run.php' => $suite, 'secret/run.php' => $suite], ['citomni/one' => ['a/run.php' => $suite], 'citomni/two' => ['a/run.php' => $suite]]);
		$closed = [$root . '/tests/secret', $root . '/vendor/citomni/one/tests', $root . '/vendor/citomni/two'];

		try {
			foreach ($closed as $directory) {
				\chmod($directory, 0);
			}

			$run = run($root);
		} finally {
			// The directory of the run could not be removed otherwise.
			foreach ($closed as $directory) {
				\chmod($directory, 0700);
			}
		}

		same([1, ['FAIL tests/secret - cannot be read', 'FAIL citomni/one tests - cannot be read', 'FAIL citomni/two tests - cannot be read', '== home/run.php', 'PASS a', '1 passed, 0 failed', '== total (1 suite)', '1 passed, 3 failed, 0 skipped']], $run);
	});
}


// -- 3. Suites of an app and its packages ------------------------

// A suite that reports the vendor/ it is told to load packages from, with "/" on Windows as well.
$vendor = 'echo strtr(getenv("CITOMNI_TEST_VENDOR"), DIRECTORY_SEPARATOR, "/"), "\n"; ' . says("PASS a\n1 passed, 0 failed");

test('An app runs its own suites and then those of its citomni packages, with its own vendor/ in CITOMNI_TEST_VENDOR', function () use ($vendor): void {
	$root = app(['home/database.php' => $vendor], ['citomni/two' => ['b/run.php' => $vendor], 'citomni/one' => ['b/database.php' => $vendor, 'c/run.php' => $vendor], 'citomni/none' => [], 'acme/shop' => ['a/run.php' => $vendor]]);
	$told = $root . '/vendor';
	$suite = static fn(string $heading): array => ['== ' . $heading, $told, 'PASS a', '1 passed, 0 failed'];

	same([0, [...$suite('home/database.php'), ...$suite('citomni/one c/run.php'), ...$suite('citomni/one b/database.php'), ...$suite('citomni/two b/run.php'), '== packages without suites', 'citomni/none', '== total (4 suites)', '4 passed, 0 failed, 0 skipped']], run($root, env: ['CITOMNI_TEST_VENDOR' => '/elsewhere'] + \getenv()));
});

test('A directory beside the packages with a name that no package can have is none', function (): void {
	$suite = ['a/run.php' => says("PASS a\n1 passed, 0 failed")];
	$root = app(['home/run.php' => $suite['a/run.php']], ['citomni/one--two_3.x' => $suite, 'citomni/Older' => []]);

	foreach (['@eaDir', 'lost+found', '.hidden', '#recycle', 'one two', 'one-'] as $name) {
		put($root, 'vendor/citomni/' . $name . '/tests/a/run.php', "<?php\n" . says("FAIL a\n0 passed, 1 failed", 1));
	}

	same([0, ['== home/run.php', 'PASS a', '1 passed, 0 failed', '== citomni/one--two_3.x a/run.php', 'PASS a', '1 passed, 0 failed', '== packages without suites', 'citomni/Older', '== total (2 suites)', '2 passed, 0 failed, 0 skipped']], run($root));
});

test('A package whose suites are all skipped does not fail the run of the app', function (): void {
	[$exit, $lines] = run(app(['home/run.php' => says("PASS a\n1 passed, 0 failed")], ['citomni/one' => ['b/run.php' => says("SKIP b/run.php: Needs citomni/two\n0 passed, 0 failed, 1 skipped")]]));

	same([0, ['== total (2 suites)', '1 passed, 0 failed, 1 skipped']], [$exit, \array_slice($lines, -2)]);
});

test('tests/vendors.php says which vendors an app runs the suites of', function (): void {
	$suite = ['a/run.php' => says("PASS a\n1 passed, 0 failed")];
	$root = app(['home/run.php' => $suite['a/run.php'], 'vendors.php' => "return ['acme'];"], ['citomni/one' => $suite, 'acme/shop' => $suite]);

	same([0, ['== home/run.php', '== acme/shop a/run.php', '== total (2 suites)']], headings($root));
});

foreach ([
	"return 'acme';" => ['tests/vendors.php - must return a list of Composer vendor names', false],
	"return ['a' => 'acme'];" => ['tests/vendors.php - must return a list of Composer vendor names', false],
	"return ['acme '];" => ['tests/vendors.php - must return a list of Composer vendor names', false],
	"return ['acme/shop'];" => ['tests/vendors.php - must return a list of Composer vendor names', false],
	"throw new LogicException('Reason');" => ['tests/vendors.php - LogicException: Reason at vendors.php:1', false],
	"return ['acme', 'gone'];" => ['gone - has no package in vendor/', true],
] as $code => [$message, $runs]) {
	test('A tests/vendors.php with ' . $code . ' fails the run, and the suites that are found run', function () use ($code, $message, $runs): void {
		$suite = ['a/run.php' => says("PASS a\n1 passed, 0 failed")];
		$root = app(['home/run.php' => $suite['a/run.php']], ['acme/shop' => $suite]);
		put($root, 'tests/vendors.php', '<?php ' . $code);

		same([1, ['FAIL ' . $message, '== home/run.php', 'PASS a', '1 passed, 0 failed', ...($runs ? ['== acme/shop a/run.php', 'PASS a', '1 passed, 0 failed'] : []), $runs ? '== total (2 suites)' : '== total (1 suite)', ($runs ? 2 : 1) . ' passed, 1 failed, 0 skipped']], run($root));
	});
}

test('A tests/vendors.php that is no file fails the run, and the suites of the app run', function (): void {
	$suite = says("PASS a\n1 passed, 0 failed");
	$root = app(['home/run.php' => $suite], ['citomni/one' => ['a/run.php' => $suite]]);
	\mkdir($root . '/tests/vendors.php');

	same([1, ['FAIL tests/vendors.php - cannot be read', '== home/run.php', 'PASS a', '1 passed, 0 failed', '== total (1 suite)', '1 passed, 1 failed, 0 skipped']], run($root));
});

test('A tests/vendors.php that ends the process fails the run', function (): void {
	$root = app(['home/run.php' => says("PASS a\n1 passed, 0 failed")], []);
	put($root, 'tests/vendors.php', '<?php exit(0);');

	same([1, ['FAIL tests/vendors.php - ends the process', '== total (0 suites)', '0 passed, 1 failed, 0 skipped']], run($root));
});

test('An app without packages fails the run, and its own suites run', function (): void {
	same([1, ['FAIL citomni - has no package in vendor/', '== home/run.php', 'PASS a', '1 passed, 0 failed', '== total (1 suite)', '1 passed, 1 failed, 0 skipped']], run(app(['home/run.php' => says("PASS a\n1 passed, 0 failed")], [])));
});

test('An app in a directory whose name is a pattern runs its own suites, and not those of the directory beside it', function (): void {
	$parent = tempDir();

	foreach (['copy[a]' => 'own', 'copya' => 'other'] as $directory => $name) {
		\rename(app([$name . '/run.php' => says("PASS a\n1 passed, 0 failed")], ['citomni/' . $name => ['b/run.php' => says("PASS b\n1 passed, 0 failed")]]), $parent . '/' . $directory);
	}

	same([0, ['== own/run.php', '== citomni/own b/run.php', '== total (2 suites)']], headings($parent . '/copy[a]'));
});

test('Arguments choose the suites of the app or of a package, whatever its vendor', function (): void {
	$suite = ['a/run.php' => says("PASS a\n1 passed, 0 failed")];
	$root = app(['home/run.php' => $suite['a/run.php']], ['citomni/one' => $suite, 'acme/shop' => $suite, 'citomni/none' => []]);

	same([0, ['== home/run.php', '== total (1 suite)']], headings($root, ['app']));
	same([0, ['== acme/shop a/run.php', '== citomni/one a/run.php', '== total (2 suites)']], headings($root, ['acme/shop', 'citomni/one', 'acme/shop']));

	[$exit, $lines] = run($root, ['app', 'citomni/none', 'citomni/gone']);
	same([1, ['FAIL citomni/none - has no suites', 'FAIL citomni/gone - is not installed in vendor/', '== home/run.php']], [$exit, \array_slice($lines, 0, 3)]);
	same([1, ['1 passed, 2 failed, 0 skipped']], [$exit, \array_slice($lines, -1)]);
});


// -- 4. Times ----------------------------------------------------

test('A run ends with the time of each suite, also of one that fails, is skipped or ends without totals, and with its own', function (): void {
	$root = app([
		'b/run.php'      => says("PASS b\n1 passed, 0 failed"),
		'a/run.php'      => says('0 passed, 1 failed', 1),
		'a/database.php' => 'exit(3);',
	], ['citomni/one' => ['c/run.php' => says("SKIP c: Reason\n0 passed, 0 failed, 1 skipped")], 'citomni/none' => []]);
	// The times in the list are aligned, so each takes seven characters, whatever it is.
	$out = \preg_replace(['/^[ \d]{3}\d\.\d\d(?= s  )/m', '/ in ' . RUN_TIME . '$/m'], ['   N.NN', ' in N.NN s'], runPhp($root . '/tests/run.php', [])['out']);

	check(\str_ends_with($out, <<<'TEXT'


		== time of each suite
		   N.NN s  a/run.php
		   N.NN s  b/run.php
		   N.NN s  a/database.php
		   N.NN s  citomni/one c/run.php

		== packages without suites
		citomni/none

		== total (4 suites) in N.NN s
		1 passed, 2 failed, 1 skipped

		TEXT), 'Another end: ' . \json_encode($out));
});

test('The time of a suite is that of its own process, and the time of the run is not less than theirs together', function (): void {
	$root = repository([
		'a/run.php' => 'usleep(300_000); ' . says("PASS a\n1 passed, 0 failed"),
		'b/run.php' => says("PASS b\n1 passed, 0 failed"),
	]);
	$start = \hrtime(true);
	$out = runPhp($root . '/tests/run.php', [])['out'];
	$measured = (\hrtime(true) - $start) / 1e9;

	check(\preg_match('~^ *([\d.]+) s  a/run\.php\n *([\d.]+) s  b/run\.php\n\n== total \(2 suites\) in (?:(\d+) min )?([\d.]+) s$~m', $out, $m) === 1, 'Not three times: ' . \json_encode($out));
	[$a, $b, $run] = [(float)$m[1], (float)$m[2], 60 * (int)$m[3] + (float)$m[4]];
	// The times are rounded to a hundredth of a second, and that of a run from a minute on to a second.
	$rounding = $m[3] === '' ? 0.02 : 1.0;
	$shown = "{$a} s, {$b} s and {$run} s of {$measured} s";

	check($a >= 0.3, 'The time of a suite is too short: ' . $shown);
	check($a + $b <= $run + $rounding, 'The time of a suite has more than its own process: ' . $shown);
	check($run <= $measured + $rounding, 'The time of the run is too long: ' . $shown);
});

test('A run of a minute or more has its time in minutes and seconds', function (): void {
	// A run that long would hold the suite up, so the case calls what formats the time.
	$duration = new \ReflectionMethod(Runner::class, 'duration');

	foreach (['0.00 s' => 0.004, '59.94 s' => 59.94, '1 min 0 s' => 60, '2 min 0 s' => 119.6, '13 min 16 s' => 796.04, '61 min 1 s' => 3661] as $expected => $seconds) {
		$actual = $duration->invoke(null, $seconds);
		check($actual === $expected, "{$seconds} seconds are '{$actual}', not '{$expected}'");
	}
});

done();
