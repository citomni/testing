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
 * Worker process of the test-database suite, not a suite of its own: Creates a database with a
 * table, prints its name and ends without dropping it. When the server refuses it, prints the code
 * of the server and ends with what TestDatabase throws.
 *
 * Usage:
 *   php tests/test-database/worker.php return|throw
 */

if (\PHP_SAPI !== 'cli') {
	throw new \RuntimeException('CLI only.');
}

\set_error_handler(static function (int $errno, string $errstr, string $errfile, int $errline): bool {
	throw new \ErrorException($errstr, 0, $errno, $errfile, $errline);
});

require \dirname(__DIR__) . '/bootstrap.php';

try {
	$database = TestDatabase::create('testing_worker');
} catch (\RuntimeException $e) {
	\fwrite(\STDOUT, 'code=' . $e->getPrevious()?->getCode() . "\n");

	throw $e;
}

$database->import('CREATE TABLE a (id INT)');
\fwrite(\STDOUT, 'database=' . $database->name . (TestDatabase::connect()->query("SHOW DATABASES LIKE '" . $database->name . "'")->num_rows === 1 ? ' is there' : ' is missing') . "\n");

if ($argv[1] === 'throw') {
	throw new \RuntimeException('The end that the suite asked for.');
}
