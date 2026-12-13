<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TelegramConnection extends Model
{
    protected $guarded = [];

    protected $attributes = ['version' => 1, 'status' => 'pending'];

    protected $hidden = ['bot_token', 'webhook_secret'];

    protected function casts(): array
    {
        return ['bot_token' => 'encrypted', 'webhook_secret' => 'encrypted', 'version' => 'integer'];
    }
}
