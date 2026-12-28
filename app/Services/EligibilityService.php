<?php
namespace App\Services;
use App\Models\{Title,User};
/**
 * Central eligibility: portal request, direct lend, register-and-lend,
 * approval, pickup and renewal all pass through here.
 * Reserve-copy rule (later slice) will extend this function, not bypass it.
 */
class EligibilityService {
 public function __construct(private SweepService $sweep){}
 /** @return array{allowed:bool,reasons:array<int,string>} */
 public function check(User $user, string $action='borrow', ?Title $title=null, ?int $excludeRequestId=null): array {
  $this->sweep->sweepUser($user); // first action after day-cutoff is blocked
  $user->refresh();
  $reasons=[];
  if(!$user->isActive()) $reasons[]='الحساب معطّل.';
  if($user->isSuspended()) $reasons[]='العضوية موقوفة: '.($user->suspension_reason ?? '');
  $policy=$user->policy();
  if($action!=='renew'){
   if($policy->max_books===0) $reasons[]='دورك بلا صلاحية إعارة (الحد الأقصى 0).';
   else {
     $used=$user->activeLoansCount() + match($action){
       'request'=>$user->loanRequests()->open()->when($excludeRequestId,fn($q)=>$q->where('id','!=',$excludeRequestId))->count(),
       'approve','pickup'=>$user->loanRequests()->where('status','approved')->when($excludeRequestId,fn($q)=>$q->where('id','!=',$excludeRequestId))->count(),
       default=>$user->loanRequests()->where('status','approved')->count(),
     };
     if($used>=$policy->max_books)
       $reasons[]="بلغت حد الإعارة ({$policy->max_books} كتب) لسياسة {$policy->label}.";
   }
  }
  if($title && $title->internal_only && $action!=='renew') $reasons[]='هذا الكتاب للقراءة داخل المكتبة فقط ولا يُعار.';
  if($title){
   $dupLoan=$user->loans()->active()->where('title_id',$title->id)->exists();
   $dupReq=$user->loanRequests()->open()->where('title_id',$title->id)->when($excludeRequestId,fn($q)=>$q->where('id','!=',$excludeRequestId))->exists();
   if($dupLoan||$dupReq) $reasons[]='لديك هذا العنوان نفسه معارًا أو مطلوبًا بالفعل.';
  }
  return ['allowed'=>$reasons===[] ,'reasons'=>$reasons];
 }
 public function assert(User $user, string $action='borrow', ?Title $title=null, ?int $excludeRequestId=null): void {
  $r=$this->check($user,$action,$title,$excludeRequestId);
  if(!$r['allowed']) throw \Illuminate\Validation\ValidationException::withMessages(['eligibility'=>implode(' ',$r['reasons'])]);
 }
}
