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

use CitOmni\Infrastructure\Boot\Registry as InfrastructureRegistry;
use CitOmni\Testing\TestApp;
use CitOmni\Testing\TestDatabase;
use CitOmni\Testing\Tests\Support\Shop\Boot\Registry as ShopRegistry;

/*
 * Database suite for TestApp: The db service of an app on a database of TestDatabase.
 *
 * Usage:
 *   php tests/test-app/database.php
 *
 * Notes:
 * - Needs citomni/http, citomni/infrastructure and citomni/kernel in CITOMNI_TEST_VENDOR, and is
 *   skipped without them.
 * - Needs the server and the user that the README of the package describes, and fails without them.
 */

if (\PHP_SAPI !== 'cli') {
	throw new \RuntimeException('CLI only.');
}

\set_error_handler(static function (int $errno, string $errstr, string $errfile, int $errline): bool {
	if ((\error_reporting() & $errno) === 0) {
		return false;
	}

	throw new \ErrorException($errstr, 0, $errno, $errfile, $errline);
});

require \dirname(__DIR__) . '/bootstrap.php';

skipWithout('citomni/http', 'citomni/infrastructure', 'citomni/kernel');


$database = TestDatabase::create('testing_test_app');
$testApp = new TestApp(tempDir() . '/app', [InfrastructureRegistry::class, ShopRegistry::class], ['db' => ['name' => 'another', 'statement_cache_limit' => 1]], database: $database, files: __DIR__ . '/app');

test('The db service uses the database, in the process of the suite and in a web server', function () use ($testApp, $database): void {
	$app = $testApp->app();
	$response = $testApp->serve(__DIR__ . '/../autoload.php')->request('GET', '/database.html');

	check($app->db->fetchValue('SELECT DATABASE()') === $database->name, 'Wrong database in the process of the suite');
	check($response['body'] === $database->name, 'Wrong database in the web server: ' . \json_encode([$response, $testApp->errors()]));
	check($app->cfg->db->statement_cache_limit === 1, 'The rest of the cfg of the suite is gone');
});

test('The cfg of one App does not lead its db service to another database', function () use ($testApp, $database): void {
	$app = $testApp->app(['db' => ['name' => 'another', 'statement_cache_limit' => 2]]);

	check($app->db->fetchValue('SELECT DATABASE()') === $database->name, 'Wrong database');
	check($app->cfg->db->statement_cache_limit === 2, 'The rest of the cfg is gone');
});

test('No file of the app holds the password', function () use ($testApp): void {
	$password = (string)\getenv('CITOMNI_TEST_PASSWORD');

	if ($password === '') {
		$file = (string)\file_get_contents($testApp->root . '/var/secrets/app.secret.dev.php');
		check(\str_contains($file, "getenv('CITOMNI_TEST_PASSWORD')"), 'The file of secrets does not read the environment: ' . $file);

		return;
	}

	foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($testApp->root, \FilesystemIterator::SKIP_DOTS)) as $entry) {
		check(!\str_contains((string)\file_get_contents($entry->getPathname()), $password), 'The password is in ' . $entry->getPathname());
	}
});

done();
