<?php

use App\Http\Controllers\Admin\ActivityLogController;
use App\Http\Controllers\Admin\BookingController as AdminBookingController;
use App\Http\Controllers\Admin\CalendarController;
use App\Http\Controllers\Admin\CarController as AdminCarController;
use App\Http\Controllers\Admin\CategoryController as AdminCategoryController;
use App\Http\Controllers\Admin\CustomerController as AdminCustomerController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\DriverController as AdminDriverController;
use App\Http\Controllers\Admin\ExportController;
use App\Http\Controllers\Admin\FaqController;
use App\Http\Controllers\Admin\LoginController;
use App\Http\Controllers\Admin\NotificationController as AdminNotificationController;
use App\Http\Controllers\Admin\PaymentController as AdminPaymentController;
use App\Http\Controllers\Admin\PricingController;
use App\Http\Controllers\Admin\PushSubscriptionController;
use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\Admin\RequirementController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\BookingController;
use App\Http\Controllers\BookingTrackingController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\VehicleController;
use Illuminate\Support\Facades\Route;

Route::get('/', [VehicleController::class, 'home'])->name('home');
Route::get('/sitemap.xml', SitemapController::class)->name('sitemap');
Route::get('/armada', [VehicleController::class, 'index'])->name('vehicles.index');
// GET /booking tanpa mobil dipilih: arahkan ramah ke armada, bukan 405.
Route::get('/booking', fn () => redirect()->route('vehicles.index'))->name('booking.index');
Route::get('/armada/{car:slug}', [VehicleController::class, 'show'])->name('vehicles.show');
Route::get('/ketersediaan/{car:slug}', [VehicleController::class, 'availability'])
    ->middleware('throttle:30,1')
    ->name('vehicles.availability');
Route::view('/layanan', 'services')->name('services');
Route::view('/syarat-ketentuan', 'terms')->name('terms');
Route::view('/tentang-kami', 'about')->name('about');
Route::view('/kontak', 'contact')->name('contact');
Route::view('/kebijakan-privasi', 'privacy')->name('privacy');
Route::get('/booking/estimasi', [BookingController::class, 'estimate'])
    ->middleware('throttle:30,1')
    ->name('bookings.estimate');
Route::get('/booking/{car:slug}', [BookingController::class, 'create'])->name('bookings.create');
Route::post('/booking/{car:slug}/draft', [BookingController::class, 'saveDraft'])
    ->middleware('throttle:60,1')
    ->name('bookings.draft');
Route::post('/booking', [BookingController::class, 'store'])->middleware('throttle:5,1')->name('bookings.store');
Route::get('/booking/{reference}/dibuat', [BookingController::class, 'created'])->name('bookings.created');
Route::post('/booking/{reference}/pembayaran', [PaymentController::class, 'store'])
    ->middleware('throttle:5,1')
    ->name('payments.store');

Route::get('/lacak-booking', [BookingTrackingController::class, 'show'])->name('booking.track');
Route::post('/lacak-booking', [BookingTrackingController::class, 'lookup'])->middleware('throttle:10,1')->name('booking.track.lookup');
Route::middleware('guest')->group(function () {
    Route::get('/admin/login', [LoginController::class, 'create'])->name('admin.login');
    Route::post('/admin/login', [LoginController::class, 'store'])->middleware('throttle:5,1');
});

Route::middleware(['auth', 'admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/armada', [AdminCarController::class, 'index'])->name('cars.index');
    Route::get('/kalender-armada', [CalendarController::class, 'index'])->name('calendar.index');
    Route::post('/kalender-armada/perawatan', [CalendarController::class, 'storeMaintenance'])->name('calendar.maintenance.store');
    Route::delete('/kalender-armada/perawatan/{period}', [CalendarController::class, 'destroyMaintenance'])->name('calendar.maintenance.destroy');
    Route::get('/armada/buat', [AdminCarController::class, 'create'])->name('cars.create');
    Route::post('/armada', [AdminCarController::class, 'store'])->name('cars.store');
    Route::get('/armada/{car}/ubah', [AdminCarController::class, 'edit'])->name('cars.edit');
    Route::put('/armada/{car}', [AdminCarController::class, 'update'])->name('cars.update');
    Route::delete('/armada/{car}', [AdminCarController::class, 'deactivate'])->name('cars.deactivate');
    Route::delete('/foto-armada/{image}', [AdminCarController::class, 'destroyImage'])->name('cars.images.destroy');
    Route::get('/faq', [FaqController::class, 'index'])->name('faqs.index');
    Route::get('/faq/buat', [FaqController::class, 'create'])->name('faqs.create');
    Route::post('/faq', [FaqController::class, 'store'])->name('faqs.store');
    Route::get('/faq/{faq}/ubah', [FaqController::class, 'edit'])->name('faqs.edit');
    Route::put('/faq/{faq}', [FaqController::class, 'update'])->name('faqs.update');
    Route::delete('/faq/{faq}', [FaqController::class, 'destroy'])->name('faqs.destroy');
    Route::get('/persyaratan', [RequirementController::class, 'index'])->name('requirements.index');
    Route::get('/persyaratan/buat', [RequirementController::class, 'create'])->name('requirements.create');
    Route::post('/persyaratan', [RequirementController::class, 'store'])->name('requirements.store');
    Route::get('/persyaratan/{requirement}/ubah', [RequirementController::class, 'edit'])->name('requirements.edit');
    Route::put('/persyaratan/{requirement}', [RequirementController::class, 'update'])->name('requirements.update');
    Route::delete('/persyaratan/{requirement}', [RequirementController::class, 'destroy'])->name('requirements.destroy');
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
    Route::get('/booking/ekspor', [ExportController::class, 'bookings'])->name('bookings.export');
    Route::get('/pelanggan/ekspor', [ExportController::class, 'customers'])->name('customers.export');
    Route::post('/pelanggan-dari-booking/sembunyikan', [AdminCustomerController::class, 'dismissDerived'])->name('customers.derived.dismiss');
        Route::resource('pelanggan', AdminCustomerController::class)->parameters(['pelanggan' => 'customer'])->names('customers');
        Route::post('pelanggan/{customer}/dokumen', [AdminCustomerController::class, 'storeDocument'])->name('customers.documents.store');
        Route::get('pelanggan/{customer}/dokumen/{document}', [AdminCustomerController::class, 'showDocument'])->name('customers.documents.show');
        Route::delete('pelanggan/{customer}/dokumen/{document}', [AdminCustomerController::class, 'destroyDocument'])->name('customers.documents.destroy');
    Route::get('/booking/{booking}', [AdminBookingController::class, 'show'])->name('bookings.show');
    Route::put('/booking/{booking}/status', [AdminBookingController::class, 'updateStatus'])->name('bookings.status');
        Route::put('/booking/{booking}/pembayaran-diterima', [AdminBookingController::class, 'paymentReceived'])->name('bookings.payment-received');
    Route::put('/booking/{booking}/sopir', [AdminBookingController::class, 'assignDriver'])->name('bookings.driver');
    Route::get('/pembayaran', [AdminPaymentController::class, 'index'])->name('payments.index');
    Route::get('/pembayaran/{payment}/bukti', [AdminPaymentController::class, 'proof'])->name('payments.proof');
    Route::put('/pembayaran/{payment}/verifikasi', [AdminPaymentController::class, 'verify'])->name('payments.verify');
    Route::put('/pembayaran/{payment}/tolak', [AdminPaymentController::class, 'reject'])->name('payments.reject');
    Route::get('/laporan', [ReportController::class, 'index'])->name('reports.index');
    Route::get('/laporan/ekspor', [ReportController::class, 'export'])->name('reports.export');
    Route::get('/notifikasi', [AdminNotificationController::class, 'index'])->name('notifications.index');
    Route::get('/notifikasi/poll', [AdminNotificationController::class, 'poll'])->name('notifications.poll');
    Route::post('/notifikasi/dibaca-semua', [AdminNotificationController::class, 'markAllAsRead'])->name('notifications.read-all');
    Route::post('/notifikasi/{notification}/dibaca', [AdminNotificationController::class, 'markAsRead'])->name('notifications.read');
    Route::post('/notifikasi/push-subscriptions', [PushSubscriptionController::class, 'store'])
        ->middleware('throttle:10,1')
        ->name('notifications.push-subscriptions.store');
    Route::delete('/notifikasi/push-subscriptions/{subscription}', [PushSubscriptionController::class, 'destroy'])
        ->middleware('throttle:10,1')
        ->name('notifications.push-subscriptions.destroy');
    Route::post('/notifikasi/push-test', [PushSubscriptionController::class, 'sendTest'])
        ->middleware('throttle:3,1')
        ->name('notifications.push-test');
    Route::get('/pengaturan', [SettingsController::class, 'index'])->name('settings.index');
    Route::put('/pengaturan', [SettingsController::class, 'update'])->name('settings.update');
    Route::get('/aktivitas', [ActivityLogController::class, 'index'])->name('activity-logs.index'); Route::redirect('/driver', '/admin/sopir'); Route::redirect('/aktivitas-admin', '/admin/aktivitas');
    Route::get('/harga', [PricingController::class, 'index'])->name('pricing.index');
    Route::post('/harga/mobil/{car}', [PricingController::class, 'store'])->name('pricing.store');
    Route::get('/harga/{pricing}/edit', [PricingController::class, 'edit'])->name('pricing.edit');
    Route::put('/harga/{pricing}', [PricingController::class, 'update'])->name('pricing.update');
});
