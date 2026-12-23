<?php

use App\Http\Controllers\Auth\AdminSsoController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect('/admin'));

Route::get('/admin/sso/start', [AdminSsoController::class, 'start'])->name('admin.sso.start');
Route::get('/admin/sso/callback', [AdminSsoController::class, 'callback'])
    ->middleware('throttle:20,1')
    ->name('admin.sso.callback');
