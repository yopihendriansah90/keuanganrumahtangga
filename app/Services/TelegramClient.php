<?php

namespace App\Services;

use App\Models\TelegramConnection;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

class TelegramClient
{
    public function __construct(private TelegramConnection $connection) {}

    public function call(string $method, array $data = [], ?string $document = null): array
    {
        try {
            $request = Http::timeout(12)->withOptions(['allow_redirects' => false]);
            if ($document !== null) {
                $request = $request->attach('document', $document, 'buku-kas.pdf', ['Content-Type' => 'application/pdf']);
            }
            $response = $request->post('https://api.telegram.org/bot'.$this->connection->bot_token.'/'.$method, $data);
            $result = $response->json();
            if ($response->successful() && ($result['ok'] ?? false)) {
                return is_array($result['result'] ?? null) ? $result['result'] : [];
            }
        } catch (Throwable) {
            // Do not retain provider exceptions: URLs may contain the bot token.
        }
        throw new RuntimeException('Permintaan ke Telegram gagal. Periksa token dan koneksi bot tenant.');
    }

    public function reply(string $sender, string $text, array $buttons = []): void
    {
        $data = ['chat_id' => $sender, 'text' => $text];
        if ($buttons) {
            $data['reply_markup'] = ['inline_keyboard' => $buttons];
        }
        $this->call('sendMessage', $data);
    }

    public function photo(string $file): string
    {
        $path = data_get($this->call('getFile', ['file_id' => $file]), 'file_path');
        if (! is_string($path) || ! preg_match('~\Aphotos/[a-zA-Z0-9_.-]+\z~', $path)) {
            throw new RuntimeException('Lokasi foto Telegram tidak tersedia.');
        }
        try {
            $response = Http::timeout(15)->withOptions(['allow_redirects' => false])
                ->get('https://api.telegram.org/file/bot'.$this->connection->bot_token.'/'.$path);
            if ($response->successful() && strlen($response->body()) <= 4_000_000 && str_starts_with($response->body(), "\xFF\xD8\xFF")) {
                return $response->body();
            }
        } catch (Throwable) {
        }
        throw new RuntimeException('Foto Telegram tidak dapat diproses.');
    }
}
