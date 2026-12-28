<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
class EbookSection extends Model { use SoftDeletes; protected $table='ebook_sections';
 protected $fillable=['name','sort_order','hidden'];
 protected function casts(): array { return ['hidden'=>'boolean']; }
 public function ebooks(){return $this->hasMany(Ebook::class,'section_id');}
}
