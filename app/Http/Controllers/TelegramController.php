<?php

namespace App\Http\Controllers;

use App\Jobs\ProcessTelegramUpdate;
use App\Services\Ledger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class TelegramController extends Controller
{
    public function settings(Request $request)
    {
        $link = DB::table('telegram_links')->where('user_id', $request->user()->id)->first();

        return view('telegram', compact('link'));
    }

    public function generate(Request $request, Ledger $ledger)
    {
        $user = $request->user();
        $code = strtoupper(Str::random(12));
        $ledger->locked($user, function () use ($user, $code) {
            abort_if(DB::table('telegram_links')->where('user_id', $user->id)->exists(), 409);
            DB::table('telegram_codes')->updateOrInsert(['user_id' => $user->id], [
                'digest' => hash('sha256', $code), 'expires_at' => now()->addMinutes(10),
            ]);
        });

        return back()->with('pair_code', $code);
    }

    public function disconnect(Request $request, Ledger $ledger)
    {
        $user = $request->user();
        DB::transaction(function () use ($user, $ledger) {
            $link = DB::table('telegram_links')->where('user_id', $user->id)->lockForUpdate()->first();
            $ledger->locked($user, function () use ($user, $link) {
                if ($link) {
                    DB::table('telegram_links')->where('id', $link->id)->delete();
                }
                DB::table('telegram_codes')->where('user_id', $user->id)->delete();
            });
        }, 3);

        return back()->with('status', 'Tautan Telegram diputus.');
    }

    public function webhook(Request $request)
    {
        $secret = (string) config('services.telegram.webhook_secret');
        abort_unless($secret !== '' && hash_equals($secret, (string) $request->header('X-Telegram-Bot-Api-Secret-Token')), 403);

        $id = $request->input('update_id');
        $callback = $request->input('callback_query');
        $message = $callback ? data_get($callback, 'message') : $request->input('message');
        $chat = data_get($message, 'chat.id');
        $sender = data_get($callback ?: $message, 'from.id');
        if (! is_int($id) || $id < 0 || ! is_int($sender) || $sender < 1 || $chat !== $sender || data_get($message, 'chat.type') !== 'private') {
            return response()->noContent();
        }

        $photos = data_get($message, 'photo', []);
        $photo = is_array($photos) && $photos ? end($photos) : null;
        $file = data_get($photo, 'file_id');
        $text = data_get($message, 'text');
        $action = data_get($callback, 'data');
        $callbackId = data_get($callback, 'id');
        $link = DB::table('telegram_links')->where('telegram_id', (string) $sender)->value('id');
        if ($callback ? (! is_string($action) || ! is_string($callbackId)) : (! is_string($text) && (! is_string($file) || ! $link))) {
            return response()->noContent();
        }
        $text = is_string($text) ? $text : null;
        $file = is_string($file) ? $file : null;

        DB::transaction(function () use ($id, $sender, $link, $text, $file, $action, $callbackId) {
            if (DB::table('telegram_updates')->insertOrIgnore(['id' => $id])) {
                ProcessTelegramUpdate::dispatch($id, (string) $sender, $link, $text, $file, $action, $callbackId);
            }
        });

        return response()->noContent();
    }
}
