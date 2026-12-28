<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class MemberNotification extends Model {
 protected $fillable=['user_id','title','body','read_at'];
 protected function casts(): array { return ['read_at'=>'datetime']; }
 public function user(){ return $this->belongsTo(User::class); }
 public static function send(User $u,string $title,string $body): void {
  static::create(['user_id'=>$u->id,'title'=>$title,'body'=>$body]);
 }
}
