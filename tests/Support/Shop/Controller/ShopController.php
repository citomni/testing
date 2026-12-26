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

namespace CitOmni\Testing\Tests\Support\Shop\Controller;

use CitOmni\Kernel\Controller\BaseController;

/**
 * ShopController: HTTP adapter of the package acme/shop, which the suite of TestApp puts in an app.
 */
class ShopController extends BaseController {

	/**
	 * Show the price of an item.
	 *
	 * @return void
	 */
	public function item(): void {
		$this->app->tplEngine->render('item.html@acme/shop', ['price' => $this->app->prices->of('chair'), 'currency' => $this->app->cfg->shop->currency]);
	}


	/**
	 * Fail as a page with a mistake in it does.
	 *
	 * @return never
	 * @throws \LogicException  Always.
	 */
	public function broken(): never {
		throw new \LogicException('Out of chairs.');
	}


	/**
	 * Answer with the name of the database that the app uses.
	 *
	 * @return never
	 */
	public function database(): never {
		$this->app->response->text((string)$this->app->db->fetchValue('SELECT DATABASE()'));
	}


}
