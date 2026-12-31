<?php
use App\Http\Controllers\HealthController;
use Illuminate\Support\Facades\Route;
Route::get('/laravel-health', HealthController::class);
Route::view('/laravel', 'app');
