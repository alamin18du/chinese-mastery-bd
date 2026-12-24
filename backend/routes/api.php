<?php

use App\Http\Controllers\Admin\AdminController;
use App\Http\Controllers\Admin\ImportController;
use App\Http\Controllers\Admin\RecordController;
use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\Billing\BillingController;
use App\Http\Controllers\Learn\AttemptController;
use App\Http\Controllers\Learn\CatalogController;
use App\Http\Controllers\Learn\FlashcardController;
use App\Http\Controllers\Learn\LearnerController;
use App\Http\Controllers\UpkeepController;
use Illuminate\Support\Facades\Route;

// Prefix /api/v1 is set in bootstrap/app.php.

Route::controller(CatalogController::class)->group(function () {
    Route::get('bootstrap', 'bootstrap');
    Route::get('announcements', 'announcements');
    Route::get('words', 'words');
    Route::get('words/random', 'randomWord');
    Route::get('words/daily', 'dailyWords');
    Route::get('words/{id}', 'showWord')->whereNumber('id');
    Route::get('dictionary', 'words');
    Route::get('topics', 'topics');
    Route::get('characters', 'characters');
    Route::get('characters/{hanzi}', 'showCharacter');
    Route::get('pinyin', 'pinyin');
    Route::get('grammar', 'grammar');
    Route::get('grammar/{id}', 'showGrammar')->whereNumber('id');
    Route::get('courses', 'courses');
    Route::get('courses/{slug}', 'showCourse');
    Route::get('lessons/{code}', 'showLesson');
    Route::get('articles', 'articles');
    Route::get('articles/{slug}', 'showArticle');
    Route::get('dictation', 'dictation');
    Route::get('speaking', 'speaking');
    Route::get('writing', 'writing');
    Route::get('tests', 'tests');
    Route::get('tests/{slug}', 'showTest');
    Route::get('plans', 'plans');
    Route::get('posts', 'posts');
    Route::get('posts/{slug}', 'showPost');
    Route::get('pages/{slug}', 'showPage');
    Route::get('sitemap', 'sitemap');
});
Route::get('upkeep', UpkeepController::class);
Route::post('questions/{id}/check', [LearnerController::class, 'checkAnswer'])->whereNumber('id');
Route::get('certificates/{serial}', [LearnerController::class, 'verifyCertificate']);

Route::controller(AuthController::class)->prefix('auth')->group(function () {
    Route::get('me', 'me');
    Route::middleware('throttle:auth')->group(function () {
        Route::post('register', 'register');
        Route::post('login', 'login');
        Route::post('two-factor', 'twoFactorChallenge');
        Route::post('forgot-password', 'forgotPassword');
        Route::post('reset-password', 'resetPassword');
    });
    Route::get('verify-email/{id}/{hash}', 'verifyEmail')->whereNumber('id')->name('verification.verify');
    Route::middleware('auth:sanctum')->group(function () {
        Route::post('logout', 'logout');
        Route::post('resend-verification', 'resendVerification')->middleware('throttle:3,1');
        Route::patch('profile', 'updateProfile');
        Route::middleware('throttle:auth')->group(function () {
            Route::post('password', 'changePassword');
            Route::delete('account', 'deleteAccount');
            Route::post('two-factor/setup', 'twoFactorSetup');
            Route::post('two-factor/confirm', 'twoFactorConfirm');
            Route::post('two-factor/disable', 'twoFactorDisable');
        });
    });
});

Route::middleware(['auth:sanctum', 'verified'])->group(function () {
    Route::controller(LearnerController::class)->prefix('me')->group(function () {
        Route::get('dashboard', 'dashboard');
        Route::post('progress', 'saveProgress');
        Route::post('bookmarks', 'toggleBookmark');
        Route::get('recordings', 'recordings');
        Route::post('recordings', 'storeRecording')->middleware(['throttle:30,1', 'keeps.files']);
        Route::get('recordings/{id}/audio', 'playRecording');
        Route::delete('recordings/{id}', 'deleteRecording');
        Route::post('writing', 'saveWriting');
        Route::get('certificates', 'certificates');
        Route::post('certificates', 'claimCertificate');
        Route::get('referrals', 'referrals');
    });
    Route::controller(FlashcardController::class)->prefix('flashcards')->group(function () {
        Route::get('/', 'queue');
        Route::post('/', 'add');
        Route::get('stats', 'stats');
        Route::post('{id}/review', 'review')->whereNumber('id');
        Route::delete('{id}', 'remove')->whereNumber('id');
    });
    Route::controller(AttemptController::class)->group(function () {
        Route::post('tests/{slug}/attempts', 'start');
        Route::get('attempts', 'history');
        Route::get('attempts/{id}', 'show')->whereNumber('id');
        Route::put('attempts/{id}/answers', 'answer')->whereNumber('id');
        Route::post('attempts/{id}/submit', 'submit')->whereNumber('id');
    });
    Route::controller(BillingController::class)->prefix('billing')->group(function () {
        Route::get('/', 'overview');
        Route::post('coupon', 'checkCoupon')->middleware('throttle:checkout');
        Route::post('checkout', 'checkout')->middleware('throttle:checkout');
        Route::get('payments/{reference}', 'show');
        Route::post('payments/{reference}/manual', 'submitManual')->middleware('throttle:checkout');
        Route::post('subscriptions/{id}/cancel', 'cancel')->whereNumber('id');
    });
});

// Called by payment providers. The outcome is always confirmed with the provider before anything changes.
Route::match(['get', 'post'], 'payments/{gateway}/return', [BillingController::class, 'gatewayReturn'])->name('payments.return');
Route::post('webhooks/{gateway}', [BillingController::class, 'webhook']);

Route::middleware(['auth:sanctum', 'can.do:admin.access', 'admin.2fa'])->prefix('admin')->group(function () {
    Route::controller(AdminController::class)->group(function () {
        Route::get('overview', 'overview');
        Route::get('reports', 'reports')->middleware('can.do:reports.view');
        Route::middleware('can.do:users.manage')->group(function () {
            Route::get('users', 'users');
            Route::get('users/{id}', 'showUser')->whereNumber('id');
            Route::patch('users/{id}', 'updateUser')->whereNumber('id');
            Route::post('users/{id}/password-reset', 'sendReset')->whereNumber('id');
            Route::get('roles', 'roles');
        });
        Route::put('roles/{role}', 'updateRole')->middleware('can.do:roles.manage');
        Route::middleware('can.do:billing.view')->group(function () {
            Route::get('payments', 'payments');
            Route::get('payments/export', 'exportPayments');
            Route::get('subscriptions', 'subscriptions');
        });
        Route::middleware('can.do:billing.manage')->group(function () {
            Route::post('payments/{payment}/decision', 'decidePayment');
            Route::post('payments/{payment}/refunds', 'refund');
            Route::post('users/{id}/subscriptions', 'grantPlan')->whereNumber('id');
        });
        Route::middleware('can.do:settings.manage')->group(function () {
            Route::get('settings', 'settings');
            Route::put('settings', 'updateSettings');
        });
        Route::get('logs', 'logs')->middleware('can.do:logs.view');
    });
    Route::controller(ImportController::class)->middleware('can.do:import.run')->group(function () {
        Route::get('imports', 'index');
        Route::post('imports', 'preview')->middleware('keeps.files');
        Route::post('imports/{batch}/commit', 'commit');
        Route::post('imports/{batch}/rollback', 'rollback');
        Route::get('export/{type}', 'export');
    });
    Route::controller(RecordController::class)->group(function () {
        Route::get('schema', 'schema');
        Route::post('audio-upload', 'uploadAudio');
        Route::prefix('records')->group(function () {
            Route::get('{key}', 'index');
            Route::get('{key}/options', 'options');
            Route::post('{key}', 'save');
            Route::post('{key}/transition', 'transition');
            Route::get('{key}/{id}', 'show')->whereNumber('id');
            Route::put('{key}/{id}', 'save')->whereNumber('id');
            Route::delete('{key}/{id}', 'destroy')->whereNumber('id');
            Route::post('{key}/{id}/restore/{version}', 'restore')->whereNumber(['id', 'version']);
        });
    });
});
