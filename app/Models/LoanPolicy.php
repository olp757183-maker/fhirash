<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
class LoanPolicy extends Model {
 use SoftDeletes;
 protected $fillable=['holder_key','role_id','label','max_books','loan_days','renewals','grace_days','daily_fine','auto_suspend_dues','dues_threshold','auto_suspend_overdue','overdue_days_threshold','manual_due_amounts'];
 protected function casts(): array { return ['auto_suspend_dues'=>'boolean','auto_suspend_overdue'=>'boolean','manual_due_amounts'=>'array']; }
 public function role(){ return $this->belongsTo(Role::class); }
 public static function defaults(): array { return [
  'student'=>['label'=>'طالب','max_books'=>3,'loan_days'=>7,'renewals'=>1,'grace_days'=>0,'daily_fine'=>100,'dues_threshold'=>5000,'overdue_days_threshold'=>7],
  'doctor'=>['label'=>'دكتور','max_books'=>5,'loan_days'=>14,'renewals'=>2,'grace_days'=>0,'daily_fine'=>100,'dues_threshold'=>10000,'overdue_days_threshold'=>14],
  'staff'=>['label'=>'موظف','max_books'=>5,'loan_days'=>14,'renewals'=>2,'grace_days'=>0,'daily_fine'=>100,'dues_threshold'=>10000,'overdue_days_threshold'=>14],
 ]; }
 public static function ensureDefaults(): void {
  foreach(self::defaults() as $key=>$d){
   static::firstOrCreate(['holder_key'=>$key], $d+['auto_suspend_dues'=>true,'auto_suspend_overdue'=>true,'manual_due_amounts'=>[500,1000,2000,5000]]);
  }
 }
 public static function holderKeyFor(User $u): string {
  return match($u->user_type){ 'student'=>'student','doctor'=>'doctor','custom'=>'role:'.$u->role_id, default=>'staff' };
 }
 public static function forUser(User $u): self {
  static::ensureDefaults();
  $key=static::holderKeyFor($u);
  $p=static::where('holder_key',$key)->first();
  if(!$p){ // custom role created before slice 2: copy staff template
   $tpl=static::where('holder_key','staff')->first();
   $p=static::create(['holder_key'=>$key,'role_id'=>$u->role_id,'label'=>$u->role?->name ?? 'دور مخصص',
     'max_books'=>$tpl->max_books,'loan_days'=>$tpl->loan_days,'renewals'=>$tpl->renewals,'grace_days'=>$tpl->grace_days,
     'daily_fine'=>$tpl->daily_fine,'auto_suspend_dues'=>$tpl->auto_suspend_dues,'dues_threshold'=>$tpl->dues_threshold,
     'auto_suspend_overdue'=>$tpl->auto_suspend_overdue,'overdue_days_threshold'=>$tpl->overdue_days_threshold,
     'manual_due_amounts'=>$tpl->manual_due_amounts]);
  }
  return $p;
 }
}
