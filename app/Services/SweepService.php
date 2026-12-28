<?php
namespace App\Services;
use App\Models\User;
/** Idempotent auto-suspension sweep. Summary only for member-managers. */
class SweepService {
 public function __construct(private SuspensionService $suspension){}
 /** Evaluate one member; returns true if newly suspended. */
 public function sweepUser(User $user): bool {
  if(!$user->isActive() || $user->isSuspended()) return false;
  $policy=$user->policy();
  $owed=$user->totalOwed(); $over=$user->maxEffectiveOverdueDays();
  $duesBad=$policy->auto_suspend_dues && $policy->dues_threshold!==null && $owed>=$policy->dues_threshold;
  $overBad=$policy->auto_suspend_overdue && $policy->overdue_days_threshold!==null && $over>=$policy->overdue_days_threshold;
  if(!$duesBad && !$overBad) return false;
  $cause=$duesBad&&$overBad?'both':($duesBad?'dues':'overdue');
  $parts=[];
  if($duesBad) $parts[]="تجاوز عتبة المستحقات ({$policy->dues_threshold}) بقيمة {$owed}";
  if($overBad) $parts[]="تجاوز عتبة التأخير ({$policy->overdue_days_threshold} يومًا) بقيمة {$over} يومًا";
  $this->suspension->suspend($user,'إيقاف تلقائي: '.implode('؛ ',$parts),$cause);
  return true;
 }
 /** @return array{suspended:array<int,string>,cancelled:int} */
 public function sweepAll(): array {
  $names=[]; $cancelled=0;
  foreach(User::where('status','active')->whereNull('suspended_at')->get() as $u){
   $before=$u->loanRequests()->open()->count();
   if($this->sweepUser($u)){ $names[]=$u->name; $cancelled+=$before; }
  }
  return ['suspended'=>$names,'cancelled'=>$cancelled];
 }
 public static function summaryText(array $s): ?string {
  if($s['suspended']===[]) return null;
  return 'أوقف '.count($s['suspended']).' عضوًا وألغي '.$s['cancelled'].' طلبًا: '.implode('، ',$s['suspended']);
 }
 /** Unique suspended counts for toggle-off display: dues-only / overdue-only / both / manual. */
 public static function suspendedBreakdown(): array {
  $rows=User::whereNotNull('suspended_at')->selectRaw('suspension_cause,count(*) c')->groupBy('suspension_cause')->pluck('c','suspension_cause');
  return ['dues'=>(int)($rows['dues']??0),'overdue'=>(int)($rows['overdue']??0),'both'=>(int)($rows['both']??0),
          'manual'=>(int)($rows['manual']??0),'total'=>(int)$rows->sum()];
 }
}
