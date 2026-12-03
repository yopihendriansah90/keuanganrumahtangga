<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

Schedule::call(function () {
    DB::table('telegram_codes')->where('expires_at', '<=', now())->delete();
    DB::table('telegram_drafts')->where('expires_at', '<=', now())->delete();
})->name('telegram:hapus-draf-kedaluwarsa')->everyFifteenMinutes()->withoutOverlapping();
