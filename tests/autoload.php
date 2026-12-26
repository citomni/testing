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
 * Class loading for the suites and for the apps that they serve, not a suite of its own.
 *
 * tests/bootstrap.php requires this file, and so does an app of the test-app suite, which runs in
 * PHP's built-in web server and inherits CITOMNI_TEST_VENDOR from the suite.
 */

\spl_autoload_register(static function (string $class): void {
	static $roots = null;
	if ($roots === null) {
		// Longest prefix first: CitOmni\Testing\Tests\ is also under CitOmni\Testing\.
		$roots = [
			'CitOmni\\Testing\\Tests\\' => __DIR__ . '/',
			'CitOmni\\Testing\\'        => __DIR__ . '/../src/',
		];

		// Other packages load only from CITOMNI_TEST_VENDOR, which holds them as <vendor>/<name>.
		$vendor = (string)\getenv('CITOMNI_TEST_VENDOR');
		if ($vendor !== '') {
			$roots += [
				'CitOmni\\Http\\'           => $vendor . '/citomni/http/src/',
				'CitOmni\\Infrastructure\\' => $vendor . '/citomni/infrastructure/src/',
				'CitOmni\\Kernel\\'         => $vendor . '/citomni/kernel/src/',
			];
		}
	}

	foreach ($roots as $prefix => $dir) {
		if (\str_starts_with($class, $prefix)) {
			$file = $dir . \str_replace('\\', '/', \substr($class, \strlen($prefix))) . '.php';
			if (\is_file($file)) {
				require $file;
			}
			return;
		}
	}
});
