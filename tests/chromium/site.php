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
 * Front controller of the site that the chromium suite visits. Not a suite.
 *
 * Every page shows the cookies of its request and holds a form whose button is far below the
 * viewport. /cookie sets a cookie, /submit answers the form with a redirect to /done, and /alert
 * opens a dialog while it loads.
 */

$path = \parse_url($_SERVER['REQUEST_URI'], \PHP_URL_PATH);

if ($path === '/submit') {
	\header('Location: /done?name=' . \rawurlencode($_POST['name'] ?? ''), true, 303);
	exit;
}

if ($path === '/cookie') {
	\setcookie('seen', 'yes');
}

\header('Content-Type: text/html; charset=utf-8');
?>
<!doctype html>
<title>Page <?= \htmlspecialchars($path) ?></title>
<p id="cookies"><?= \htmlspecialchars($_SERVER['HTTP_COOKIE'] ?? 'none') ?></p>
<form method="post" action="/submit">
	<input id="name" name="name" value="old">
	<button id="send" style="display: block; margin: 3000px 0">Send</button>
</form>
<?php if ($path === '/alert'): ?>
<script>alert('Look out');</script>
<?php endif ?>
