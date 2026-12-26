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
 * Cfg of the app that the test-app suite gives to TestApp as files.
 */

return [
	'locale' => ['language' => 'en', 'icu_locale' => 'en_GB', 'timezone' => 'Europe/Copenhagen'],
	'shop'   => ['currency' => 'EUR', 'vat' => 20],
];
