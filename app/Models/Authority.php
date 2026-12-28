<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
class Authority extends Model { use SoftDeletes;
 public const TYPES=['author'=>'مؤلف','publisher'=>'ناشر','subject'=>'موضوع'];
 protected $fillable=['type','name','name_en','notes','status'];
}
