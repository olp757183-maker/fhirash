<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
class CustomField extends Model {
 use SoftDeletes;
 protected $fillable=['user_type','label','key','type','options','required','active','sort_order'];
 protected function casts(): array { return ['options'=>'array','required'=>'boolean','active'=>'boolean']; }
 public function values(){ return $this->hasMany(CustomFieldValue::class); }
}
