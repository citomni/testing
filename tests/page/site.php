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
 * Front controller of the site that the page suite visits. Not a suite.
 *
 * Every page has the same fields, and keeps what happens to it in window.seen. A page whose path
 * starts with /ask makes the browser ask before it is left, one with /unload cannot be kept in the
 * browser's back/forward cache, one with /throw has a script that fails, and one with /alert opens
 * a dialog.
 */

$path = (string)\parse_url($_SERVER['REQUEST_URI'], \PHP_URL_PATH);
$script = match (\strtok($path, '/')) {
	'ask'    => 'addEventListener("beforeunload", (event) => { event.preventDefault(); });',
	'unload' => 'addEventListener("unload", () => {});',
	'throw'  => 'throw new Error("Broken on purpose.");',
	'alert'  => 'setTimeout(() => { alert("Look out"); }, 0);',
	default  => '',
};

\header('Content-Type: text/html; charset=utf-8');
\header('Cache-Control: max-age=0');
// Chrome lets a page listen for unload only where the policy allows it.
\header('Permissions-Policy: unload=(self)');
?>
<!doctype html>
<html lang="en">
<head>
<title>Page <?= \htmlspecialchars($path) ?></title>
<script>
window.seen = [];
for (const type of ['click', 'dblclick', 'keydown', 'keypress', 'mousemove', 'touchend']) {
	document.addEventListener(type, (event) => {
		window.seen.push([type, event.target.id ?? '', type.startsWith('key') ? (event.ctrlKey ? 'Control+' : '') + (event.shiftKey ? 'Shift+' : '') + event.key : event.detail, event.isTrusted]);
	});
}
</script>
</head>
<body>
<h1>Items   of
	<b>today</b></h1>
<p class="note">First</p>
<p class="note" hidden>Second</p>
<p class="note">Third</p>
<form action="/found">
	<input id="name" name="name" value="old">
	<select id="color" name="color"><option value="red">Red</option><option value="blue">Blue</option></select>
</form>
<input id="files" type="file" multiple>
<a id="link" href="/other?a=1">Other</a>
<button id="hidden" hidden>Hidden</button>
<dialog id="dialog">A closed dialog</dialog>
<button id="low" style="display: block; margin: 3000px 0 0">Low</button>
<script>
document.querySelector('#color').addEventListener('change', (event) => { window.seen.push(['change', 'color', event.target.value, event.isTrusted]); });
document.querySelector('#name').addEventListener('input', (event) => { window.seen.push(['input', 'name', event.target.value, event.isTrusted]); });
window.ran = true;
<?= $script . "\n" ?>
</script>
</body>
</html>
