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

/*
 * HTTPS server of the chromium suite, not a suite of its own: Serves one page over TLS with a
 * self-signed certificate that it makes for the run. The suite ends it.
 *
 * Usage:
 *   php tests/chromium/https.php DIR
 *
 * Notes:
 * - Writes DIR/ready.json when it listens, with port and spki, the base64 SHA-256 of the
 *   certificate's SubjectPublicKeyInfo.
 */

if (\PHP_SAPI !== 'cli') {
	throw new \RuntimeException('CLI only.');
}

\set_error_handler(static function (int $errno, string $errstr, string $errfile, int $errline): bool {
	throw new \ErrorException($errstr, 0, $errno, $errfile, $errline);
});

require \dirname(__DIR__) . '/bootstrap.php';

$dir = $argv[1];


// -- 1. Certificate ----------------------------------------------

// PHP for Windows ships the openssl.cnf that key generation needs, but OpenSSL does not look for
// it there. Elsewhere OpenSSL finds its own.
$cnf = \dirname(\PHP_BINARY) . '/extras/ssl/openssl.cnf';
$options = ['digest_alg' => 'sha256', 'private_key_bits' => 2048, 'private_key_type' => \OPENSSL_KEYTYPE_RSA]
	+ (\PHP_OS_FAMILY === 'Windows' && \is_file($cnf) ? ['config' => $cnf] : []);

$key = \openssl_pkey_new($options);
$csr = $key === false ? false : \openssl_csr_new(['commonName' => '127.0.0.1'], $key, $options);
$cert = $csr === false ? false : \openssl_csr_sign($csr, null, $key, 1, $options);

if ($cert === false || !\openssl_x509_export($cert, $certPem) || !\openssl_pkey_export($key, $keyPem, null, $options)) {
	\fwrite(\STDERR, 'Cannot make a certificate: ' . \openssl_error_string() . "\n");
	exit(1);
}
\file_put_contents($dir . '/server.pem', $certPem . $keyPem);
$spki = \base64_decode((string)\preg_replace('/-----[^-]+-----|\s+/', '', \openssl_pkey_get_details($key)['key']));


// -- 2. Server ---------------------------------------------------

// A server of PHP asks for a client certificate unless verify_peer is false.
$context = \stream_context_create(['ssl' => ['local_cert' => $dir . '/server.pem', 'verify_peer' => false]]);
$server = \stream_socket_server('tcp://127.0.0.1:0', $errno, $error, \STREAM_SERVER_BIND | \STREAM_SERVER_LISTEN, $context);
$port = (int)\substr((string)\strrchr((string)\stream_socket_get_name($server, false), ':'), 1);

\file_put_contents($dir . '/ready.tmp', \json_encode(['port' => $port, 'spki' => \base64_encode(\hash('sha256', $spki, true))], \JSON_THROW_ON_ERROR));
\rename($dir . '/ready.tmp', $dir . '/ready.json');

// A browser that refuses the certificate, or opens a connection that it never uses, makes these
// calls warn. Neither is a fault of the server.
\set_error_handler(static fn(): bool => true);

// The deadline ends a server whose suite was killed before it could end it.
$deadline = \time() + 60;

while (\time() < $deadline) {
	$client = \stream_socket_accept($server, 5);
	if ($client === false) {
		continue;
	}
	\stream_set_timeout($client, 2);
	if (\stream_socket_enable_crypto($client, true, \STREAM_CRYPTO_METHOD_TLS_SERVER) === true && \fread($client, 8192) !== '') {
		\fwrite($client, "HTTP/1.1 200 OK\r\nContent-Type: text/html\r\nContent-Length: 21\r\nConnection: close\r\n\r\n<title>Secure</title>");
	}
	\fclose($client);
}
