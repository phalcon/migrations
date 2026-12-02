<?php

/**
 * This file is part of the Phalcon Migrations.
 *
 * (c) Phalcon Team <team@phalcon.io>
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

declare(strict_types=1);

/**
 * The changes that the lists of known failures need, from the records of the
 * last run of the round-trip tests (composer round-trip-report). The exit code
 * is 1 when a list needs a change.
 *
 * @see tests/RoundTrip/README.md
 */

use Phalcon\Migrations\Tests\RoundTrip\RoundTripReport;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

$report = RoundTripReport::report(dirname(__DIR__) . '/_output/round-trip');
echo $report['text'];

exit($report['changed'] ? 1 : 0);
