<?php

use App\Http\Controllers\Admin\ActivityLogController;
use App\Http\Controllers\Admin\BookingController as AdminBookingController;
use App\Http\Controllers\Admin\CarController as AdminCarController;
use App\Http\Controllers\Admin\CategoryController as AdminCategoryController;
use App\Http\Controllers\Admin\CustomerController as AdminCustomerController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\DriverController as AdminDriverController;
use App\Http\Controllers\Admin\LoginController;
use App\Http\Controllers\Admin\PaymentController as AdminPaymentController;
use App\Http\Controllers\Admin\PricingController;
use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\BookingController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\VehicleController;
use Illuminate\Support\Facades\Route;

Route::get('/', [VehicleController::class, 'home'])->name('home');
Route::get('/armada', [VehicleController::class, 'index'])->name('vehicles.index');
Route::get('/armada/{car:slug}', [VehicleController::class, 'show'])->name('vehicles.show');
Route::view('/layanan', 'services')->name('services');
Route::view('/syarat-ketentuan', 'terms')->name('terms');
Route::view('/tentang-kami', 'about')->name('about');
Route::view('/kontak', 'contact')->name('contact');
Route::get('/booking/{car:slug}', [BookingController::class, 'create'])->name('bookings.create');
Route::post('/booking', [BookingController::class, 'store'])->middleware('throttle:5,1')->name('bookings.store');
Route::get('/booking/{reference}/dibuat', [BookingController::class, 'created'])->name('bookings.created');
Route::get('/lacak-booking', [BookingController::class, 'trackingForm'])->name('bookings.tracking-form');
Route::post('/lacak-booking', [BookingController::class, 'track'])->middleware('throttle:10,1')->name('bookings.track');
Route::post('/booking/{reference}/pembayaran', [PaymentController::class, 'store'])
    ->middleware('throttle:5,1')
    ->name('payments.store');

Route::middleware('guest')->group(function () {
    Route::get('/admin/login', [LoginController::class, 'create'])->name('admin.login');
    Route::post('/admin/login', [LoginController::class, 'store'])->middleware('throttle:5,1');
});

Route::middleware(['auth', 'admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/armada', [AdminCarController::class, 'index'])->name('cars.index');
    Route::get('/armada/buat', [AdminCarController::class, 'create'])->name('cars.create');
    Route::post('/armada', [AdminCarController::class, 'store'])->name('cars.store');
    Route::get('/armada/{car}/ubah', [AdminCarController::class, 'edit'])->name('cars.edit');
    Route::put('/armada/{car}', [AdminCarController::class, 'update'])->name('cars.update');
    Route::delete('/armada/{car}', [AdminCarController::class, 'deactivate'])->name('cars.deactivate');
    Route::delete('/foto-armada/{image}', [AdminCarController::class, 'destroyImage'])->name('cars.images.destroy');
    Route::get('/kategori', [AdminCategoryController::class, 'index'])->name('categories.index');
    Route::post('/kategori', [AdminCategoryController::class, 'store'])->name('categories.store');
    Route::put('/kategori/{category}', [AdminCategoryController::class, 'update'])->name('categories.update');
    Route::delete('/kategori/{category}', [AdminCategoryController::class, 'destroy'])->name('categories.destroy');
    Route::get('/sopir', [AdminDriverController::class, 'index'])->name('drivers.index');
    Route::get('/sopir/{driver}', [AdminDriverController::class, 'show'])->name('drivers.show');
    Route::post('/sopir', [AdminDriverController::class, 'store'])->name('drivers.store');
    Route::put('/sopir/{driver}', [AdminDriverController::class, 'update'])->name('drivers.update');
    Route::delete('/sopir/{driver}', [AdminDriverController::class, 'destroy'])->name('drivers.destroy');
    Route::get('/booking', [AdminBookingController::class, 'index'])->name('bookings.index');
    Route::get('/pelanggan', [AdminCustomerController::class, 'index'])->name('customers.index');
    Route::get('/pelanggan/{booking:reference}', [AdminCustomerController::class, 'show'])->name('customers.show');
    Route::get('/booking/{booking}', [AdminBookingController::class, 'show'])->name('bookings.show');
    Route::put('/booking/{booking}/status', [AdminBookingController::class, 'updateStatus'])->name('bookings.status');
    Route::put('/booking/{booking}/sopir', [AdminBookingController::class, 'assignDriver'])->name('bookings.driver');
    Route::get('/pembayaran', [AdminPaymentController::class, 'index'])->name('payments.index');
    Route::get('/pembayaran/{payment}/bukti', [AdminPaymentController::class, 'proof'])->name('payments.proof');
    Route::put('/pembayaran/{payment}/verifikasi', [AdminPaymentController::class, 'verify'])->name('payments.verify');
    Route::put('/pembayaran/{payment}/tolak', [AdminPaymentController::class, 'reject'])->name('payments.reject');
    Route::get('/laporan', [ReportController::class, 'index'])->name('reports.index');
    Route::get('/laporan/ekspor', [ReportController::class, 'export'])->name('reports.export');
    Route::get('/pengaturan', [SettingsController::class, 'index'])->name('settings.index');
    Route::put('/pengaturan', [SettingsController::class, 'update'])->name('settings.update');
    Route::get('/aktivitas', [ActivityLogController::class, 'index'])->name('activity-logs.index');
    Route::get('/harga', [PricingController::class, 'index'])->name('pricing.index');
    Route::get('/harga/{pricing}/edit', [PricingController::class, 'edit'])->name('pricing.edit');
    Route::put('/harga/{pricing}', [PricingController::class, 'update'])->name('pricing.update');
});
