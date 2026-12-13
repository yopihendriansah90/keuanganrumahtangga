<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class HouseholdIntegration extends Model
{
    protected $guarded = [];

    protected $hidden = ['groq_key'];

    protected function casts(): array
    {
        return ['groq_key' => 'encrypted'];
    }
}
