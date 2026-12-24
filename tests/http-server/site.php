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

/*
 * Front controller of the app that the http-server suite serves. Not a suite.
 *
 * Reports the request as JSON. /headers sends a header twice, /chunked sends a body in three
 * chunks, and /log writes a line to stdout and one to stderr.
 */

$path = \parse_url($_SERVER['REQUEST_URI'], \PHP_URL_PATH);

if ($path === '/headers') {
	\header('X-Twice: one');
	\header('X-Twice: two', false);
	\http_response_code(202);
}

if ($path === '/log') {
	\file_put_contents('php://stdout', "A line on stdout\n");
	\file_put_contents('php://stderr', "A line on stderr\n");
}

if ($path === '/chunked') {
	\header('Transfer-Encoding: chunked');
	echo "6\r\nHello \r\nA\r\nchunked wo\r\n3\r\nrld\r\n0\r\n\r\n";
	exit;
}

echo \json_encode([
	'method'  => $_SERVER['REQUEST_METHOD'],
	'uri'     => $_SERVER['REQUEST_URI'],
	'host'    => $_SERVER['HTTP_HOST'],
	'test'    => $_SERVER['HTTP_X_TEST'] ?? null,
	'body'    => \file_get_contents('php://input'),
	'app'     => \basename(\dirname(__DIR__)),
	'version' => \PHP_VERSION,
	'ini'     => \php_ini_loaded_file(),
	'memory'  => \ini_get('memory_limit'),
], \JSON_THROW_ON_ERROR);
