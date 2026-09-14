<?php

use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| Feature and architecture tests boot the Laravel application. Unit tests
| stay framework-free unless a file opts in explicitly.
|
| Database traits (RefreshDatabase and friends) are deliberately NOT applied
| globally: every test that needs the database must opt in per file, and
| Tests\TestCase refuses to run them outside the vth_platform_test database.
|
*/

pest()->extend(TestCase::class)->in('Feature', 'Arch');
