<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class AuditLog extends Model {
 protected $fillable=['actor_id','action','subject_type','subject_id','details','ip_address'];
 protected function casts(): array { return ['details'=>'array']; }
 protected static function booted(): void {
   static::updating(function(){ throw new \LogicException('سجل النشاط غير قابل للتعديل.'); });
   static::deleting(function(){ throw new \LogicException('سجل النشاط غير قابل للحذف.'); });
 }
 public function actor(){ return $this->belongsTo(User::class,'actor_id'); }
 public static function record(string $action,$subject=null,array $details=[]): void {
   static::create(['actor_id'=>auth()->id(),'action'=>$action,'subject_type'=>$subject?get_class($subject):null,'subject_id'=>$subject?->id,'details'=>$details,'ip_address'=>request()?->ip()]);
 }
}
