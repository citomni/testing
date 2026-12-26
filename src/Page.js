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
 * Helpers for the scripts that a suite runs in a page. Page::js() evaluates this file to the object
 * and passes it to every script as dom. Where a helper takes an element, a selector will do.
 */
(() => {
	// Every element that a selector matches, in document order.
	const all = (selector) => Array.from(document.querySelectorAll(selector));

	// The element that a selector matches. Without one, says what the page shows instead.
	const one = (selector) => {
		const element = document.querySelector(selector);

		if (element === null) {
			throw new Error('No element matches ' + selector + ' on ' + location.pathname + location.search + ': ' + (document.body?.innerText ?? '').slice(0, 300));
		}

		return element;
	};

	const element = (value) => (typeof value === 'string' ? one(value) : value);

	// Whether an element takes up room on the page.
	const shown = (value) => element(value).getClientRects().length > 0;

	// The text of an element on one line.
	const text = (value) => element(value).textContent.replace(/\s+/g, ' ').trim();

	// Changes a field and tells the page, as the browser does after a change by the user.
	const set = (selector, value) => {
		const field = one(selector);

		field.value = value;
		field.dispatchEvent(new Event('input', { bubbles: true }));
		field.dispatchEvent(new Event('change', { bubbles: true }));
	};

	return { all, one, shown, text, set };
})()
