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
 * Cfg of the app that the test-app suite gives to TestApp as files, in the file that the kernel
 * reads last. The cfg of the suite and its database have to win over it.
 */

return [
	'db'   => ['name' => 'another'],
	'shop' => ['receipts' => \CITOMNI_APP_PATH . '/var/receipts', 'root' => \dirname(__DIR__), 'stock' => 4, 'vat' => 30],
];
