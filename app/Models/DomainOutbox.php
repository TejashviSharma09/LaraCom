<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DomainOutbox extends Model
{
    protected $table = 'domain_outbox';

    protected $fillable = ['event_key', 'event_type', 'subject_id', 'payload', 'available_at',
        'attempts', 'processed_at', 'failed_at'];

    protected function casts(): array
    {
        return ['subject_id' => 'integer', 'payload' => 'array', 'attempts' => 'integer',
            'available_at' => 'immutable_datetime', 'processed_at' => 'immutable_datetime',
            'failed_at' => 'immutable_datetime'];
    }
}
