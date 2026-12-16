<?php

use App\Http\Controllers\ProductSearchController;
use App\Http\Controllers\RevenueController;
use Illuminate\Support\Facades\Route;

Route::get('/', ProductSearchController::class);
Route::get('/tim-kiem', ProductSearchController::class)->name('search');
Route::get('/doanh-thu', [RevenueController::class, 'index'])->name('revenue');
Route::post('/doanh-thu/dang-nhap', [RevenueController::class, 'login'])->middleware('throttle:6,1')->name('revenue.login');
Route::post('/doanh-thu/dang-xuat', [RevenueController::class, 'logout'])->name('revenue.logout');
