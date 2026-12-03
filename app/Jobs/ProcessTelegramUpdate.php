<?php

namespace App\Jobs;

use App\Services\TelegramBot;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ProcessTelegramUpdate implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(
        public int $update,
        public string $sender,
        public ?int $link,
        public ?string $text,
        public ?string $file,
        public ?string $action,
        public ?string $callback,
    ) {}

    public function handle(TelegramBot $bot): void
    {
        $bot->process($this);
    }
}
