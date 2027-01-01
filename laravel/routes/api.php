<?php
use App\Http\Controllers\ApiController;
use Illuminate\Support\Facades\Route;
Route::get('/v1/health', fn () => response()->json(['status'=>'ok','api'=>'v1','runtime'=>'laravel']));
Route::any('/{path?}', ApiController::class)->where('path', '.*');
