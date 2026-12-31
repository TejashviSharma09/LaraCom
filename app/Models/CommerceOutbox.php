<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CommerceOutbox extends Model
{
    protected $table='commerce_outbox';
    protected $fillable=['order_id','event_type','payload','published_at'];
    protected function casts(): array { return ['payload'=>'array','published_at'=>'immutable_datetime']; }
}
