<?php

use App\Http\Controllers\RedirectController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return response()->json(['name' => 'Shortify API', 'status' => 'ok', 'docs' => '/api/links']);
});

// catches every /{something}, so it has to stay the last route
Route::get('/{slug}', RedirectController::class)->where('slug', '[A-Za-z0-9_-]+');
