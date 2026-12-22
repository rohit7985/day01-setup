<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
| Feature tests boot Laravel and use the seeded demo schools inside a transaction.
| Unit tests stay on plain PHPUnit for speed.
*/
pest()->extend(TestCase::class)->use(RefreshDatabase::class)->in('Feature', 'Integration');
