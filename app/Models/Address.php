<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Address extends Model
{
    protected $fillable=['line1','line2','city','region','postal_code','country'];
    public function snapshot(): string
    {
        return implode(', ',array_filter([$this->line1,$this->line2,$this->city,$this->region,$this->postal_code,$this->country],fn($s)=>$s!==null && $s!==''));
    }
}
