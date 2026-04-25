<?php

use Illuminate\Support\Facades\Route;

// Only needed for health check — all real routes are in api.php
Route::get('/', function () {
    return response()->json(['message' => 'Ventur API is running.']);
});