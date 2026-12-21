<?php

declare(strict_types=1);
use Tests\TestCase;

/*
 * Pest configuration.
 *
 * Feature tests boot the framework (and therefore the MySQL connection), unit tests
 * stay framework-free so they run in milliseconds.
 */

require_once __DIR__.'/Support/catalog.php';
require_once __DIR__.'/Support/commerce.php';
require_once __DIR__.'/Support/images.php';
require_once __DIR__.'/Support/payments.php';
require_once __DIR__.'/Support/panels.php';

uses(TestCase::class)->in('Feature');
