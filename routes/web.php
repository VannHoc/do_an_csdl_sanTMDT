<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Seller\ProductController;
use App\Http\Controllers\CartController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\SubOrderController;
use App\Http\Controllers\ReviewController;
use App\Http\Controllers\RevenueController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\AuthController;
use App\Http\Middleware\EnsureAccountUnlocked;
use App\Http\Controllers\CatalogController;
use App\Http\Controllers\ShopController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\CouponController;
use App\Http\Controllers\AccountAdministrationController;

Route::get('/', function () {
    return view('storefront');
});

Route::post('/register', [AuthController::class, 'register'])->name('register');
Route::post('/login', [AuthController::class, 'login'])->name('login');
Route::get('/products', [CatalogController::class, 'index'])->name('catalog.index');
Route::get('/openapi.yaml', fn () => response()->file(base_path('docs/api/dt05.openapi.yaml'), ['Content-Type' => 'application/yaml; charset=utf-8']))->name('openapi');
Route::get('/categories', [CategoryController::class, 'index'])->name('categories.index');
Route::middleware(['auth', EnsureAccountUnlocked::class])->get('/me', [AuthController::class, 'me'])->name('me');
Route::middleware(['auth', EnsureAccountUnlocked::class])->post('/logout', [AuthController::class, 'logout'])->name('logout');

Route::middleware(['auth', EnsureAccountUnlocked::class])->prefix('seller/products')->name('seller.products.')->group(function (): void {
    Route::get('/', [ProductController::class, 'index'])->name('index');
    Route::post('/', [ProductController::class, 'store'])->name('store');
    Route::get('/{product}', [ProductController::class, 'show'])->whereNumber('product')->name('show');
    Route::put('/{product}', [ProductController::class, 'update'])->whereNumber('product')->name('update');
    Route::put('/{product}/classification', [ProductController::class, 'setClassification'])
        ->whereNumber('product')->name('classification.update');
    Route::post('/{product}/variants', [ProductController::class, 'storeVariant'])->whereNumber('product')->name('variants.store');
    Route::put('/{product}/variants/{variant}', [ProductController::class, 'updateVariant'])
        ->whereNumber('product')->whereNumber('variant')->name('variants.update');
    Route::patch('/{product}/variants/{variant}/stock', [ProductController::class, 'adjustStock'])
        ->whereNumber('product')->whereNumber('variant')->name('variants.stock');
    Route::delete('/{product}/variants/{variant}', [ProductController::class, 'stopVariant'])
        ->whereNumber('product')->whereNumber('variant')->name('variants.destroy');
    Route::delete('/{product}', [ProductController::class, 'destroy'])->whereNumber('product')->name('destroy');
});

Route::middleware(['auth', EnsureAccountUnlocked::class])->prefix('cart')->name('cart.')->group(function (): void {
    Route::get('/items', [CartController::class, 'index'])->name('items.index');
    Route::post('/items', [CartController::class, 'store'])->name('items.store');
    Route::put('/items/{variant}', [CartController::class, 'update'])->whereNumber('variant')->name('items.update');
    Route::delete('/items/{variant}', [CartController::class, 'destroy'])->whereNumber('variant')->name('items.destroy');
});

Route::middleware(['auth', EnsureAccountUnlocked::class])->get('/orders', [OrderController::class, 'index'])->name('orders.index');
Route::middleware(['auth', EnsureAccountUnlocked::class])->get('/seller/orders', [SubOrderController::class, 'sellerIndex'])->name('seller.orders.index');
Route::middleware(['auth', EnsureAccountUnlocked::class])->post('/orders', [OrderController::class, 'store'])->name('orders.store');
Route::middleware(['auth', EnsureAccountUnlocked::class])->post('/orders/{order}/payment', [PaymentController::class, 'store'])
    ->whereNumber('order')->name('orders.payment.store');
Route::middleware(['auth', EnsureAccountUnlocked::class])->delete('/orders/sub-orders/{subOrder}', [SubOrderController::class, 'cancel'])
    ->whereNumber('subOrder')->name('orders.sub-orders.cancel');
Route::middleware(['auth', EnsureAccountUnlocked::class])->patch('/orders/sub-orders/{subOrder}/ship', [SubOrderController::class, 'ship'])
    ->whereNumber('subOrder')->name('orders.sub-orders.ship');
Route::middleware(['auth', EnsureAccountUnlocked::class])->patch('/orders/sub-orders/{subOrder}/received', [SubOrderController::class, 'receive'])
    ->whereNumber('subOrder')->name('orders.sub-orders.received');
Route::middleware(['auth', EnsureAccountUnlocked::class])->post('/order-items/{orderItem}/reviews', [ReviewController::class, 'store'])
    ->whereNumber('orderItem')->name('order-items.reviews.store');
Route::middleware(['auth', EnsureAccountUnlocked::class])->get('/revenue', [RevenueController::class, 'index'])->name('revenue.index');

Route::middleware(['auth', EnsureAccountUnlocked::class])->get('/my-shop', [ShopController::class, 'mine'])->name('shops.mine');
Route::middleware(['auth', EnsureAccountUnlocked::class])->post('/my-shop', [ShopController::class, 'apply'])->name('shops.apply');

Route::middleware(['auth', EnsureAccountUnlocked::class, 'admin'])->prefix('admin')->name('admin.')->group(function (): void {
    Route::get('/shops', [ShopController::class, 'adminIndex'])->name('shops.index');
    Route::patch('/shops/{shop}/review', [ShopController::class, 'review'])->whereNumber('shop')->name('shops.review');
    Route::patch('/shops/{shop}/suspension', [ShopController::class, 'suspend'])->whereNumber('shop')->name('shops.suspension');
    Route::get('/categories', [CategoryController::class, 'index'])->name('categories.index');
    Route::post('/categories', [CategoryController::class, 'store'])->name('categories.store');
    Route::put('/categories/{category}', [CategoryController::class, 'update'])->whereNumber('category')->name('categories.update');
    Route::delete('/categories/{category}', [CategoryController::class, 'destroy'])->whereNumber('category')->name('categories.destroy');
    Route::get('/coupons', [CouponController::class, 'index'])->name('coupons.index');
    Route::post('/coupons', [CouponController::class, 'store'])->name('coupons.store');
    Route::put('/coupons/{coupon}', [CouponController::class, 'update'])->whereNumber('coupon')->name('coupons.update');
    Route::patch('/coupons/{coupon}/active', [CouponController::class, 'setActive'])->whereNumber('coupon')->name('coupons.active');
    Route::get('/users', [AccountAdministrationController::class, 'index'])->name('users.index');
    Route::patch('/users/{user}/lock', [AccountAdministrationController::class, 'lock'])->whereNumber('user')->name('users.lock');
    Route::patch('/users/{user}/unlock', [AccountAdministrationController::class, 'unlock'])->whereNumber('user')->name('users.unlock');
});
