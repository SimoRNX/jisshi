<?php
use App\Http\Controllers\HealthController;
use App\Http\Controllers\JisshiController;
use Illuminate\Support\Facades\Route;
Route::get('/laravel-health', HealthController::class);
Route::any('/', JisshiController::class)->name('jisshi.home');
Route::any('/index.php', JisshiController::class)->name('jisshi.index');
Route::fallback(JisshiController::class);
