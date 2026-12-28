<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Backup extends Model { protected $fillable=['name','path','size_bytes','created_by'];
 public function creator(){return $this->belongsTo(User::class,'created_by');} }
