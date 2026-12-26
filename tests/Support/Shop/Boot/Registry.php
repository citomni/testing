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

namespace CitOmni\Testing\Tests\Support\Shop\Boot;

use CitOmni\Testing\Tests\Support\Shop\Controller\ShopController;
use CitOmni\Testing\Tests\Support\Shop\Service\Prices;

/**
 * Registry: Provider definition of the package acme/shop, which the suite of TestApp puts in an app.
 *
 * Declares one of each thing that an app takes from a package: a service, cfg, a template layer
 * and routes.
 */
final class Registry {

	/** Services for HTTP and CLI. */
	public const array MAP_COMMON = [
		'prices' => Prices::class,
	];

	/** Cfg for HTTP and CLI. */
	public const array CFG_COMMON = [
		'shop' => [
			'currency' => 'DKK', // Currency code after a price.
			'vat'      => 25,    // Percent added to a price.
			'open'     => true,  // Whether the shop sells anything; nothing in the suite changes it.
		],
	];

	/** Cfg for HTTP. */
	public const array CFG_HTTP = [
		'view' => [
			'template_layers' => [
				'acme/shop' => \CITOMNI_APP_PATH . '/vendor/acme/shop/templates', // The package's templates, referenced as file@acme/shop.
			],
		],
	];

	/** Routes for HTTP. */
	public const array ROUTES_HTTP = [
		'/item.html' => [
			'controller' => ShopController::class,
			'action'     => 'item',
			'methods'    => ['GET'],
		],
		'/broken.html' => [
			'controller' => ShopController::class,
			'action'     => 'broken',
			'methods'    => ['GET'],
		],
		'/database.html' => [
			'controller' => ShopController::class,
			'action'     => 'database',
			'methods'    => ['GET'],
		],
	];

}
