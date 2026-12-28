<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
class Category extends Model { use SoftDeletes;
 protected $fillable=['name_ar','name_en','dewey','icon','description','base_count'];
 public function titles(){ return $this->hasMany(Title::class); }
 public function copiesCount(): int { return Copy::whereHas('title',fn($q)=>$q->where('category_id',$this->id))->count(); }
}
