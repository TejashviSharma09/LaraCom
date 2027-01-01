<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DomainEffect extends Model
{
    protected $fillable = ['outbox_id', 'channel', 'recipient_key', 'status', 'payload'];

    protected function casts(): array
    {
        return ['payload' => 'array'];
    }
}
