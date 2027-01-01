<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class CommerceTransferRow extends Model {
    public $timestamps=false;
    protected $fillable=['line','data','status','error','product_id'];
    protected function casts(): array { return ['data'=>'array']; }
}
