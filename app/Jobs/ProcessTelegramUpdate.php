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

    public ?int $botConnectionId = null;

    public ?int $botVersion = null;

    public function __construct(
        public int $update,
        public string $sender,
        public ?int $link,
        public ?string $text,
        public ?string $file,
        public ?string $action,
        public ?string $callback,
        ?int $connection = null,
        ?int $connectionVersion = null,
    ) {
        $this->botConnectionId = $connection;
        $this->botVersion = $connectionVersion;
    }

    public function handle(TelegramBot $bot): void
    {
        $bot->process($this);
    }
}
