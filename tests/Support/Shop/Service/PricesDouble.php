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

/**
 * PricesDouble: Test double for the prices of the package acme/shop, with one price for everything.
 *
 * The service options hold the price: price.
 */
class PricesDouble extends Prices {

	/**
	 * Return the price of every item.
	 *
	 * @param  string  $item
	 * @return int
	 */
	public function of(string $item): int {
		return $this->options['price'];
	}


}
