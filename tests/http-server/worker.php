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

/*
 * Worker process of the http-server suite, not a suite of its own: Starts a server, prints its
 * port and ends without stopping it.
 *
 * Usage:
 *   php tests/http-server/worker.php APP_DIR return|throw
 *
 * Notes:
 * - With throw, it ends through an exception that nothing catches.
 */

if (\PHP_SAPI !== 'cli') {
	throw new \RuntimeException('CLI only.');
}

\set_error_handler(static function (int $errno, string $errstr, string $errfile, int $errline): bool {
	throw new \ErrorException($errstr, 0, $errno, $errfile, $errline);
});

require \dirname(__DIR__) . '/bootstrap.php';

$server = HttpServer::start($argv[1]);
\fwrite(\STDOUT, 'port=' . $server->port . ' answers=' . (answers($server->port) ? 'yes' : 'no') . "\n");

if ($argv[2] === 'throw') {
	throw new \LogicException('The worker ends here.');
}
