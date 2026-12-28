<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
class Ebook extends Model { use SoftDeletes;
 public const ACCESS=['both'=>'قراءة وتنزيل','read'=>'قراءة فقط','download'=>'تنزيل فقط'];
 protected $fillable=['section_id','title','author','pages','access_mode','file_path','original_name','added_by'];
 public function section(){return $this->belongsTo(EbookSection::class,'section_id');}
 public function adder(){return $this->belongsTo(User::class,'added_by');}
 public function canRead(): bool { return in_array($this->access_mode,['both','read'],true); }
 public function canDownload(): bool { return in_array($this->access_mode,['both','download'],true); }
}
