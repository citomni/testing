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

/**
 * Page: One page of a browser, used the way a user uses it.
 *
 * Gives a case the mouse, the keyboard, the history and the settings of a browser, most of which
 * Chromium offers only as DevTools commands. Each page has a browser context of its own, so nothing
 * carries over from another case. Starting the browser is left to Chromium, and what to check to
 * the suite.
 *
 * Rules:
 * - Send real input events for clicks, taps, keys and typed text, so focus, user activation and
 *   default actions are the browser's own.
 * - Wait for a state, and for a time only where nothing must happen.
 * - Say what went wrong in a \RuntimeException, so a case fails with it under any case runner.
 *
 * Typical usage:
 *   $page = new Page($browser, $server->origin);
 *   $page->goto('/items.html');
 *   $page->type('#name', 'Ada');
 *   $page->press('Enter');
 *   $page->arrive();
 *   $messages = $page->texts('.message');
 *   $problems = $page->problems();
 *   $page->close();
 */
class Page {

	/** Seconds that until() and the question before a page is left may take. */
	private const float PATIENCE = 5.0;

	/** Microseconds in which something that must not happen would have happened. */
	private const int SETTLE = 120_000;

	/** @var array<string,array{0:string,1:string,2:int,3:string|null}> Key name => key and code of the event, Windows virtual key code, and the text that the key types. */
	private const array KEYS = [
		'Delete' => ['Delete', 'Delete', 46, null],
		'Enter'  => ['Enter', 'Enter', 13, "\r"],
		'Escape' => ['Escape', 'Escape', 27, null],
		'Space'  => [' ', 'Space', 32, ' '],
		'Tab'    => ['Tab', 'Tab', 9, null],
		's'      => ['s', 'KeyS', 83, 's'],
	];

	/** @var array<string,int> Modifier key => its bit in an input event. */
	private const array MODIFIERS = ['Control' => 2, 'Shift' => 8];

	/** Script that makes a page what it is in a browser without native dialogs, where a closed one is not hidden either. */
	private const string WITHOUT_DIALOGS = 'delete HTMLDialogElement.prototype.showModal; const sheet = new CSSStyleSheet(); sheet.replaceSync(":where(dialog:not([open])) { display: inline; }"); document.adoptedStyleSheets = [sheet];';

	/** The driver's id of the page. */
	private readonly string $session;


	/**
	 * Open an empty page.
	 *
	 * @param  Chromium  $browser
	 * @param  string  $origin  Address of the site that the paths belong to, without a slash at the end.
	 * @param  int  $width  Width of the viewport in CSS pixels.
	 * @param  int  $height  Height of the viewport in CSS pixels.
	 * @param  string  $scheme  Color scheme: light or dark.
	 * @param  string  $motion  Value of prefers-reduced-motion: no-preference or reduce.
	 * @param  bool  $scripts  Whether the page's own scripts run; js() works either way.
	 * @param  bool  $dialogs  Whether the browser has native dialogs.
	 * @param  bool  $touch  Whether the page has a touch screen, which tap() needs.
	 * @throws \RuntimeException  When the browser refuses a command or does not answer in time.
	 */
	public function __construct(private readonly Chromium $browser, private readonly string $origin, int $width = 1280, int $height = 900, string $scheme = 'light', string $motion = 'no-preference', bool $scripts = true, bool $dialogs = true, bool $touch = false) {
		$this->session = $browser->newPage();
		$this->send('Runtime.enable');
		$this->resize($width, $height);
		// Scrollbars take room on some systems and none on others.
		$this->send('Emulation.setScrollbarsHidden', ['hidden' => true]);
		$this->media($scheme, $motion);

		if (!$scripts) {
			$this->send('Emulation.setScriptExecutionDisabled', ['value' => true]);
		}

		if (!$dialogs) {
			$this->send('Page.addScriptToEvaluateOnNewDocument', ['source' => self::WITHOUT_DIALOGS]);
		}

		if ($touch) {
			$this->send('Emulation.setTouchEmulationEnabled', ['enabled' => true]);
		}
	}


	/**
	 * Close the page. Safe to call more than once.
	 *
	 * @return void
	 */
	public function close(): void {
		$this->browser->closePage($this->session);
	}


	// ----------------------------------------------------------------
	// What the page says
	// ----------------------------------------------------------------

	/**
	 * Run a script in the page and return its value.
	 *
	 * @param  string  $body  Body of a function with the parameters dom, the helpers of Page.js, and args. A promise that it returns is awaited.
	 * @param  mixed  ...$args  Values for args.
	 * @return mixed  What the script returns, with objects as arrays; undefined is null.
	 * @throws \RuntimeException  When the script throws or does not return in time.
	 */
	public function js(string $body, mixed ...$args): mixed {
		static $helpers = null;
		$helpers ??= (string)\file_get_contents(__DIR__ . '/Page.js');
		$call = '((dom, args) => {' . $body . "\n})(window.citomniTestingDom ??= " . $helpers . ', ' . \json_encode($args, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE) . ')';

		return $this->browser->evaluate($this->session, $call);
	}


	/**
	 * Return the text of every element that a selector matches and the page shows.
	 *
	 * @param  string  $selector
	 * @return list<string>  Trimmed, in document order.
	 */
	public function texts(string $selector): array {
		return $this->js('return dom.all(args[0]).filter((element) => element.checkVisibility()).map((element) => element.innerText.trim());', $selector);
	}


	/**
	 * Return the path and the query of the page, as the address bar shows them.
	 *
	 * @return string
	 */
	public function address(): string {
		return $this->js('return location.pathname + location.search;');
	}


	/**
	 * Take what went wrong in the page since the last call.
	 *
	 * @return list<string>  The error of each script that threw, and the type and the message of each dialog of the browser that the suite has not taken with awaitDialog().
	 */
	public function problems(): array {
		// The driver reads what the browser has sent only while it waits for an answer. The browser
		// itself answers also when a dialog holds the page back.
		$this->browser->send('Browser.getVersion');
		$errors = \array_map(static fn(array $event): string => \strtok((string)($event['exceptionDetails']['exception']['description'] ?? $event['exceptionDetails']['text']), "\n"), $this->events('Runtime.exceptionThrown'));
		$dialogs = \array_map(static fn(array $event): string => 'The browser has opened a dialog: ' . $event['type'] . ($event['message'] === '' ? '' : ': ' . $event['message']), $this->events('Page.javascriptDialogOpening'));

		return [...$errors, ...$dialogs];
	}


	/**
	 * Wait until a condition holds in the page.
	 *
	 * @param  string  $condition  JavaScript expression that may use dom.
	 * @param  string  $what  What was waited for, for the report.
	 * @return void
	 * @throws \RuntimeException  When it does not hold within 5 seconds.
	 */
	public function until(string $condition, string $what): void {
		$deadline = \hrtime(true) + (int)(self::PATIENCE * 1e9);

		while ($this->js('return Boolean(' . $condition . ');') !== true) {
			if (\hrtime(true) > $deadline) {
				throw new \RuntimeException('Waited 5 seconds in vain: ' . $what);
			}

			\usleep(10_000);
		}
	}


	/**
	 * Give the page the time in which something that must not happen would have happened.
	 *
	 * @return void
	 */
	public function settle(): void {
		\usleep(self::SETTLE);
	}


	// ----------------------------------------------------------------
	// Settings
	// ----------------------------------------------------------------

	/**
	 * Set the size of the viewport.
	 *
	 * @param  int  $width  In CSS pixels.
	 * @param  int  $height  In CSS pixels.
	 * @return void
	 */
	public function resize(int $width, int $height): void {
		$this->send('Emulation.setDeviceMetricsOverride', ['width' => $width, 'height' => $height, 'deviceScaleFactor' => 1, 'mobile' => false]);
	}


	/**
	 * Set the preferences that a page reads in media queries.
	 *
	 * @param  string  $scheme  Color scheme: light or dark.
	 * @param  string  $motion  Value of prefers-reduced-motion: no-preference or reduce.
	 * @return void
	 */
	public function media(string $scheme, string $motion): void {
		$this->send('Emulation.setEmulatedMedia', ['features' => [
			['name' => 'prefers-color-scheme', 'value' => $scheme],
			['name' => 'prefers-reduced-motion', 'value' => $motion],
		]]);
	}


	// ----------------------------------------------------------------
	// Going somewhere
	// ----------------------------------------------------------------

	/**
	 * Load a page of the site.
	 *
	 * @param  string  $path  Path and query, with a leading slash.
	 * @return void
	 * @throws \RuntimeException  When it does not load in time, or a dialog opens.
	 */
	public function goto(string $path): void {
		$this->browser->navigate($this->session, $this->origin . $path);
	}


	/**
	 * Wait until the page has loaded that a click or a key leads to.
	 *
	 * @return void
	 * @throws \RuntimeException  When no other page loads in time, or a dialog opens.
	 */
	public function arrive(): void {
		$this->browser->awaitNewDocument($this->session);
	}


	/**
	 * Load the current page again, as the reload button does.
	 *
	 * @return void
	 * @throws \RuntimeException  When it does not load in time.
	 */
	public function reload(): void {
		$this->send('Page.reload');
		$this->arrive();
	}


	/**
	 * Go back or forward in the history.
	 *
	 * @param  int  $steps  -1 is Back, 1 is Forward.
	 * @return bool  Whether the page came from the browser's back/forward cache, with the state it was left in, instead of being loaded again.
	 * @throws \RuntimeException  When it does not load in time.
	 */
	public function travel(int $steps): bool {
		$kept = $this->depart($steps);

		if (!$kept) {
			$this->arrive();
		}

		return $kept;
	}


	/**
	 * Go back or forward in the history without waiting for the page to load.
	 *
	 * @param  int  $steps  -1 is Back, 1 is Forward.
	 * @return bool  Whether the page came from the browser's back/forward cache.
	 * @throws \RuntimeException  When the browser does not go there in time.
	 */
	public function depart(int $steps): bool {
		$history = $this->send('Page.getNavigationHistory');
		$this->events('Page.frameNavigated');
		$this->send('Page.navigateToHistoryEntry', ['entryId' => $history['entries'][$history['currentIndex'] + $steps]['id']]);
		$event = $this->browser->waitFor('Page.frameNavigated', $this->session, self::PATIENCE, static fn(array $params): bool => !isset($params['frame']['parentId']));

		return ($event['type'] ?? '') === 'BackForwardCacheRestore';
	}


	/**
	 * Click something that leaves the page, and answer the browser's question whether to leave.
	 *
	 * @param  string  $selector
	 * @param  bool  $leave  The answer. With true, waits for the next page.
	 * @return void
	 * @throws \RuntimeException  When the browser does not ask, or the element cannot be clicked.
	 * @see self::click()  When an element cannot be clicked.
	 */
	public function clickAndAnswer(string $selector, bool $leave): void {
		$this->leave($leave, fn(): array => $this->click($selector));
	}


	/**
	 * Go to another page of the site, and let the browser leave this one when it asks.
	 *
	 * @param  string  $path  Path and query, with a leading slash.
	 * @return void
	 * @throws \RuntimeException  When the browser does not ask.
	 */
	public function gotoAndLeave(string $path): void {
		$this->leave(true, fn(): mixed => $this->js('setTimeout(() => { location.href = args[0]; }, 0);', $path));
	}


	// ----------------------------------------------------------------
	// Mouse, touch, keyboard and fields
	// ----------------------------------------------------------------

	/**
	 * Click the middle of an element.
	 *
	 * @param  string  $selector
	 * @return array{x:float,y:float}  The place in the viewport, for a clickAt() that follows.
	 * @throws \RuntimeException  When the page does not show the element, a click there hits something else for 5 seconds, or a dialog opens.
	 * @see self::awaitDialog()  For a click that opens a dialog.
	 */
	public function click(string $selector): array {
		$place = $this->place($selector);
		$this->mouse($place);

		return $place;
	}


	/**
	 * Click the middle of an element twice in the same place, whatever the first click puts there.
	 *
	 * @param  string  $selector
	 * @return void
	 * @throws \RuntimeException  When the page does not show the element, or a click there hits something else for 5 seconds.
	 */
	public function doubleClick(string $selector): void {
		$this->mouse($this->click($selector), 2);
	}


	/**
	 * Click a place in the viewport.
	 *
	 * @param  float  $x
	 * @param  float  $y
	 * @param  int  $count  Number of this click in a row of fast clicks.
	 * @return void
	 */
	public function clickAt(float $x, float $y, int $count = 1): void {
		$this->mouse(['x' => $x, 'y' => $y], $count);
	}


	/**
	 * Move the mouse to a place in the viewport.
	 *
	 * @param  float  $x
	 * @param  float  $y
	 * @return void
	 */
	public function pointAt(float $x, float $y): void {
		$this->send('Input.dispatchMouseEvent', ['type' => 'mouseMoved', 'x' => $x, 'y' => $y]);
	}


	/**
	 * Tap the middle of an element with a finger.
	 *
	 * @param  string  $selector
	 * @return void
	 * @throws \RuntimeException  When the page does not show the element, or a click there hits something else for 5 seconds.
	 */
	public function tap(string $selector): void {
		$place = $this->place($selector);
		$this->send('Input.dispatchTouchEvent', ['type' => 'touchStart', 'touchPoints' => [$place]]);
		$this->send('Input.dispatchTouchEvent', ['type' => 'touchEnd', 'touchPoints' => []]);
	}


	/**
	 * Press a key in the focused element.
	 *
	 * @param  string  $key  A name of KEYS, after its modifiers, such as "Shift+Tab" or "Control+s".
	 * @return void
	 */
	public function press(string $key): void {
		$parts = \explode('+', $key);
		[$name, $code, $number, $text] = self::KEYS[\array_pop($parts)];
		$modifiers = 0;

		foreach ($parts as $modifier) {
			$modifiers |= self::MODIFIERS[$modifier];
		}

		$event = ['key' => $name, 'code' => $code, 'windowsVirtualKeyCode' => $number, 'modifiers' => $modifiers];
		// With Control, a letter is a shortcut and types nothing.
		$typed = $text !== null && ($modifiers & self::MODIFIERS['Control']) === 0;
		$this->send('Input.dispatchKeyEvent', ['type' => $typed ? 'keyDown' : 'rawKeyDown'] + ($typed ? ['text' => $text] : []) + $event);
		$this->send('Input.dispatchKeyEvent', ['type' => 'keyUp'] + $event);
	}


	/**
	 * Replace the text of a field.
	 *
	 * Behavior:
	 * - With an empty text, deletes the text with the Delete key.
	 *
	 * @param  string  $selector
	 * @param  string  $text
	 * @return void
	 */
	public function type(string $selector, string $text): void {
		if ($text !== '') {
			$this->browser->type($this->session, $selector, $text);

			return;
		}

		$this->js('const field = dom.one(args[0]); field.focus(); field.select();', $selector);
		$this->press('Delete');
	}


	/**
	 * Choose an option of a select element.
	 *
	 * @param  string  $selector
	 * @param  string  $value
	 * @return void
	 * @throws \RuntimeException  When it has no such option.
	 */
	public function choose(string $selector, string $value): void {
		$this->js('dom.set(args[0], args[1]); if (dom.one(args[0]).value !== args[1]) { throw new Error("No option " + args[1] + " in " + args[0]); }', $selector, $value);
	}


	/**
	 * Choose files in a file field, in place of those it has.
	 *
	 * @param  string  $selector
	 * @param  string  ...$files  Absolute paths.
	 * @return void
	 */
	public function attach(string $selector, string ...$files): void {
		// The browser reports the name of a file after the last separator of the operating system.
		$files = \array_map(static fn(string $file): string => \strtr($file, '/', \DIRECTORY_SEPARATOR), $files);
		$this->send('DOM.setFileInputFiles', ['files' => $files, 'nodeId' => $this->nodes($selector)[0]]);
	}


	// ----------------------------------------------------------------
	// Dialogs of the browser
	// ----------------------------------------------------------------

	/**
	 * Wait until a dialog of the browser is open, such as that of confirm(), and return it.
	 *
	 * The page stands still until answerDialog(). The dialog elements of a page are none of the
	 * browser's dialogs.
	 *
	 * Typical usage:
	 *   $dialog = $page->awaitDialog(fn() => $page->click('#delete'));
	 *   $page->answerDialog(true);
	 *
	 * @param  (\Closure(): mixed)|null  $action  What opens the dialog, and ends where it opens; null when it is open or opens by itself.
	 * @return array{type:string,message:string}  Type, which is alert, beforeunload, confirm or prompt, and message.
	 * @throws \RuntimeException  When no dialog opens in time.
	 * @see \CitOmni\Testing\Chromium::awaitDialog()  What it does with the exceptions of $action.
	 */
	public function awaitDialog(?\Closure $action = null): array {
		return $this->browser->awaitDialog($this->session, $action);
	}


	/**
	 * Answer the dialog of the browser that is open.
	 *
	 * @param  bool  $accept  True for OK or Leave, false for Cancel or Stay; an alert closes either way.
	 * @param  string|null  $text  Text for a prompt that is accepted, or null for the one that it opened with.
	 * @return void
	 * @throws \RuntimeException  When no dialog is open.
	 * @see \CitOmni\Testing\Chromium::answerDialog()  What has happened when it returns.
	 */
	public function answerDialog(bool $accept, ?string $text = null): void {
		$this->browser->answerDialog($this->session, $accept, $text);
	}


	// ----------------------------------------------------------------
	// DevTools
	// ----------------------------------------------------------------

	/**
	 * Send a DevTools command for this page.
	 *
	 * @param  string  $method
	 * @param  array<string,mixed>  $params
	 * @return array<string,mixed>  The result.
	 * @throws \RuntimeException  When the browser refuses the command or does not answer in time, or when a dialog holds the page back.
	 * @see \CitOmni\Testing\Chromium::send()  Which dialogs do.
	 */
	public function send(string $method, array $params = []): array {
		return $this->browser->send($method, $params, $this->session);
	}


	/**
	 * Wait for a DevTools event of this page.
	 *
	 * @param  string  $method
	 * @return array<string,mixed>  Its parameters.
	 * @throws \RuntimeException  When it does not arrive in time, or when a dialog holds the page back.
	 */
	public function awaitEvent(string $method): array {
		return $this->browser->waitFor($method, $this->session);
	}


	/**
	 * Take the DevTools events of one kind that have arrived for this page.
	 *
	 * @param  string  $method
	 * @return list<array<string,mixed>>  Their parameters, oldest first.
	 */
	public function events(string $method): array {
		return $this->browser->takeEvents($method, $this->session);
	}


	/**
	 * Return the DevTools node ids of all elements that a selector matches, in document order.
	 *
	 * @param  string  $selector
	 * @return non-empty-list<int>
	 * @throws \RuntimeException  When nothing matches.
	 */
	public function nodes(string $selector): array {
		$this->send('DOM.enable');
		$root = $this->send('DOM.getDocument', ['depth' => 0])['root']['nodeId'];
		$nodes = $this->send('DOM.querySelectorAll', ['nodeId' => $root, 'selector' => $selector])['nodeIds'];

		return $nodes !== [] ? $nodes : throw new \RuntimeException('No element matches ' . $selector);
	}


	// ----------------------------------------------------------------
	// Internals
	// ----------------------------------------------------------------

	/**
	 * Scroll an element into view and return its middle, once a click there hits the element.
	 *
	 * @param  string  $selector
	 * @return array{x:float,y:float}  Place in the viewport.
	 * @throws \RuntimeException  When the page does not show the element, or a click there hits something else for 5 seconds.
	 */
	private function place(string $selector): array {
		$deadline = \hrtime(true) + (int)(self::PATIENCE * 1e9);

		do {
			[$place, $cover] = $this->js(<<<'JS'
				const element = dom.one(args[0]);

				if (!element.checkVisibility()) {
					throw new Error('Hidden: ' + args[0]);
				}

				element.scrollIntoView({ block: 'center' });

				const box = element.getBoundingClientRect();
				const place = { x: box.left + box.width / 2, y: box.top + box.height / 2 };
				const hit = document.elementFromPoint(place.x, place.y);
				const hits = element.contains(hit) || hit?.closest('label')?.control === element;

				return [place, hits ? null : (hit?.outerHTML ?? 'nothing').slice(0, 100)];
				JS, $selector);

			if ($cover === null) {
				return $place;
			}

			\usleep(10_000);
		} while (\hrtime(true) < $deadline);

		throw new \RuntimeException("Waited 5 seconds in vain for a click on {$selector} to hit it. It hits this: {$cover}");
	}


	/**
	 * Move the mouse to a place and press its left button once.
	 *
	 * @param  array{x:float,y:float}  $place
	 * @param  int  $count  Number of this click in a row of fast clicks.
	 * @return void
	 */
	private function mouse(array $place, int $count = 1): void {
		foreach (['mouseMoved', 'mousePressed', 'mouseReleased'] as $type) {
			$this->send('Input.dispatchMouseEvent', ['type' => $type] + $place + ['button' => 'left', 'clickCount' => $count]);
		}
	}


	/**
	 * Start something that leaves the page, and answer the browser's question whether to leave.
	 *
	 * @param  bool  $leave  The answer. With true, waits for the next page.
	 * @param  \Closure(): mixed  $start
	 * @return void
	 * @throws \RuntimeException  When the browser does not ask, or $start fails.
	 */
	private function leave(bool $leave, \Closure $start): void {
		$started = false;

		try {
			$dialog = $this->browser->awaitDialog($this->session, static function () use ($start, &$started): void {
				$start();
				$started = true;
			}, self::PATIENCE);
		} catch (\RuntimeException $e) {
			// Without a dialog, $start returns. When it has thrown instead, its own exception says why.
			throw $started ? new \RuntimeException('The browser did not ask before it left the page.', 0, $e) : $e;
		}

		if ($dialog['type'] !== 'beforeunload') {
			throw new \RuntimeException('The browser did not ask before it left the page. It has opened another dialog: ' . $dialog['type'] . ': ' . $dialog['message']);
		}

		$this->answerDialog($leave);

		if ($leave) {
			$this->arrive();
		}
	}


}
