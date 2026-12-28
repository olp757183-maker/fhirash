<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class TitleCustomValue extends Model { protected $table='title_custom_values';
 protected $fillable=['title_id','custom_field_id','value'];
 public function field(){return $this->belongsTo(CustomField::class,'custom_field_id');} }
