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

use CitOmni\Testing\TestDatabase;

/*
 * Database suite for TestDatabase: Databases that it creates and drops on a real MySQL or MariaDB
 * server, and what it says when the server refuses it.
 *
 * Usage:
 *   php tests/test-database/database.php
 *
 * Notes:
 * - Needs the server and the user that the README of the package describes, and fails without them.
 */

if (\PHP_SAPI !== 'cli') {
	throw new \RuntimeException('CLI only.');
}

\set_error_handler(static function (int $errno, string $errstr, string $errfile, int $errline): bool {
	throw new \ErrorException($errstr, 0, $errno, $errfile, $errline);
});

require \dirname(__DIR__) . '/bootstrap.php';


/**
 * Run a query on a connection of its own and return the first column of its result.
 *
 * @param  string  $sql
 * @return list<string|null>
 */
function column(string $sql): array {
	return \array_column(TestDatabase::connect()->query($sql)->fetch_all(), 0);
}


test('create() makes an empty utf8mb4 database of its own and selects it', function (): void {
	$first = TestDatabase::create('testing_example');
	$second = TestDatabase::create('testing_example');
	$row = $first->connection->query('SELECT DATABASE(), @@character_set_connection, DEFAULT_CHARACTER_SET_NAME, DEFAULT_COLLATION_NAME, (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()) FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = DATABASE()')->fetch_row();

	check($row == [$first->name, 'utf8mb4', 'utf8mb4', 'utf8mb4_unicode_ci', 0], 'Wrong database: ' . \json_encode($row));
	check(\preg_match('/^citomni_test_testing_example_[0-9a-f]{12}$/D', $first->name) === 1 && $second->name !== $first->name, 'Wrong names: ' . $first->name . ', ' . $second->name);
});

test('create() takes only a name that fits', function (): void {
	foreach (['', 'Testing', 'testing-example', 'testing`; DROP', "testing\n", \str_repeat('x', 39)] as $name) {
		try {
			TestDatabase::create($name);
		} catch (\InvalidArgumentException) {
			continue;
		}

		check(false, 'Took ' . \json_encode($name));
	}

	check(\strlen(TestDatabase::create(\str_repeat('x', 38))->name) === 64, 'The longest name is not 64 characters');
});

test('import() runs every statement of a script, whatever it returns, and throws at the first that fails', function (): void {
	$database = TestDatabase::create('testing_example');
	$database->import("CREATE TABLE a (id INT); INSERT INTO a VALUES (1), (2);\nSELECT * FROM a; UPDATE a SET id = 3 WHERE id = 2;");
	check(column('SELECT id FROM ' . $database->name . '.a ORDER BY id') == [1, 3], 'The script did not run to its end');

	try {
		$database->import('INSERT INTO a VALUES (4); INSERT INTO missing VALUES (1); INSERT INTO a VALUES (5)');
	} catch (\mysqli_sql_exception $e) {
		check(\str_contains($e->getMessage(), 'missing'), 'Wrong message: ' . $e->getMessage());
		check(column('SELECT id FROM ' . $database->name . '.a ORDER BY id') == [1, 3, 4], 'The script went on after the failure');

		return;
	}

	check(false, 'Nothing was thrown');
});

test('connect() opens a second connection, and says which database is missing', function (): void {
	$database = TestDatabase::create('testing_example');
	$database->import('CREATE TABLE a (id INT); INSERT INTO a VALUES (7)');
	$other = TestDatabase::connect($database->name);

	check($other !== $database->connection && $other->query('SELECT id FROM a')->fetch_row()[0] == 7, 'The second connection reads nothing');

	try {
		TestDatabase::connect('citomni_test_missing');
	} catch (\RuntimeException $e) {
		// 1049 is an unknown database. The server says so in the language it is set to.
		check($e->getPrevious()?->getCode() === 1049 && \str_contains($e->getMessage(), 'citomni_test_missing'), 'Wrong failure: ' . $e->getMessage());

		return;
	}

	check(false, 'Nothing was thrown');
});

test('drop() drops the database and no other, and a second call does nothing', function (): void {
	$first = TestDatabase::create('testing_example');
	$second = TestDatabase::create('testing_example');
	$left = static fn(): array => \array_values(\array_intersect([$first->name, $second->name], column('SHOW DATABASES')));
	check($left() === [$first->name, $second->name], 'There were not two databases');

	foreach ([1, 2] as $call) {
		$first->drop();
		check($left() === [$second->name], 'Left after call ' . $call . ': ' . \json_encode($left()));
	}
});

test('A database that is left behind is dropped when the suite ends, also through an uncaught exception', function (): void {
	foreach (['return' => 0, 'throw' => 255] as $end => $exit) {
		$worker = runPhp(__DIR__ . '/worker.php', [$end]);

		check($worker['exit'] === $exit && \preg_match('/^database=(\S+) is there$/m', $worker['out'], $m) === 1, "The worker failed ({$end}): " . $worker['out']);
		check(!\in_array($m[1], column('SHOW DATABASES'), true), "The database is still there after the worker ended ({$end})");
	}
});

test('A server that refuses the user is named with the user, and the password is not', function (): void {
	$password = 'wrong-' . \bin2hex(\random_bytes(6));
	// PHP writes the message of the uncaught exception, and only where the php.ini lets it.
	$worker = runPhp(__DIR__ . '/worker.php', ['return'], ['CITOMNI_TEST_PASSWORD' => $password] + \getenv(), ['display_errors' => '1', 'error_reporting' => '-1']);

	// 1045 is a refused user, and not a server that does not answer. The server says so in the language it is set to.
	check($worker['exit'] !== 0 && \preg_match('/^code=1045$/m', $worker['out']) === 1, 'Wrong failure: ' . $worker['out']);
	check(\str_contains($worker['out'], 'Cannot connect to the test server as citomni_test@127.0.0.1:3306: '), 'Wrong message: ' . $worker['out']);
	check(!\str_contains($worker['out'], $password), 'The output holds the password');
});

done();
