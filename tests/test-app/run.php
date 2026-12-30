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

use CitOmni\Infrastructure\Boot\Registry as InfrastructureRegistry;
use CitOmni\Kernel\App;
use CitOmni\Testing\TestApp;
use CitOmni\Testing\Tests\Support\Shop\Boot\Registry as ShopRegistry;
use CitOmni\Testing\Tests\Support\Shop\Service\Prices;
use CitOmni\Testing\Tests\Support\Shop\Service\PricesDouble;

/*
 * Isolated suite for TestApp: An app with the package acme/shop in tests/Support/Shop, in the
 * process of the suite and in a web server.
 *
 * Usage:
 *   php tests/test-app/run.php
 *
 * Notes:
 * - Needs citomni/http, citomni/infrastructure and citomni/kernel in CITOMNI_TEST_VENDOR, and is
 *   skipped without them.
 */

if (\PHP_SAPI !== 'cli') {
	throw new \RuntimeException('CLI only.');
}

\set_error_handler(static function (int $errno, string $errstr, string $errfile, int $errline): bool {
	if ((\error_reporting() & $errno) === 0) {
		return false;
	}

	throw new \ErrorException($errstr, 0, $errno, $errfile, $errline);
});

require \dirname(__DIR__) . '/bootstrap.php';

skipWithout('citomni/http', 'citomni/infrastructure', 'citomni/kernel');


/** Registries of the providers of every app in the suite. */
const PROVIDERS = [InfrastructureRegistry::class, ShopRegistry::class];

/** File that the served apps load their classes with. */
const AUTOLOAD = __DIR__ . '/../autoload.php';

$testApp = new TestApp(tempDir() . '/app', PROVIDERS, ['shop' => ['vat' => 0]], ['sale_prices' => Prices::class], files: __DIR__ . '/app');


// -- 1. In the process of the suite ------------------------------

test('app() is the real App, whose cfg has the baselines of the packages, then the files of the suite and then its cfg', function () use ($testApp): void {
	$app = $testApp->app();
	$cfg = $app->cfg;

	check($app::class === App::class && \str_ends_with(\strtr((string)new \ReflectionClass($app)->getFileName(), '\\', '/'), '/kernel/src/App.php'), 'Not the App of citomni/kernel');
	check([$cfg->shop->open, $cfg->shop->currency, $cfg->shop->stock, $cfg->shop->vat, $cfg->locale->language, $cfg->http->trust_proxy] === [true, 'EUR', 4, 0, 'en', false], 'Wrong cfg: ' . \json_encode([$cfg->shop->toArray(), $cfg->locale->language, $cfg->http->trust_proxy]));
	check($testApp->app() !== $app, 'Two calls return the same App');
});

test('app() gives cfg and services to one App, on top of what the suite has given all of them', function () use ($testApp): void {
	$cfg = $testApp->app(['shop' => ['vat' => 50]])->cfg->shop;
	check([$cfg->vat, $cfg->stock, $cfg->currency, $cfg->open] === [50, 4, 'EUR', true], 'Wrong cfg: ' . \json_encode($cfg->toArray()));

	// A service of the package, one in a file of the suite and one that the suite gives itself.
	$ids = ['prices', 'list_prices', 'sale_prices'];
	$prices = static fn(App $app): array => \array_map(static fn(string $id): int => $app->{$id}->of('chair'), $ids);

	foreach ($ids as $i => $id) {
		$got = $prices($testApp->app(services: [$id => ['class' => PricesDouble::class, 'options' => ['price' => 3]]]));
		check($got === \array_replace([100, 100, 100], [$i => 3]), 'With a double for ' . $id . ': ' . \json_encode($got));
	}

	$next = $testApp->app();
	check($next->cfg->shop->vat === 0 && $prices($next) === [100, 100, 100], 'The next App got them too: ' . \json_encode([$next->cfg->shop->vat, $prices($next)]));
});

test('A config file of the suite is evaluated in the app, so it can use CITOMNI_APP_PATH and __DIR__', function () use ($testApp): void {
	foreach (['Every App' => $testApp->app(), 'One App' => $testApp->app(['shop' => ['vat' => 50]])] as $name => $app) {
		$shop = $app->cfg->shop;

		check($shop->receipts === $testApp->root . '/var/receipts', $name . ': CITOMNI_APP_PATH led to ' . $shop->receipts);
		check($shop->root === \realpath($testApp->root), $name . ': __DIR__ led to ' . $shop->root);
	}
});

test('app() refuses cfg and services for one App while a compiled cache of the app would hide them', function () use ($testApp): void {
	$app = $testApp->app();

	foreach (['cfg', 'services'] as $cache) {
		$app->warmCache();
		// One of the two files is enough to hide its part.
		\unlink($testApp->root . '/var/cache/' . ($cache === 'cfg' ? 'services' : 'cfg') . '.http.php');

		try {
			$testApp->app(['shop' => ['vat' => 50]], ['prices' => PricesDouble::class]);
			$refused = '';
		} catch (\LogicException $e) {
			$refused = $e->getMessage();
		} finally {
			$app->clearCache();
		}

		check(\str_contains($refused, 'var/cache/' . $cache . '.http.php'), 'With a cache of the ' . $cache . ': ' . \json_encode($refused));
	}

	check($testApp->app(['shop' => ['vat' => 50]])->cfg->shop->vat === 50, 'Still refused after clearCache()');
});

test('A template finds the templates, the texts and the icons of the packages, and the templates of the app', function () use ($testApp): void {
	$engine = $testApp->app()->tplEngine;

	check(\preg_match('~^\s*<h1>A chair</h1>\s*<span><svg .+</svg></span>\s*<p>7 EUR</p>\s*$~D', $html = $engine->renderToString('item.html@acme/shop', ['price' => 7, 'currency' => 'EUR'])) === 1, 'Wrong page: ' . $html);
	check(($html = $engine->renderToString('own.html@app', ['word' => 'yes'])) === 'A template of the app: yes', 'Wrong page: ' . $html);
});

test('The root holds copies of what it takes from a package, and no links', function () use ($testApp): void {
	foreach (['citomni/http/templates', 'citomni/http/language', 'citomni/http/assets/icons', 'acme/shop/templates', 'acme/shop/language'] as $path) {
		check(\is_dir($testApp->root . '/vendor/' . $path), 'Missing: ' . $path);
	}

	foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($testApp->root, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::SELF_FIRST) as $entry) {
		check(\strtr((string)$entry->getRealPath(), '\\', '/') === \strtr($entry->getPathname(), '\\', '/'), 'A link: ' . $entry->getPathname());
	}
});

test('A process runs one app: app() refuses a second one', function (): void {
	$other = new TestApp(tempDir() . '/app', PROVIDERS);

	try {
		$other->app();
	} catch (\LogicException $e) {
		check(\str_starts_with($e->getMessage(), 'CITOMNI_APP_PATH is '), 'Wrong message: ' . $e->getMessage());

		return;
	}

	check(false, 'Nothing was thrown');
});

test('A provider without a composer.json above it is refused', function (): void {
	$file = tempDir() . '/Registry.php';
	\file_put_contents($file, '<?php namespace Nobody\Boot; class Registry {}');
	require $file;

	throws('No composer.json above Nobody\Boot\Registry.', fn() => new TestApp(tempDir() . '/app', ['Nobody\Boot\Registry']));
});


// -- 2. In a web server ------------------------------------------

test('serve() answers a request with the Kernel, the routes and the Controllers of the packages', function () use ($testApp): void {
	$server = $testApp->serve(AUTOLOAD);
	$response = $server->request('GET', '/item.html');

	check($response['status'] === 200 && \str_contains($response['body'], '<p>100 EUR</p>'), 'Wrong page: ' . \json_encode($response));
	check($server->request('GET', '/missing.html')['status'] === 404, 'A missing page is not answered with 404');
	check($testApp->errors() === [], 'The app logged an error: ' . \json_encode($testApp->errors()));
	$server->stop();
});

test('A service of the suite replaces that of a package, with its options', function (): void {
	$testApp = new TestApp(tempDir() . '/app', PROVIDERS, ['locale' => ['language' => 'en']], ['prices' => ['class' => PricesDouble::class, 'options' => ['price' => 3]]]);
	$response = $testApp->serve(AUTOLOAD)->request('GET', '/item.html');

	check(\str_contains($response['body'], '<p>3 DKK</p>'), 'Wrong page: ' . \json_encode($response));
});

test('A file in public/ is sent as it is, and the server has the INI settings of the caller', function () use ($testApp): void {
	\file_put_contents($testApp->root . '/public/some file.txt', 'A file in public/.');
	\file_put_contents($testApp->root . '/public/limit.php', '<?php echo ini_get("memory_limit");');
	$server = $testApp->serve(AUTOLOAD, ['memory_limit' => '77M']);

	check(($file = $server->request('GET', '/some%20file.txt?x=1'))['status'] === 200 && $file['body'] === 'A file in public/.', 'Wrong answer: ' . \json_encode($file));
	check(($limit = $server->request('GET', '/limit.php')['body']) === '77M', 'memory_limit is ' . $limit);
	$server->stop();
});

test('errors() takes what the served app has logged, each once', function () use ($testApp): void {
	$server = $testApp->serve(AUTOLOAD);

	check($server->request('GET', '/broken.html')['status'] === 500, 'The page did not fail');
	check(($errors = $testApp->errors()) === ['Out of chairs.'], 'Wrong errors: ' . \json_encode($errors));
	check($testApp->errors() === [], 'The error is still there');
	$server->stop();
});

test('An app that fails before its error handler is in place answers 500, and server.log has the message, whatever php.ini says', function (): void {
	$dir = tempDir();
	// Each line alone hides the failure: the first behind status 200, and the others from server.log.
	\file_put_contents($dir . '/php.ini', "display_errors = 1\nlog_errors = 0\nerror_reporting = 0\nerror_log = \"{$dir}/php.log\"\n");
	$worker = runPhp(__DIR__ . '/worker.php', [$dir], iniFile: $dir . '/php.ini');
	$answer = \json_decode($worker['out'], true);

	check($worker['exit'] === 0 && \is_array($answer), 'The worker failed: ' . $worker['out']);
	check(\realpath((string)$answer['ini']) === \realpath($dir . '/php.ini'), 'The worker ran on another php.ini: ' . \json_encode($answer['ini']));
	check([$answer['status'], $answer['body'], $answer['errors']] === [500, '', []], 'Wrong answer: ' . $worker['out']);
	check(\str_contains($answer['log'], 'Class "CitOmni\Http\Kernel" not found'), 'server.log has no message: ' . $answer['log']);
});

test('A suite can turn display_errors on, and gets the message of such an app in the answer', function (): void {
	$dir = tempDir();
	\file_put_contents($dir . '/autoload.php', "<?php\n");
	$server = new TestApp($dir . '/app', [])->serve($dir . '/autoload.php', ['display_errors' => '1']);
	$response = $server->request('GET', '/');

	check($response['status'] === 200 && \str_contains($response['body'], 'CitOmni\Http\Kernel'), 'Wrong answer: ' . \json_encode($response));
	$server->stop();
});

done();
