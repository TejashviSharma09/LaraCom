<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class AttributeOption extends Model
{
    protected $fillable = ['code', 'name'];
    public function attribute() { return $this->belongsTo(CatalogAttribute::class, 'attribute_id'); }
}
