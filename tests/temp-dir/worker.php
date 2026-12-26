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

use CitOmni\Testing\HttpServer;
use CitOmni\Testing\TempDir;

/*
 * Worker process of the temp-dir suite, not a suite of its own: Makes a directory, serves an app
 * from it, and ends without stopping the server or removing the directory. Its last shutdown
 * function prints the path and whether the directory was still there.
 *
 * Usage:
 *   php tests/temp-dir/worker.php return|throw
 */

if (\PHP_SAPI !== 'cli') {
	throw new \RuntimeException('CLI only.');
}

\set_error_handler(static function (int $errno, string $errstr, string $errfile, int $errline): bool {
	throw new \ErrorException($errstr, 0, $errno, $errfile, $errline);
});

require \dirname(__DIR__) . '/bootstrap.php';

$directory = TempDir::create('testing_worker');
\mkdir($directory . '/public');
\file_put_contents($directory . '/public/index.php', '<?php echo "Served";');
// Holds server.log in the directory open until it stops.
HttpServer::start($directory);
\register_shutdown_function(static function () use ($directory): void {
	\fwrite(\STDOUT, "\ndirectory={$directory} " . (\is_file($directory . '/server.log') ? 'was there at the end' : 'was gone too early') . "\n");
});

if ($argv[1] === 'throw') {
	throw new \RuntimeException('The end that the suite asked for.');
}
