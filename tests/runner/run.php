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

use CitOmni\Testing\Checkout;
use CitOmni\Testing\Runner;

/*
 * Isolated suite for Runner and for Checkout, which the runner asks about the code: Packages and
 * apps with small suites of their own, run as their tests/run.php runs them.
 *
 * Usage:
 *   php tests/runner/run.php
 *
 * Notes:
 * - Needs git on PATH for the cases that make a repository. Without it, they fail.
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
 * Return the environment of a run: that of this suite, without what could change or slow down the cases.
 *
 * With the packages in CITOMNI_TEST_VENDOR, every run would ask git about all of them. The git config
 * of the developer could change what git says, and the variables that git sets for a hook would lead
 * it to the repository of the hook.
 *
 * @param  array<string,string>  $variables  Variables over it, with names in uppercase.
 * @return array<string,string>
 */
function environment(array $variables = []): array {
	static $config = null;

	if ($config === null) {
		$config = tempDir() . '/gitconfig';
		// Without maintenance, no process of git is left behind a commit.
		\file_put_contents($config, "[user]\n\tname = Suite\n\temail = suite@example.com\n[maintenance]\n\tauto = false\n");
	}

	$variables += ['CITOMNI_TEST_VENDOR' => '', 'GIT_CONFIG_GLOBAL' => $config, 'GIT_CONFIG_NOSYSTEM' => '1'];
	// On Windows, PATH can be Path, and two of them are one too many.
	$inherited = \array_filter(\getenv(), static fn(string $name): bool => !\str_starts_with($name, 'GIT_') && !isset($variables[\strtoupper($name)]), \ARRAY_FILTER_USE_KEY);

	return $variables + $inherited;
}


/**
 * Run git in a directory.
 *
 * @param  string  $directory
 * @param  string  ...$arguments
 * @return string  What it wrote, without the end of the last line.
 * @throws \RuntimeException  When it failed.
 */
function git(string $directory, string ...$arguments): string {
	$process = \proc_open(['git', '-C', $directory, ...$arguments], [0 => ['null'], 1 => ['pipe', 'w'], 2 => ['redirect', 1]], $pipes, null, environment());
	$out = \rtrim((string)\stream_get_contents($pipes[1]));
	$exit = \proc_close($process);

	if ($exit !== 0) {
		throw new \RuntimeException($exit === 127 ? 'Needs git, and there is none on PATH.' : 'git ' . \implode(' ', $arguments) . ' ended with ' . $exit . ': ' . $out);
	}

	return $out;
}


/**
 * Commit all that is in a directory, in a repository of its own.
 *
 * @param  string  $directory
 * @return array{commit:string,tree:string}  As many digits of each as a run shows.
 */
function commit(string $directory): array {
	git($directory, 'init', '-q');
	git($directory, 'add', '-A');
	git($directory, 'commit', '-q', '-m', 'Commit');

	return ['commit' => \substr(git($directory, 'rev-parse', 'HEAD'), 0, 12), 'tree' => \substr(git($directory, 'rev-parse', 'HEAD^{tree}'), 0, 12)];
}


/**
 * Run the suites of a repository, and return the exit code and the lines of its output.
 *
 * @param  string  $root
 * @param  list<string>  $arguments
 * @param  array<string,string>  $variables  Variables over those of environment().
 * @return array{0:int,1:list<string>}  The lines of stdout and stderr, without empty ones, without the times and without what the run says about itself.
 * @throws \CitOmni\Testing\Tests\Support\CheckFailed  When a time is missing, or what the run says about itself.
 * @see \CitOmni\Testing\Tests\withoutTimes()  Which times a run must have.
 * @see \CitOmni\Testing\Tests\introductions()  Where a run must say what it is.
 */
function run(string $root, array $arguments = [], array $variables = []): array {
	$run = introductions($root, $arguments, $variables);

	return [$run['exit'], withoutTimes($run['lines'])];
}


/**
 * Run the suites of a repository, and return what the run says about itself.
 *
 * @param  string  $root
 * @param  list<string>  $arguments
 * @param  array<string,string>  $variables  Variables over those of environment().
 * @return array{exit:int,before:list<string>,after:list<string>,lines:list<string>}  What it says before the first suite and above the totals, each without the heading, and the other lines that are not empty.
 * @throws \CitOmni\Testing\Tests\Support\CheckFailed  Unless it says both, there and nowhere else.
 */
function introductions(string $root, array $arguments = [], array $variables = []): array {
	$run = runPhp($root . '/tests/run.php', $arguments, environment($variables));
	$lines = \array_values(\array_filter(\preg_split('/\R/', $run['out']), static fn(string $line): bool => $line !== ''));
	$headings = \array_keys(\preg_grep('/^== /', $lines));
	$own = \array_keys($lines, '== this run', true);

	check(\count($own) === 2 && $own[0] === $headings[0] && $own[1] === $headings[\count($headings) - 2], 'Not what the run is before the first suite and above the totals: ' . \json_encode($lines));

	$parts = [];

	// The one at the end first, so the other keeps its place. A run without suites has a FAIL line between them.
	foreach (['after' => $own[1], 'before' => $own[0]] as $part => $start) {
		$next = \array_find(\array_keys(\preg_grep('/^(==|FAIL) /', $lines)), static fn(int $key): bool => $key > $start);
		$parts[$part] = \array_slice(\array_splice($lines, $start, $next - $start), 1);
	}

	return ['exit' => $run['exit'], 'lines' => $lines] + $parts;
}


/**
 * Return the exit code of a run, and what it says about its code.
 *
 * @param  array{exit:int,before:list<string>,after:list<string>}  $run  As introductions() returns it.
 * @param  string  $when  before or after.
 * @return array{0:int,1:list<string>}
 * @throws \CitOmni\Testing\Tests\Support\CheckFailed  Unless the code comes after the four other facts.
 */
function codeOf(array $run, string $when = 'before'): array {
	$heading = 'code as git saw it before the first suite' . ($when === 'before' ? ':' : ', and after the last where that differs:');
	check(($run[$when][4] ?? '') === $heading, 'No code after the other facts: ' . \json_encode($run[$when]));

	return [$run['exit'], \array_slice($run[$when], 5)];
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
 * Put the same time in the place of every time in the output of a run.
 *
 * @param  string  $out
 * @return string
 */
function withFixedTimes(string $out): string {
	// The times in the list are aligned, so each takes seven characters, whatever it is.
	return \preg_replace(['/^[ \d]{3}\d\.\d\d(?= s  )/m', '/ in ' . RUN_TIME . '$/m'], ['   N.NN', ' in N.NN s'], $out);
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
	[, $lines] = run($root, variables: ['CITOMNI_TEST_PARALLEL' => 'x']);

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

	same([0, [...$suite('home/database.php'), ...$suite('citomni/one c/run.php'), ...$suite('citomni/one b/database.php'), ...$suite('citomni/two b/run.php'), '== packages without suites', 'citomni/none', '== total (4 suites)', '4 passed, 0 failed, 0 skipped']], run($root, variables: ['CITOMNI_TEST_VENDOR' => '/elsewhere']));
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

test('A run with arguments does not run tests/vendors.php', function (): void {
	$suite = says("PASS a\n1 passed, 0 failed");
	$root = app(['home/run.php' => $suite, 'vendors.php' => 'touch(__DIR__ . "/has-run"); return ["acme"];'], ['citomni/one' => ['a/run.php' => $suite]]);

	same([0, ['== home/run.php', '== citomni/one a/run.php', '== total (2 suites)']], headings($root, ['app', 'citomni/one']));
	check(!\file_exists($root . '/tests/has-run'), 'The file has been run');
});


// -- 4. Times ----------------------------------------------------

test('A run ends with the time of each suite, also of one that fails, is skipped or ends without totals, and with its own', function (): void {
	$root = app([
		'b/run.php'      => says("PASS b\n1 passed, 0 failed"),
		'a/run.php'      => says('0 passed, 1 failed', 1),
		'a/database.php' => 'exit(3);',
	], ['citomni/one' => ['c/run.php' => says("SKIP c: Reason\n0 passed, 0 failed, 1 skipped")], 'citomni/none' => []]);
	$out = withFixedTimes(runPhp($root . '/tests/run.php', [], environment())['out']);

	// What the run says about itself has a case of its own.
	check(\str_ends_with(\preg_replace('/^== this run\n(?:.+\n)+\n/m', '', $out), <<<'TEXT'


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
	$out = runPhp($root . '/tests/run.php', [], environment())['out'];
	$measured = (\hrtime(true) - $start) / 1e9;

	check(\preg_match('~^ *([\d.]+) s  a/run\.php\n *([\d.]+) s  b/run\.php\n(?:.*\n)*== total \(2 suites\) in (?:(\d+) min )?([\d.]+) s$~m', $out, $m) === 1, 'Not three times: ' . \json_encode($out));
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


// -- 5. What a run says about itself -----------------------------

test('A run says before the first suite and above the totals when it started, on what, what was asked for and on which code', function (): void {
	$root = app(['home/run.php' => says("PASS a\n1 passed, 0 failed")], ['citomni/one' => ['b/run.php' => says("PASS b\n1 passed, 0 failed")], 'citomni/none' => []]);
	put($root, 'composer.json', '{"name": "acme/site"}');
	$app = commit($root);
	$from = \time();
	// Another timezone than UTC, so a local time stands out.
	$out = withFixedTimes(runPhp($root . '/tests/run.php', [], environment(), ['date.timezone' => 'Asia/Tokyo'])['out']);

	check(\preg_match('/^started: (\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ)$/m', $out, $m) === 1, 'No start in UTC: ' . \json_encode($out));
	$started = (new \DateTimeImmutable($m[1]))->getTimestamp();
	check($started >= $from && $started <= \time(), 'Not the time of the start: ' . $m[1]);

	$php = \PHP_VERSION;
	$system = \preg_replace('/ ' . \preg_quote(\php_uname('n'), '/') . '/', '', \php_uname(), 1);
	$facts = "started: {$m[1]}\nPHP: {$php}\nsystem: {$system}\nasked for: every suite of the app and of its packages";
	$code = "  acme/site@{$app['commit']}: clean, tree {$app['tree']}\n  citomni/none: no checkout of its own\n  citomni/one: no checkout of its own";

	check($out === <<<TEXT
		== this run
		{$facts}
		code as git saw it before the first suite:
		{$code}

		== home/run.php
		PASS a
		1 passed, 0 failed

		== citomni/one b/run.php
		PASS b
		1 passed, 0 failed

		== time of each suite
		   N.NN s  home/run.php
		   N.NN s  citomni/one b/run.php

		== packages without suites
		citomni/none

		== this run
		{$facts}
		code as git saw it before the first suite, and after the last where that differs:
		{$code}

		== total (2 suites) in N.NN s
		2 passed, 0 failed, 0 skipped

		TEXT, 'Another output: ' . \json_encode($out));
});

test('A changed working copy has the number of its changed and untracked files instead of a tree, also when its config hides them', function (): void {
	$root = repository(['a/run.php' => says("PASS a\n1 passed, 0 failed")]);

	foreach (['composer.json' => '{"name": "acme/shop"}', '.gitignore' => '/ignored/', 'changed.txt' => '1', 'deleted.txt' => '1'] as $path => $content) {
		put($root, $path, $content);
	}

	$code = commit($root);
	put($root, 'ignored/file.txt', '1');
	same([0, ["  acme/shop@{$code['commit']}: clean, tree {$code['tree']}"]], codeOf(introductions($root)));

	git($root, 'config', 'status.showUntrackedFiles', 'no');
	put($root, 'new/one.txt', '1');
	same([0, ["  acme/shop@{$code['commit']}: 0 changed, 1 untracked"]], codeOf(introductions($root)));

	put($root, 'changed.txt', '2');
	\unlink($root . '/deleted.txt');
	put($root, 'staged.txt', '1');
	git($root, 'add', 'staged.txt');
	put($root, 'new/two.txt', '1');
	same([0, ["  acme/shop@{$code['commit']}: 3 changed, 2 untracked"]], codeOf(introductions($root)));
});

test('A repository without a commit says so, with its files', function (): void {
	$root = repository(['a/run.php' => says("PASS a\n1 passed, 0 failed")]);
	put($root, 'composer.json', '{"name": "acme/shop"}');
	git($root, 'init', '-q');
	git($root, 'add', 'composer.json');

	same([0, ['  acme/shop: no commit yet, 1 changed, 2 untracked']], codeOf(introductions($root)));
});

test('Code that changes during the run stands at the end as it was before the first suite and after the last, and the run passes', function (): void {
	$beside = tempDir();

	foreach (['one', 'two'] as $name) {
		put($beside, 'citomni/' . $name . '/composer.json', '{"name": "citomni/' . $name . '"}');
		$codes[$name] = commit($beside . '/citomni/' . $name);
	}

	$root = repository([
		'a/run.php' => 'file_put_contents(dirname(__DIR__, 2) . "/file.txt", "2"); ' . says("PASS a\n1 passed, 0 failed"),
		'b/run.php' => 'exec("git -C " . escapeshellarg(getenv("CITOMNI_TEST_VENDOR") . "/citomni/one") . " commit -q --allow-empty -m Later"); ' . says("PASS b\n1 passed, 0 failed"),
	]);
	put($root, 'composer.json', '{"name": "citomni/shop"}');
	put($root, 'file.txt', '1');
	$code = commit($root);
	$run = introductions($root, variables: ['CITOMNI_TEST_VENDOR' => $beside]);
	$later = \substr(git($beside . '/citomni/one', 'rev-parse', 'HEAD'), 0, 12);

	$one = "citomni/one@{$codes['one']['commit']}: clean, tree {$codes['one']['tree']}";
	$two = "citomni/two@{$codes['two']['commit']}: clean, tree {$codes['two']['tree']}";
	$shop = "citomni/shop@{$code['commit']}: clean, tree {$code['tree']}";

	check($later !== $codes['one']['commit'], 'The suite has made no commit');
	same([0, ['  ' . $shop, '  ' . $one, '  ' . $two]], codeOf($run));
	same([0, [
		'  ' . $shop,
		"    after the last suite: citomni/shop@{$code['commit']}: 1 changed, 0 untracked",
		'  ' . $one,
		"    after the last suite: citomni/one@{$later}: clean, tree {$codes['one']['tree']}",
		'  ' . $two,
	]], codeOf($run, 'after'));
	same([0, ['2 passed, 0 failed, 0 skipped']], [$run['exit'], \array_slice($run['lines'], -1)]);
});

test('A package that is no checkout of its own says so, and does not have the commit of the app around it', function (): void {
	$suite = says("PASS a\n1 passed, 0 failed");
	$root = app(['home/run.php' => $suite], ['citomni/copy' => ['a/run.php' => $suite], 'citomni/damaged' => []]);
	// Git passes over a directory .git without a repository in it.
	\mkdir($root . '/vendor/citomni/damaged/.git');
	put($root, 'composer.json', '{"name": "acme/site"}');
	put($root, '.gitignore', '/vendor/');
	$app = commit($root);

	$checkout = tempDir();
	put($checkout, 'composer.json', '{"name": "citomni/linked"}');
	$linked = commit($checkout);
	linkTo($checkout, $root . '/vendor/citomni/linked');

	same([0, [
		"  acme/site@{$app['commit']}: clean, tree {$app['tree']}",
		'  citomni/copy: no checkout of its own',
		'  citomni/damaged: no checkout of its own',
		"  citomni/linked@{$linked['commit']}: clean, tree {$linked['tree']}",
	]], codeOf(introductions($root)));
});

test('Without git, and when git fails, the code says so, and the run ends as it does otherwise', function (): void {
	$root = repository(['a/run.php' => says("PASS a\n1 passed, 0 failed")]);
	put($root, 'composer.json', '{"name": "acme/shop"}');
	commit($root);
	$run = introductions($root, variables: ['PATH' => tempDir()]);

	same([0, ['  acme/shop: git cannot be started']], codeOf($run));
	same(['== a/run.php', 'PASS a', '1 passed, 0 failed'], \array_slice($run['lines'], 0, 3));
	same([0, ['1 passed, 0 failed, 0 skipped']], [$run['exit'], \array_slice($run['lines'], -1)]);

	put($root, '.git/config', '[broken');
	$run = introductions($root);
	check(\count($run['before']) === 6 && \preg_match('/^  acme\/shop: git failed: .*config/', $run['before'][5]) === 1, 'Not what git says: ' . \json_encode($run['before']));
	same([0, ['1 passed, 0 failed, 0 skipped']], [$run['exit'], \array_slice($run['lines'], -1)]);
});

test('A run does not wait for a git that does not answer in time, and the line says so', function (): void {
	$root = tempDir();
	put($root, 'file.txt', '1');
	put($root, '.gitattributes', 'file.txt filter=slow');
	commit($root);
	// Git asks the filter whether a file with another time than in the index has changed.
	git($root, 'config', 'filter.slow.clean', 'sleep 4; cat');
	\touch($root . '/file.txt', \time() - 60);
	$start = \hrtime(true);
	// A run waits for half a minute, which would hold the suite up, so the case calls what asks git.
	$answers = (new \ReflectionMethod(Checkout::class, 'git'))->invoke(null, [$root => ['status']], 0.5);

	check($answers === [$root => [false, 'git does not answer']], 'Another answer: ' . \json_encode($answers));
	check(\hrtime(true) - $start < 3_500_000_000, 'It took as long as git');
});

test('A process that has not ended by its deadline is killed', function (): void {
	$process = \proc_open([\PHP_BINARY, '-n', '-r', 'sleep(10);'], [['null'], ['null'], ['null']], $pipes);
	$start = \hrtime(true);
	$exit = (new \ReflectionMethod(Checkout::class, 'await'))->invoke(null, $process, $start / 1e9);
	// Waits until the process has ended, whatever ended it.
	\proc_close($process);

	check($exit === null && \hrtime(true) - $start < 5_000_000_000, 'The process went on');
});

test('A run leaves the index of a repository as it is, and does not start what core.fsmonitor names', function (): void {
	$root = repository(['a/run.php' => says("PASS a\n1 passed, 0 failed")]);
	put($root, 'file.txt', '1');
	$code = commit($root);
	$marker = tempDir() . '/started';
	git($root, 'config', 'core.fsmonitor', "echo >'" . $marker . "'; false");
	// The index has another time for the file, which a status writes into it when it may.
	\touch($root . '/file.txt', \time() - 60);
	$index = \hash_file('sha256', $root . '/.git/index');

	same([0, ['  ' . \basename($root) . "@{$code['commit']}: clean, tree {$code['tree']}"]], codeOf(introductions($root)));
	check(\hash_file('sha256', $root . '/.git/index') === $index, 'The index has been written');
	check(!\file_exists($marker), 'core.fsmonitor has been run');
});

test('The variables of a git hook, and what git writes besides its answer, do not change what a run says about its code', function (): void {
	$root = repository(['a/run.php' => says("PASS a\n1 passed, 0 failed")]);
	put($root, 'composer.json', '{"name": "acme/shop"}');
	$code = commit($root);
	$other = tempDir();
	put($other, 'other.txt', '1');
	commit($other);

	foreach ([['GIT_DIR' => $other . '/.git', 'GIT_WORK_TREE' => $other], ['GIT_INDEX_FILE' => $other . '/.git/index'], ['GIT_TRACE' => '1', 'GIT_TRACE2' => '1']] as $variables) {
		same([0, ["  acme/shop@{$code['commit']}: clean, tree {$code['tree']}"]], codeOf(introductions($root, variables: $variables)));
	}
});


// -- 6. Which code a run names -----------------------------------

test('A run of a package names the packages of citomni and of its own vendor in CITOMNI_TEST_VENDOR, and neither itself again nor what is no package', function (): void {
	$beside = tempDir();

	foreach ([
		'acme/blog'       => '{"name": "acme/blog", "type": "library"}',
		'acme/shop'       => '{"name": "acme/shop"}',
		'acme/site'       => '{"name": "acme/site", "type": "project"}',
		'citomni/kernel'  => '{}',
		'citomni/renamed' => '{"name": "citomni/other"}',
		'citomni/@eaDir'  => '{}',
		'other/package'   => '{"name": "other/package"}',
	] as $place => $composer) {
		put($beside, $place . '/composer.json', $composer);
	}

	put($beside, 'citomni/docs/README.md', '# No package');
	$root = repository(['a/run.php' => says("PASS a\n1 passed, 0 failed")]);
	put($root, 'composer.json', '{"name": "acme/shop"}');
	$run = introductions($root, variables: ['CITOMNI_TEST_VENDOR' => $beside]);

	check($run['before'][3] === 'asked for: every suite of the package', 'Not what was asked for: ' . $run['before'][3]);
	same([0, ['  acme/shop: no checkout of its own', '  acme/blog: no checkout of its own', '  citomni/kernel: no checkout of its own', '  citomni/other: no checkout of its own']], codeOf($run));
});

test('A run of an app says what was asked for, and names the packages of that and every other in vendor/ that is a checkout', function (): void {
	$suite = ['a/run.php' => says("PASS a\n1 passed, 0 failed")];
	$root = app(['home/run.php' => $suite['a/run.php']], ['acme/blog' => [], 'acme/shop' => $suite, 'citomni/one' => $suite, 'citomni/two' => $suite]);
	put($root, 'composer.json', '{"name": "acme/site"}');
	$lines = ['acme/site' => '  acme/site: no checkout of its own', 'acme/shop' => '  acme/shop: no checkout of its own', 'citomni/one' => '  citomni/one: no checkout of its own'];

	foreach (['acme/blog', 'citomni/two'] as $checkout) {
		$code = commit($root . '/vendor/' . $checkout);
		$lines[$checkout] = "  {$checkout}@{$code['commit']}: clean, tree {$code['tree']}";
	}

	foreach ([
		'every suite of the app and of its packages' => [[], ['acme/site', 'acme/blog', 'citomni/one', 'citomni/two']],
		'app' => [['app'], ['acme/site', 'acme/blog', 'citomni/two']],
		'citomni/two acme/shop' => [['citomni/two', 'acme/shop'], ['acme/site', 'acme/blog', 'acme/shop', 'citomni/two']],
	] as $asked => [$arguments, $names]) {
		$run = introductions($root, $arguments);

		check($run['before'][3] === 'asked for: ' . $asked, 'Not what was asked for: ' . $run['before'][3]);
		same([0, \array_map(static fn(string $name): string => $lines[$name], $names)], codeOf($run));
	}

	// What is not installed fails the run, and is no code that it could be about.
	same([1, [$lines['acme/site'], $lines['acme/blog'], $lines['citomni/two']]], codeOf(introductions($root, ['app', 'citomni/gone'])));
});

done();
