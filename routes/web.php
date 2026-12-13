<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\FinanceController;
use App\Http\Controllers\TelegramController;
use App\Http\Middleware\RequirePermanentPassword;
use Illuminate\Support\Facades\Route;

Route::post('/webhooks/telegram', [TelegramController::class, 'webhook']);
Route::post('/webhooks/telegram/{publicId}', [TelegramController::class, 'webhook'])->whereUuid('publicId');

Route::middleware('guest')->group(function () {
    Route::view('/masuk', 'auth', ['register' => false])->name('login');
    Route::post('/masuk', [AccountController::class, 'login'])->middleware('throttle:10,1');
    Route::view('/daftar', 'auth', ['register' => true])->name('register');
    Route::post('/daftar', [AccountController::class, 'register'])->middleware('throttle:5,1');
});

Route::middleware('auth')->group(function () {
    Route::post('/keluar', [AccountController::class, 'logout'])->name('logout');
    Route::view('/kata-sandi', 'password')->name('password.form');
    Route::post('/kata-sandi', [AccountController::class, 'password'])->name('password.save');

    Route::middleware(RequirePermanentPassword::class)->group(function () {
        Route::get('/', [FinanceController::class, 'dashboard'])->name('dashboard');
        Route::get('/dompet', [FinanceController::class, 'wallets'])->name('wallets');
        Route::post('/dompet', [FinanceController::class, 'createWallet'])->name('wallets.create');
        Route::patch('/dompet/{wallet}', [FinanceController::class, 'updateWallet'])->whereNumber('wallet')->name('wallets.update');
        Route::get('/kategori', [FinanceController::class, 'categories'])->name('categories');
        Route::post('/kategori', [FinanceController::class, 'createCategory'])->name('categories.create');
        Route::patch('/kategori/{category}', [FinanceController::class, 'updateCategory'])->whereNumber('category')->name('categories.update');
        Route::get('/catat', [FinanceController::class, 'transactionForm'])->name('transactions');
        Route::post('/catat', [FinanceController::class, 'createEntry'])->name('entries.create');
        Route::post('/transfer', [FinanceController::class, 'transfer'])->name('transfers.create');
        Route::post('/buku-kas/{entry}/batalkan', [FinanceController::class, 'reverse'])->name('entries.reverse');
        Route::get('/tabungan', [FinanceController::class, 'goals'])->name('goals');
        Route::post('/tabungan', [FinanceController::class, 'createGoal'])->name('goals.create');
        Route::post('/tabungan/{goal}/mutasi', [FinanceController::class, 'moveGoal'])->name('goals.move');
        Route::get('/buku-kas', [FinanceController::class, 'monthly'])->name('ledger');
        Route::get('/buku-kas/pdf', [FinanceController::class, 'download'])->name('ledger.pdf');
        Route::get('/keluarga', [AccountController::class, 'profile'])->name('profile');
        Route::post('/keluarga/istri', [AccountController::class, 'addWife'])->name('profile.wife');
        Route::get('/telegram', [TelegramController::class, 'settings'])->name('telegram');
        Route::post('/telegram/bot', [TelegramController::class, 'saveBot'])->middleware('throttle:10,1')->name('telegram.bot.save');
        Route::delete('/telegram/bot', [TelegramController::class, 'disableBot'])->name('telegram.bot.disable');
        Route::put('/telegram/ai', [TelegramController::class, 'saveAi'])->name('telegram.ai.save');
        Route::post('/telegram/ai/uji', [TelegramController::class, 'testAi'])->middleware('throttle:10,1')->name('telegram.ai.test');
        Route::post('/telegram/kode', [TelegramController::class, 'generate'])->name('telegram.generate');
        Route::post('/telegram/putus', [TelegramController::class, 'disconnect'])->name('telegram.disconnect');
    });
});
