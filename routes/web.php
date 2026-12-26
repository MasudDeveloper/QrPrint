<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\ShopController;
use App\Http\Controllers\CustomerPrintController;
use App\Http\Controllers\Api\AgentController;
use App\Http\Controllers\Api\SmsListenerController;
use App\Models\Setting;

/*
|--------------------------------------------------------------------------
| Public Homepage
|--------------------------------------------------------------------------
*/
Route::get('/', function () {
    $videoUrl = Setting::get('homepage_video_url');
    $videoTitle = Setting::get('homepage_video_title', 'কীভাবে ২ মিনিটে কাস্টমার নিজে নিজে প্রিন্ট করবে — লাইভ ভিডিও ডেমো');
    return view('welcome', compact('videoUrl', 'videoTitle'));
})->name('home');

Route::get('/office', function () {
    return view('pages.office');
})->name('office');

Route::get('/features', function () {
    return view('features');
})->name('features');

Route::get('/how-it-works', function () {
    return view('how-it-works');
})->name('how_it_works');

Route::get('/faq', function () {
    return view('faq');
})->name('faq');

Route::get('/privacy-policy', function () {
    return view('pages.privacy');
})->name('privacy_policy');

Route::get('/terms', function () {
    return view('pages.terms');
})->name('terms');

Route::get('/refund-policy', function () {
    return view('pages.refund');
})->name('refund_policy');

Route::get('/sitemap.xml', function () {
    $baseUrl = config('app.url', url('/'));
    $now = now()->toAtomString();

    $staticRoutes = [
        ['loc' => $baseUrl . '/', 'priority' => '1.0', 'changefreq' => 'weekly'],
        ['loc' => $baseUrl . '/office', 'priority' => '0.9', 'changefreq' => 'monthly'],
        ['loc' => $baseUrl . '/features', 'priority' => '0.9', 'changefreq' => 'monthly'],
        ['loc' => $baseUrl . '/how-it-works', 'priority' => '0.8', 'changefreq' => 'monthly'],
        ['loc' => $baseUrl . '/faq', 'priority' => '0.8', 'changefreq' => 'monthly'],
        ['loc' => $baseUrl . '/contact', 'priority' => '0.7', 'changefreq' => 'monthly'],
        ['loc' => $baseUrl . '/register', 'priority' => '0.9', 'changefreq' => 'monthly'],
        ['loc' => $baseUrl . '/login', 'priority' => '0.6', 'changefreq' => 'monthly'],
        ['loc' => $baseUrl . '/privacy-policy', 'priority' => '0.5', 'changefreq' => 'yearly'],
        ['loc' => $baseUrl . '/terms', 'priority' => '0.5', 'changefreq' => 'yearly'],
        ['loc' => $baseUrl . '/refund-policy', 'priority' => '0.5', 'changefreq' => 'yearly'],
    ];

    $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
    $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";

    foreach ($staticRoutes as $r) {
        $xml .= "  <url>\n";
        $xml .= "    <loc>{$r['loc']}</loc>\n";
        $xml .= "    <lastmod>{$now}</lastmod>\n";
        $xml .= "    <changefreq>{$r['changefreq']}</changefreq>\n";
        $xml .= "    <priority>{$r['priority']}</priority>\n";
        $xml .= "  </url>\n";
    }

    $shops = \App\Models\Shop::where('is_active', true)->select('slug', 'updated_at')->get();
    foreach ($shops as $s) {
        $loc = $baseUrl . '/print/' . $s->slug;
        $mod = $s->updated_at ? $s->updated_at->toAtomString() : $now;
        $xml .= "  <url>\n";
        $xml .= "    <loc>{$loc}</loc>\n";
        $xml .= "    <lastmod>{$mod}</lastmod>\n";
        $xml .= "    <changefreq>daily</changefreq>\n";
        $xml .= "    <priority>0.7</priority>\n";
        $xml .= "  </url>\n";
    }

    $xml .= '</urlset>';

    return response($xml, 200, ['Content-Type' => 'application/xml']);
})->name('sitemap');

Route::get('/contact', function () {
    return view('contact');
})->name('contact');

Route::post('/contact', function (\Illuminate\Http\Request $request) {
    $request->validate([
        'name' => 'required|string|max:100',
        'phone' => 'required|string|max:20',
        'message' => 'required|string|max:1000',
    ]);

    \App\Models\ContactMessage::create($request->only('name', 'phone', 'message'));

    return back()->with('success', 'ধন্যবাদ! আপনার বার্তাটি সফলভাবে পাঠানো হয়েছে। আমাদের টিম খুব দ্রুত আপনার সাথে যোগাযোগ করবে।');
})->middleware('throttle:5,1')->name('contact.submit');

/*
|--------------------------------------------------------------------------
| Authentication Routes
|--------------------------------------------------------------------------
*/
Route::get('/login', [AuthController::class, 'showLoginForm'])->name('login');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
Route::get('/register', [AuthController::class, 'showRegisterForm'])->name('register');
Route::get('/register/office', function () {
    return redirect()->route('register', ['type' => 'office']);
})->name('register.office');
Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:10,1');
Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

// Password Reset Routes
Route::get('/forgot-password', [AuthController::class, 'showForgotPasswordForm'])->name('password.request');
Route::post('/forgot-password', [AuthController::class, 'sendResetLinkEmail'])->middleware('throttle:5,1')->name('password.email');
Route::get('/reset-password/{token}', [AuthController::class, 'showResetPasswordForm'])->name('password.reset');
Route::post('/reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:10,1')->name('password.update');

/*
|--------------------------------------------------------------------------
| Super Admin Routes (Protected)
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'super_admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/dashboard', [AdminController::class, 'dashboard'])->name('dashboard');
    Route::get('/live-status', [AdminController::class, 'liveStatus'])->name('live_status');
    Route::get('/settings', [AdminController::class, 'settings'])->name('settings');
    Route::post('/settings', [AdminController::class, 'updateSettings'])->name('settings.update');
    Route::post('/settings/test-email', [AdminController::class, 'sendTestEmail'])->name('settings.test_email');
    Route::get('/shops', [AdminController::class, 'shops'])->name('shops');
    Route::post('/shops/{shop}/toggle', [AdminController::class, 'toggleShopStatus'])->name('shops.toggle');
    Route::post('/shops/{shop}/plan', [AdminController::class, 'updateShopPlan'])->name('shops.plan');
    Route::post('/shops/{shop}/login', [AdminController::class, 'loginAsShop'])->name('shops.login_as');
    Route::get('/subscriptions', [AdminController::class, 'subscriptions'])->name('subscriptions');
    Route::get('/subscriptions/live', [AdminController::class, 'liveSubscriptions'])->name('subscriptions.live');
    Route::post('/subscriptions/{subscription}/approve', [AdminController::class, 'approveSubscription'])->name('subscriptions.approve');
    Route::post('/subscriptions/{subscription}/reject', [AdminController::class, 'rejectSubscription'])->name('subscriptions.reject');
    Route::get('/messages', [AdminController::class, 'contactMessages'])->name('messages');
    Route::get('/print-jobs', [AdminController::class, 'printJobs'])->name('jobs');
    Route::post('/jobs/{job}/approve', [AdminController::class, 'approvePayment'])->name('jobs.approve');
    Route::post('/jobs/{job}/reprint', [AdminController::class, 'reprintJob'])->name('jobs.reprint');
    Route::post('/jobs/{job}/cancel', [AdminController::class, 'cancelJob'])->name('jobs.cancel');

    // System Crash & Error Logs
    Route::get('/logs', [AdminController::class, 'systemLogs'])->name('logs');
    Route::get('/logs/{log}/details', [AdminController::class, 'systemLogDetails'])->name('logs.details');
    Route::post('/logs/{log}/resolve', [AdminController::class, 'resolveSystemLog'])->name('logs.resolve');
    Route::post('/logs/{log}/unresolve', [AdminController::class, 'unresolveSystemLog'])->name('logs.unresolve');
    Route::delete('/logs/{log}', [AdminController::class, 'deleteSystemLog'])->name('logs.delete');
    Route::post('/logs/clear', [AdminController::class, 'clearSystemLogs'])->name('logs.clear');
    Route::post('/logs/raw/clear', [AdminController::class, 'clearRawLog'])->name('logs.raw.clear');
    Route::post('/logs/test-crash', [AdminController::class, 'testCrash'])->name('logs.test_crash');
});

// Impersonation Revert Route
Route::get('/admin/revert-impersonation', [AdminController::class, 'revertImpersonation'])->name('admin.revert_impersonation');

/*
|--------------------------------------------------------------------------
| Shop Owner Routes (Protected)
|--------------------------------------------------------------------------
*/
Route::middleware(['auth'])->prefix('shop')->name('shop.')->group(function () {
    Route::get('/dashboard', [ShopController::class, 'dashboard'])->name('dashboard');
    Route::get('/live-status', [ShopController::class, 'liveStatus'])->name('live_status');
    Route::post('/jobs/{job}/approve', [ShopController::class, 'approvePayment'])->name('jobs.approve');
    Route::post('/jobs/{job}/cancel', [ShopController::class, 'cancelJob'])->name('jobs.cancel');
    Route::post('/jobs/{job}/reprint', [ShopController::class, 'reprintJob'])->name('jobs.reprint');
    Route::get('/jobs/{job}/slip', [ShopController::class, 'printJobSlip'])->name('jobs.slip');
    Route::get('/sync-status', [ShopController::class, 'syncStatus'])->name('sync_status');
    Route::get('/qr-poster', [ShopController::class, 'qrPoster'])->name('qr_poster');
    Route::get('/rates', [ShopController::class, 'rates'])->name('rates');
    Route::post('/rates', [ShopController::class, 'updateRates'])->name('rates.update');
    Route::get('/printers', [ShopController::class, 'printers'])->name('printers');
    Route::post('/printers', [ShopController::class, 'addPrinter'])->name('printers.add');
    Route::delete('/printers/{printer}', [ShopController::class, 'deletePrinter'])->name('printers.delete');
    Route::get('/subscription', [ShopController::class, 'subscription'])->name('subscription');
    Route::post('/subscription/purchase', [ShopController::class, 'purchaseSubscription'])->name('subscription.purchase');
    Route::get('/subscription/status', [ShopController::class, 'subscriptionStatus'])->name('subscription.status');
    Route::get('/agent-setup', [ShopController::class, 'agentSetup'])->name('agent_setup');
    Route::post('/agent-setup/regenerate-token', [ShopController::class, 'regenerateToken'])->name('agent_token.regenerate');
    Route::get('/agent-download/zip', [ShopController::class, 'downloadAgentZip'])->name('agent_download_zip');
    Route::get('/agent-download/exe', [ShopController::class, 'downloadAgentExe'])->name('agent_download_exe');
    Route::get('/agent-download/config', [ShopController::class, 'downloadAgentConfig'])->name('agent_download_config');
    Route::get('/agent-download/apk', [ShopController::class, 'downloadAndroidApk'])->name('agent_download_apk');

    // Instant / Share-to-Print Routes for Shop Owners
    Route::match(['get', 'post'], '/quick-print', [ShopController::class, 'quickPrint'])->name('quick_print');
    Route::get('/quick-print/preview/{filename}', [ShopController::class, 'previewTempFile'])->name('quick_print.preview');
    Route::post('/quick-print/submit', [ShopController::class, 'submitQuickPrint'])->name('quick_print.submit');
    Route::post('/quick-print/delete-temp', [ShopController::class, 'deleteTempShareFile'])->name('quick_print.delete_temp');

    // Earnings & Transaction Reports (PDF / Excel / CSV Export)
    Route::get('/reports', [ShopController::class, 'reports'])->name('reports');
    Route::get('/reports/export', [ShopController::class, 'exportReportCsv'])->name('reports.export');
    Route::get('/reports/print', [ShopController::class, 'printReport'])->name('reports.print');
});

// PWA Web Share Target Public Handler (exempt from CSRF, redirects to authenticated quick-print)
Route::match(['get', 'post'], '/shop/share-target', [ShopController::class, 'handleShareTarget'])->middleware('throttle:30,1')->name('shop.share_target');

// Direct Public Download with an expiring signed link (For external Download Managers like FDM/IDM)
Route::get('/download/package/{shop}', [ShopController::class, 'downloadAgentZipPublic'])->middleware(['signed', 'throttle:20,1'])->name('agent_download_zip_public');

/*
|--------------------------------------------------------------------------
| Customer Public Mobile Print Portal & Office Mode
|--------------------------------------------------------------------------
*/
Route::get('/print/{slug}', [CustomerPrintController::class, 'showUploadPage'])->name('customer.upload');
Route::post('/print/{slug}', [CustomerPrintController::class, 'submitJob'])->middleware('throttle:print-submit')->name('customer.submit');
Route::get('/print/{slug}/nid', [CustomerPrintController::class, 'showNidUploadPage'])->name('customer.nid_upload');
Route::post('/print/{slug}/nid', [CustomerPrintController::class, 'submitNidJob'])->middleware('throttle:print-submit')->name('customer.nid_submit');

// Dedicated Office Mode Routes (Zero payment, instant silent print for office workers)
Route::get('/office/{slug}', [CustomerPrintController::class, 'showOfficeUploadPage'])->name('customer.office_upload');
Route::post('/office/{slug}', [CustomerPrintController::class, 'submitOfficeJob'])->middleware('throttle:print-submit')->name('customer.office_submit');
Route::get('/office/{slug}/nid', [CustomerPrintController::class, 'showOfficeNidUploadPage'])->name('customer.office_nid_upload');
Route::post('/office/{slug}/nid', [CustomerPrintController::class, 'submitOfficeNidJob'])->middleware('throttle:print-submit')->name('customer.office_nid_submit');

Route::get('/print/status/{jobToken}', [CustomerPrintController::class, 'jobStatus'])->name('customer.status');
Route::get('/api/customer/status/{jobToken}', [CustomerPrintController::class, 'apiJobStatus']);

// bKash Merchant Checkout API Routes
Route::get('/payment/bkash/checkout/{jobToken}', [\App\Http\Controllers\PaymentController::class, 'initiateBkash'])->middleware('throttle:20,1')->name('payment.bkash.checkout');
Route::get('/payment/bkash/callback/{jobToken}', [\App\Http\Controllers\PaymentController::class, 'bkashCallback'])->middleware('throttle:20,1')->name('payment.bkash.callback');

// AI Document Auto-Crop & Perspective Detection Routes
Route::post('/api/ai/auto-crop-document', [CustomerPrintController::class, 'autoCropDocument'])->middleware('throttle:ai')->name('api.ai.auto_crop');
Route::post('/api/ai/detect-corners', [CustomerPrintController::class, 'detectDocumentCorners'])->middleware('throttle:ai')->name('api.ai.detect_corners');

/*
|--------------------------------------------------------------------------
| Windows Agent & Android SMS Listener APIs
|--------------------------------------------------------------------------
*/
Route::prefix('api/agent')->group(function () {
    Route::get('/jobs', [AgentController::class, 'pollJobs']);
    Route::get('/jobs/{jobToken}/file', [AgentController::class, 'downloadJobFile']);
    Route::post('/jobs/{jobToken}/printed', [AgentController::class, 'markJobPrinted']);
    Route::post('/jobs/{jobToken}/failed', [AgentController::class, 'markJobFailed']);
    Route::post('/heartbeat', [AgentController::class, 'heartbeat']);
});

Route::post('/api/app/heartbeat', [SmsListenerController::class, 'appHeartbeat']);
Route::post('/api/webhook/sms-payment', [SmsListenerController::class, 'receiveSms']);

