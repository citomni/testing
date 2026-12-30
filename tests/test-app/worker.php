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

use CitOmni\Testing\TestApp;

/*
 * Worker process of the test-app suite, not a suite of its own: Serves an app whose autoloader does
 * not load citomni/http, and prints as JSON what comes of a request to it. The suite starts it with
 * a php.ini of its own, because a server gets the php.ini of the process that starts it.
 *
 * Usage:
 *   php -c INI tests/test-app/worker.php DIR
 */

if (\PHP_SAPI !== 'cli') {
	throw new \RuntimeException('CLI only.');
}

\set_error_handler(static function (int $errno, string $errstr, string $errfile, int $errline): bool {
	throw new \ErrorException($errstr, 0, $errno, $errfile, $errline);
});

require \dirname(__DIR__) . '/bootstrap.php';

[, $dir] = $argv;
\file_put_contents($dir . '/autoload.php', "<?php\n");

$testApp = new TestApp($dir . '/app', []);
$server = $testApp->serve($dir . '/autoload.php');
$response = $server->request('GET', '/');

\fwrite(\STDOUT, \json_encode([
	'ini'    => \php_ini_loaded_file(),
	'status' => $response['status'],
	'body'   => $response['body'],
	'errors' => $testApp->errors(),
	'log'    => $server->logTail(),
], \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES) . "\n");
