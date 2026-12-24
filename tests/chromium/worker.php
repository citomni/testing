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

use CitOmni\Testing\Chromium;

/*
 * Worker process of the chromium suite, not a suite of its own: Starts a browser, prints its
 * DevTools port and ends without closing it, or prints why no browser starts.
 *
 * Usage:
 *   php tests/chromium/worker.php DIR
 */

if (\PHP_SAPI !== 'cli') {
	throw new \RuntimeException('CLI only.');
}

\set_error_handler(static function (int $errno, string $errstr, string $errfile, int $errline): bool {
	throw new \ErrorException($errstr, 0, $errno, $errfile, $errline);
});

require \dirname(__DIR__) . '/bootstrap.php';

try {
	Chromium::start($argv[1]);
} catch (\RuntimeException $e) {
	\fwrite(\STDOUT, 'failed: ' . $e->getMessage() . "\n");
	exit(3);
}

$port = devToolsPort($argv[1]);
\fwrite(\STDOUT, 'port=' . $port . ' answers=' . (answers($port) ? 'yes' : 'no') . "\n");
