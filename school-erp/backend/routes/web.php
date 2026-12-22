<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

// The web app is served separately (ADR-004); this host only answers the API.
Route::get('/', static fn () => response()->json(['service' => config('app.name'), 'api' => url('/api/v1')]));
