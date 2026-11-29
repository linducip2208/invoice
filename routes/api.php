<?php

use App\Http\Controllers\Api\V1\ApiController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Public API (v1) — bearer token, workspace-scoped
|--------------------------------------------------------------------------
|
| Tokens are created at /api-tokens (Business plan). Every response is scoped
| explicitly to the token's workspace; the API is stateless (no session).
|
*/

Route::prefix('v1')->middleware('throttle:api-token')->group(function () {
    Route::get('me', [ApiController::class, 'me'])
        ->middleware('api.token:profile.read')
        ->name('api.v1.me');

    Route::get('invoices', [ApiController::class, 'invoices'])
        ->middleware('api.token:invoices.read')
        ->name('api.v1.invoices');
});
