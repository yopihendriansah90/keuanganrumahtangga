<?php

namespace App\Http\Controllers;

use App\Jobs\ProcessTelegramUpdate;
use App\Models\HouseholdIntegration;
use App\Models\TelegramConnection;
use App\Services\Ledger;
use App\Services\TenantIntegrations;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class TelegramController extends Controller
{
    public function __construct(private TenantIntegrations $integrations) {}

    public function settings(Request $request)
    {
        $bot = $this->integrations->active($request->user());
        $integration = HouseholdIntegration::where('household_id', $request->user()->household_id)->first();
        $link = $bot ? DB::table('telegram_links')->where('telegram_connection_id', $bot->id)->where('user_id', $request->user()->id)->first() : null;

        return view('telegram', compact('link', 'bot', 'integration'));
    }

    public function saveBot(Request $request)
    {
        abort_unless($request->user()->role === 'suami', 403);
        $data = $request->validate(['bot_token' => 'nullable|string|max:512']);
        $bot = $this->integrations->saveBot($request->user(), $data['bot_token'] ?? '');

        return back()
            ->with('status', $bot->status === 'active' ? 'Bot tenant terhubung. Anggota dapat melakukan pairing.' : 'Bot terverifikasi. '.$bot->last_error)
            ->with('status_type', $bot->status === 'active' ? 'success' : 'error');
    }

    public function disableBot(Request $request)
    {
        $this->integrations->disable($request->user());

        return back()->with('status', 'Bot tenant dinonaktifkan. Pairing dan draf lama dibatalkan.');
    }

    public function saveAi(Request $request)
    {
        abort_unless($request->user()->role === 'suami', 403);
        $data = $request->validate(['groq_key' => 'nullable|string|max:512']);
        $this->integrations->saveAi($request->user(), $data['groq_key'] ?? '');

        return back()->with('status', 'Pengaturan AI tenant disimpan. Gunakan Uji koneksi AI untuk memeriksanya.');
    }

    public function testAi(Request $request)
    {
        $ok = $this->integrations->testAi($request->user());

        return back()
            ->with('status', $ok ? 'Kunci Groq tenant terverifikasi. Uji foto nota untuk memeriksa model vision.' : 'Koneksi Groq belum berhasil. Periksa kunci dan kuota tenant.')
            ->with('status_type', $ok ? 'success' : 'error');
    }

    public function generate(Request $request, Ledger $ledger)
    {
        $user = $request->user();
        $bot = $this->integrations->active($user);
        abort_unless($bot?->status === 'active', 409, 'Bot tenant belum aktif. Minta suami menyiapkannya.');
        $code = strtoupper(Str::random(12));
        $ledger->locked($user, function () use ($user, $code, $bot) {
            $current = TelegramConnection::find($bot->id);
            abort_unless($current?->status === 'active' && $current->version === $bot->version, 409);
            abort_if(DB::table('telegram_links')->where('telegram_connection_id', $bot->id)->where('user_id', $user->id)->exists(), 409);
            DB::table('telegram_codes')->updateOrInsert(['user_id' => $user->id], [
                'telegram_connection_id' => $bot->id, 'digest' => hash('sha256', $code), 'expires_at' => now()->addMinutes(10),
            ]);
        });

        return back()->with('pair_code', $code);
    }

    public function disconnect(Request $request, Ledger $ledger)
    {
        $user = $request->user();
        $ledger->locked($user, function () use ($user) {
            $bot = $this->integrations->active($user);
            $link = $bot ? DB::table('telegram_links')->where('telegram_connection_id', $bot->id)->where('user_id', $user->id)->lockForUpdate()->first() : null;
            if ($link) {
                DB::table('telegram_links')->where('id', $link->id)->delete();
            }
            DB::table('telegram_codes')->where('user_id', $user->id)->delete();
        });

        return back()->with('status', 'Tautan Telegram diputus.');
    }

    public function webhook(Request $request, ?string $publicId = null)
    {
        $bot = $publicId ? TelegramConnection::where('public_id', $publicId)->where('status', 'active')->first() : null;
        abort_unless($bot && hash_equals($bot->webhook_secret, (string) $request->header('X-Telegram-Bot-Api-Secret-Token')), 403);
        abort_unless(HouseholdIntegration::where('household_id', $bot->household_id)->where('telegram_connection_id', $bot->id)->exists(), 403);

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
        $link = DB::table('telegram_links')->where('telegram_connection_id', $bot->id)->where('telegram_id', (string) $sender)->value('id');
        if ($callback ? (! is_string($action) || ! is_string($callbackId)) : (! is_string($text) && (! is_string($file) || ! $link))) {
            return response()->noContent();
        }
        $text = is_string($text) ? $text : null;
        $file = is_string($file) ? $file : null;

        DB::transaction(function () use ($id, $sender, $link, $text, $file, $action, $callbackId, $bot) {
            if (DB::table('telegram_bot_updates')->insertOrIgnore(['telegram_connection_id' => $bot->id, 'update_id' => $id])) {
                ProcessTelegramUpdate::dispatch($id, (string) $sender, $link, $text, $file, $action, $callbackId, $bot->id, $bot->version);
            }
        });

        return response()->noContent();
    }
}
