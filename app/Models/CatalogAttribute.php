<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class CatalogAttribute extends Model
{
    protected $table = 'attributes';
    protected $fillable = ['code', 'name'];
    public function options() { return $this->hasMany(AttributeOption::class, 'attribute_id'); }
}
