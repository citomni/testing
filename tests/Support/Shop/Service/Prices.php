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

namespace CitOmni\Testing\Tests\Support\Shop\Service;

use CitOmni\Kernel\Service\BaseService;

/**
 * Prices: Service with the prices of the package acme/shop, which the suite of TestApp puts in an app.
 */
class Prices extends BaseService {

	/**
	 * Return the price of an item, with VAT.
	 *
	 * @param  string  $item
	 * @return int
	 */
	public function of(string $item): int {
		return (int)(100 * (1 + $this->app->cfg->shop->vat / 100));
	}


}
