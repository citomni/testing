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

use CitOmni\Testing\Runner;

/*
 * Run every suite under tests/ with the runner in this checkout. A package that uses
 * citomni/testing finds the runner in CITOMNI_TEST_VENDOR instead.
 *
 * Usage:
 *   php tests/run.php
 *   php tests/chromium/run.php    (one suite alone)
 */

require \dirname(__DIR__) . '/src/Runner.php';

exit(Runner::package(\dirname(__DIR__)));
