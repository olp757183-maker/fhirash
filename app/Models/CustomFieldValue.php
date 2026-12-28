<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class CustomFieldValue extends Model {
 protected $fillable=['user_id','custom_field_id','value'];
 public function user(){ return $this->belongsTo(User::class); }
 public function field(){ return $this->belongsTo(CustomField::class,'custom_field_id'); }
}
