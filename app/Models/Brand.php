<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Brand extends Model
{
    protected $fillable = ['name', 'slug'];
    protected function casts(): array { return ['archived_at' => 'immutable_datetime']; }
    public function products(): HasMany { return $this->hasMany(Product::class); }
}
