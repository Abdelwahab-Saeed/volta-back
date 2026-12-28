<?php
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\CategoryController;
use App\Http\Controllers\Admin\ProductController;
use App\Http\Controllers\Admin\OrderController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\AuthController;
use App\Http\Controllers\Admin\CouponController;
use App\Http\Controllers\Admin\BannerController;
use App\Http\Controllers\Admin\PostController as AdminPostController;
use App\Http\Controllers\Admin\ProductFeatureController;
use App\Http\Controllers\Admin\ProductImageController;
use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\Admin\SettingController;
use App\Http\Controllers\Admin\NotificationController;

Route::get('/', function () {
    return view('welcome');
});

// Admin Auth Routes
Route::get('admin/login', [AuthController::class, 'showLogin'])->name('admin.login');
Route::post('admin/login', [AuthController::class, 'login'])->name('admin.login.post');

// Admin Password Reset Routes
Route::get('admin/forgot-password', [AuthController::class, 'showForgotPasswordForm'])->name('admin.password.request');
Route::post('admin/forgot-password', [AuthController::class, 'sendResetLinkEmail'])->name('admin.password.email');
Route::get('admin/reset-password/{token}', [AuthController::class, 'showResetPasswordForm'])->name('admin.password.reset');
Route::post('admin/reset-password', [AuthController::class, 'resetPassword'])->name('admin.password.update');

Route::prefix('admin')->name('admin.')->middleware(['auth', 'admin'])->group(function () {
    // Basic Dashboard
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    // Resource CRUDs
    Route::resource('categories', CategoryController::class);
    Route::put('categories/{category}/update-order', [CategoryController::class, 'updateOrder'])->name('categories.update-order');
    Route::resource('products', ProductController::class);
    Route::put('products/{product}/update-order', [ProductController::class, 'updateOrder'])->name('products.update-order');
    Route::resource('users', UserController::class);
    Route::resource('orders', OrderController::class)->only(['index', 'show', 'update']);
    Route::put('payments/{payment}/refunded', [OrderController::class, 'markRefunded'])->name('payments.refunded');
    Route::resource('coupons', CouponController::class);
    Route::resource('offers', App\Http\Controllers\Admin\OfferController::class)->except(['show']);
    Route::resource('banners', BannerController::class);
    Route::resource('posts', AdminPostController::class);

    // Home page company content
    Route::resource('partners', App\Http\Controllers\Admin\PartnerController::class)->except(['show']);
    Route::resource('certificates', App\Http\Controllers\Admin\CertificateController::class)->except(['show']);
    Route::resource('team-members', App\Http\Controllers\Admin\TeamMemberController::class)->except(['show']);

    // "Become a distributor" requests
    Route::resource('distributor-requests', App\Http\Controllers\Admin\DistributorRequestController::class);
    Route::patch('distributor-requests/{distributor_request}/status', [App\Http\Controllers\Admin\DistributorRequestController::class, 'updateStatus'])->name('distributor-requests.status');

    // Product Features
    Route::get('products/{product}/features', [ProductFeatureController::class, 'index'])->name('products.features.index');
    Route::post('products/{product}/features', [ProductFeatureController::class, 'store'])->name('products.features.store');
    Route::put('features/{feature}', [ProductFeatureController::class, 'update'])->name('features.update');
    Route::delete('features/{feature}', [ProductFeatureController::class, 'destroy'])->name('features.destroy');

    // Product Images
    Route::get('products/{product}/images', [ProductImageController::class, 'index'])->name('products.images.index');
    Route::post('products/{product}/images', [ProductImageController::class, 'store'])->name('products.images.store');
    Route::delete('images/{image}', [ProductImageController::class, 'destroy'])->name('images.destroy');

    // Reports
    Route::get('reports/sold-products', [ReportController::class, 'soldProducts'])->name('reports.sold_products');

    // Settings
    Route::get('settings', [SettingController::class, 'index'])->name('settings.index');
    Route::post('settings', [SettingController::class, 'store'])->name('settings.store');

    // About us page (storefront)
    Route::get('about-page', [App\Http\Controllers\Admin\AboutPageController::class, 'edit'])->name('about-page.edit');
    Route::post('about-page', [App\Http\Controllers\Admin\AboutPageController::class, 'update'])->name('about-page.update');

    // Notifications
    Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('notifications/{id}/read', [NotificationController::class, 'markAsRead'])->name('notifications.read');
    Route::post('notifications/read-all', [NotificationController::class, 'markAllAsRead'])->name('notifications.readAll');
});
