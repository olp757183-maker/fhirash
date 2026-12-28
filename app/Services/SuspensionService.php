<?php
namespace App\Services;
use App\Models\{AuditLog,LoanRequest,MemberNotification,User};
use Illuminate\Support\Facades\DB;
class SuspensionService {
 /** Friend's rule: cancel pending+approved-undelivered, free copies, notify named. Returns cancelled requests. */
 public function cancelOpenRequests(User $user, string $reason): array {
  $cancelled=[];
  foreach($user->loanRequests()->open()->with('title','copy')->get() as $req){
   if($req->copy && $req->copy->status==='reserved') $req->copy->update(['status'=>'available']);
   $req->update(['status'=>'cancelled','cancelled_reason'=>$reason,'copy_id'=>null]);
   $cancelled[]=$req;
  }
  return $cancelled;
 }
 public function suspend(User $user, string $reason, string $cause='manual', ?User $actor=null): array {
  return DB::transaction(function() use($user,$reason,$cause,$actor){
   $cancelled=$this->cancelOpenRequests($user,$reason);
   $user->forceFill(['suspended_at'=>now(),'suspension_reason'=>$reason,'suspension_cause'=>$cause,'suspended_by'=>$actor?->id])->save();
   $names=collect($cancelled)->map(fn($r)=>$r->title?->title)->filter()->implode('، ');
   MemberNotification::send($user,'تم إيقاف عضويتك',
     'سبب الإيقاف: '.$reason.($names ? ' — أُلغيت طلباتك: '.$names.'. بعد رفع الإيقاف أعد الطلب من جديد.' : ''));
   AuditLog::record('member.suspended',$user,['cause'=>$cause,'reason'=>$reason,'cancelled_requests'=>count($cancelled),
     'cancelled_titles'=>collect($cancelled)->map(fn($r)=>$r->title?->title)->filter()->values()->all()]);
   return $cancelled;
  });
 }
 public function lift(User $user, string $reason='رفع الإيقاف', ?User $actor=null): void {
  $user->forceFill(['suspended_at'=>null,'suspension_reason'=>null,'suspension_cause'=>null,'suspended_by'=>null])->save();
  MemberNotification::send($user,'رُفع إيقاف عضويتك',$reason.' — يمكنك الطلب والاستعارة من جديد.');
  AuditLog::record('member.suspension_lifted',$user,['reason'=>$reason]);
 }
 /** Auto-lift only when the causing condition is fully resolved. Manual suspension never auto-lifts. */
 public function maybeAutoLift(User $user): bool {
  if(!$user->isSuspended() || $user->suspension_cause==='manual') return false;
  $policy=$user->policy();
  $duesBad=$policy->auto_suspend_dues && $policy->dues_threshold!==null && $user->totalOwed()>=$policy->dues_threshold;
  $overBad=$policy->auto_suspend_overdue && $policy->overdue_days_threshold!==null && $user->maxEffectiveOverdueDays()>=$policy->overdue_days_threshold;
  // If toggles were turned off, existing suspension stays (human decision) — do not auto-lift on toggle-off.
  $cause=$user->suspension_cause;
  $stillBad=match($cause){ 'dues'=>$duesBad || !$policy->auto_suspend_dues,
    'overdue'=>$overBad || !$policy->auto_suspend_overdue,
    'both'=>$duesBad || $overBad || !$policy->auto_suspend_dues || !$policy->auto_suspend_overdue,
    default=>true };
  if($stillBad) return false;
  $this->lift($user,'تسوية كاملة للمستحقات المسببة للإيقاف');
  return true;
 }
}
