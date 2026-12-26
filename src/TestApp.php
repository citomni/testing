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

namespace CitOmni\Testing;

use CitOmni\Http\Boot\Registry;
use CitOmni\Kernel\App;
use CitOmni\Kernel\Arr;
use CitOmni\Kernel\Mode;

/**
 * TestApp: App of its own for a suite, with the real App and the real Registries of the providers that the suite names.
 *
 * Runs the code under test as an installed app does, in the process of the suite or in a web server
 * of its own. It is an application root in the environment dev, so the config, the services, the
 * templates and the language files are found, merged and overridden the way they are in every app.
 * Which providers, cfg and services the app has is for the suite to say.
 *
 * Rules:
 * - Replace nothing but services, and those through the service map of the app.
 * - Write no secret below the root: The file of secrets reads CITOMNI_TEST_PASSWORD from the
 *   environment that the processes of the suite inherit.
 * - Copy what the app finds below its vendor/, and never link to it, so that removing the root
 *   removes no checkout.
 *
 * Typical usage:
 *   $app = new TestApp($directory . '/app', [\CitOmni\Infrastructure\Boot\Registry::class], ['locale' => ['language' => 'en']]);
 *   $html = $app->app()->tplEngine->renderToString('admin/page.html@vendor/package', []);
 *   $response = $app->serve(__DIR__ . '/../autoload.php')->request('GET', '/page.html');
 */
class TestApp {

	/** What an app finds below the vendor/ of its root, and not beside the classes of a package. */
	private const array VENDOR_FILES = ['assets/icons', 'language', 'templates'];


	/**
	 * Build the application root.
	 *
	 * Behavior:
	 * - Copies the templates, the language files and the icons of citomni/http and of the package
	 *   of each provider from where its Registry is loaded, so they are of the same version as the
	 *   classes.
	 * - Writes the cfg and the database as the overlay of the environment, so both win over a
	 *   config/citomni_cfg.php in $files.
	 * - Writes the providers, and the services when there are any, in place of those in $files.
	 *
	 * @param  string  $root  Directory for the app, which does not exist yet or is empty; the caller removes it.
	 * @param  list<class-string>  $providers  Registry classes, in the order of a config/providers.php.
	 * @param  array<string,mixed>  $cfg  Cfg of the app.
	 * @param  array<string,string|array{class:class-string,options?:array<string,mixed>}>  $services  Service map of the app, such as a double for the service of a provider. Its options are written to disk.
	 * @param  TestDatabase|null  $database  Database for the db service.
	 * @param  string|null  $files  Directory with further files of the app, such as config/ and templates/, which is copied to the root.
	 * @throws \RuntimeException  When the class of a provider belongs to no package.
	 */
	public function __construct(public readonly string $root, array $providers, array $cfg = [], array $services = [], ?TestDatabase $database = null, ?string $files = null) {
		foreach (['config', 'public', 'var'] as $directory) {
			\mkdir($root . '/' . $directory, 0700, true);
		}

		if ($files !== null) {
			self::copy($files, $root);
		}

		foreach ([Registry::class, ...$providers] as $registry) {
			[$name, $source] = self::package($registry);

			foreach (self::VENDOR_FILES as $directory) {
				if (\is_dir($source . '/' . $directory)) {
					self::copy($source . '/' . $directory, $root . '/vendor/' . $name . '/' . $directory);
				}
			}
		}

		$this->write('config/providers.php', $providers);
		$this->write('config/citomni_cfg.dev.php', $database === null ? $cfg : Arr::mergeAssocLastWins($cfg, $database->cfg()));

		if ($services !== []) {
			$this->write('config/services.php', $services);
		}

		if ($database !== null) {
			\mkdir($root . '/var/secrets', 0700);
			\file_put_contents($root . '/var/secrets/app.secret.dev.php', "<?php\nreturn ['db.password' => (string)\\getenv('CITOMNI_TEST_PASSWORD')];\n");
		}
	}


	// ----------------------------------------------------------------
	// Running the app
	// ----------------------------------------------------------------

	/**
	 * Create the App in the process of the suite, for HTTP.
	 *
	 * Behavior:
	 * - Returns a new App for every call, with services of its own.
	 * - Defines CITOMNI_APP_PATH and CITOMNI_ENVIRONMENT.
	 * - Installs no error handler and sets no timezone, which the Kernel of citomni/http does for a
	 *   request.
	 *
	 * @return App
	 * @throws \LogicException  When the process already runs another app or environment.
	 */
	public function app(): App {
		foreach (['CITOMNI_APP_PATH' => $this->root, 'CITOMNI_ENVIRONMENT' => 'dev'] as $name => $value) {
			if (!\defined($name)) {
				\define($name, $value);
			} elseif (\constant($name) !== $value) {
				throw new \LogicException($name . ' is ' . \var_export(\constant($name), true) . ' in this process already, and not ' . \var_export($value, true) . '.');
			}
		}

		return new App($this->root . '/config', Mode::HTTP);
	}


	/**
	 * Serve the app with PHP's built-in web server.
	 *
	 * Behavior:
	 * - Every request that names no file in public/ goes through the Kernel of citomni/http.
	 *
	 * Notes:
	 * - Change no config of an app that is served: OPcache may keep the earlier one. Serve
	 *   another app instead.
	 *
	 * @param  string  $autoload  Absolute path of a PHP file that registers the autoloader of the suite. It must not replace a class of citomni/kernel.
	 * @param  array<string,string>  $ini  INI settings of the server.
	 * @return HttpServer  The caller stops it, or the end of the suite does.
	 * @throws \RuntimeException  When the server does not start.
	 */
	public function serve(string $autoload, array $ini = []): HttpServer {
		\file_put_contents($this->root . '/public/index.php', <<<'PHP'
			<?php
			\define('CITOMNI_ENVIRONMENT', 'dev');
			\define('CITOMNI_PUBLIC_PATH', __DIR__);
			\define('CITOMNI_APP_PATH', \dirname(__DIR__));

			// False makes the server send the file, such as an upload, as a web server does.
			if (\is_file(\CITOMNI_PUBLIC_PATH . \rawurldecode((string)\parse_url($_SERVER['REQUEST_URI'], \PHP_URL_PATH)))) {
				return false;
			}

			PHP . 'require ' . \var_export($autoload, true) . ";\n\n\\CitOmni\\Http\\Kernel::run(\\CITOMNI_PUBLIC_PATH);\n");

		return HttpServer::start($this->root, $ini);
	}


	/**
	 * Take the messages of the errors that the served app has logged since the last call.
	 *
	 * Behavior:
	 * - Uncaught exceptions, PHP errors and fatal errors, but no answers such as 404.
	 *
	 * @return list<string>
	 */
	public function errors(): array {
		$messages = [];

		foreach (\glob($this->root . '/var/logs/http_err_*.jsonl') ?: [] as $file) {
			foreach (\file($file, \FILE_IGNORE_NEW_LINES | \FILE_SKIP_EMPTY_LINES) as $line) {
				$messages[] = (string)(\json_decode($line, true, 512, \JSON_THROW_ON_ERROR)['message'] ?? $line);
			}

			\unlink($file);
		}

		return $messages;
	}


	// ----------------------------------------------------------------
	// Internals
	// ----------------------------------------------------------------

	/**
	 * Find the package that a class belongs to.
	 *
	 * @param  class-string  $class
	 * @return array{0:string,1:string}  Its Composer name and its directory.
	 * @throws \RuntimeException  When no directory above the class has a composer.json.
	 */
	private static function package(string $class): array {
		$directory = \dirname((string)new \ReflectionClass($class)->getFileName());

		while (!\is_file($directory . '/composer.json')) {
			if ($directory === \dirname($directory)) {
				throw new \RuntimeException('No composer.json above ' . $class . '.');
			}

			$directory = \dirname($directory);
		}

		return [\json_decode((string)\file_get_contents($directory . '/composer.json'), true, 512, \JSON_THROW_ON_ERROR)['name'], $directory];
	}


	/**
	 * Copy what a directory holds to another one.
	 *
	 * @param  string  $from
	 * @param  string  $to  Made when it does not exist.
	 * @return void
	 */
	private static function copy(string $from, string $to): void {
		if (!\is_dir($to)) {
			\mkdir($to, 0700, true);
		}

		foreach (\array_diff(\scandir($from), ['.', '..']) as $name) {
			$source = $from . '/' . $name;
			\is_dir($source) ? self::copy($source, $to . '/' . $name) : \copy($source, $to . '/' . $name);
		}
	}


	/**
	 * Write a PHP file that returns an array.
	 *
	 * @param  string  $path  Relative to the root.
	 * @param  array<int|string,mixed>  $value
	 * @return void
	 */
	private function write(string $path, array $value): void {
		\file_put_contents($this->root . '/' . $path, "<?php\nreturn " . \var_export($value, true) . ";\n");
	}


}
