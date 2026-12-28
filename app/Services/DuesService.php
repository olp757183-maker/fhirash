<?php
namespace App\Services;
use App\Models\{AuditLog,Due,MemberNotification,User};
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
class DuesService {
 public function __construct(private SuspensionService $suspension){}
 public function recordManual(User $actor, User $member, int $amount, string $reason, ?int $titleId=null): Due {
  if($amount<=0) throw ValidationException::withMessages(['amount'=>'المبلغ يجب أن يكون عددًا صحيحًا موجبًا (لا كسور ولا صفر ولا سالب).']);
  $amounts=$member->policy()->manual_due_amounts ?? [];
  if($amounts!==[] && !in_array($amount,array_map('intval',$amounts),true))
    throw ValidationException::withMessages(['amount'=>'المبلغ يجب أن يكون من المبالغ المعرفة في سياسة العضو: '.implode('، ',$amounts)]);
  $due=Due::create(['user_id'=>$member->id,'title_id'=>$titleId,'type'=>'manual','amount'=>$amount,'status'=>'open','reason'=>$reason,'created_by'=>$actor->id]);
  MemberNotification::send($member,'مستحق جديد',"سُجّل عليك مستحق يدوي بقيمة {$amount}: {$reason}");
  AuditLog::record('due.recorded',$due,['member'=>$member->email,'amount'=>$amount,'reason'=>$reason]);
  app(SweepService::class)->sweepUser($member->fresh());
  return $due;
 }
 public function settle(User $actor, Due $due, string $mode='collect'): void {
  if($due->status!=='open') throw ValidationException::withMessages(['due'=>'هذا المستحق ليس مفتوحًا (معلقًا).']);
  $status=match($mode){'waive'=>'waived','repair'=>'repair',default=>'settled'};
  $due->update(['status'=>$status,'settlement_mode'=>$mode,'settled_by'=>$actor->id,'settled_at'=>now()]);
  $member=$due->user()->withTrashed()->first();
  AuditLog::record('due.settled',$due,['member'=>$member?->email,'amount'=>$due->amount,'mode'=>$mode]);
  if($member && !$member->trashed()) $this->suspension->maybeAutoLift($member->fresh());
 }
 /** Manual due from dues screen: member + title + type (prototype form). */
 public function recordTyped(User $actor, \App\Models\User $member, ?int $titleId, string $type, int $amount, ?string $reason=null): Due {
  if($amount<=0) throw ValidationException::withMessages(['amount'=>'المبلغ يجب أن يكون عددًا صحيحًا موجبًا.']);
  if($type==='manual'){ return $this->recordManual($actor,$member,$amount,$reason ?: 'مستحق يدوي',$titleId); }
  $due=Due::create(['user_id'=>$member->id,'title_id'=>$titleId,'type'=>$type,'amount'=>$amount,'status'=>'open',
    'reason'=>$reason ?: (Due::TYPES[$type]??$type),'created_by'=>$actor->id]);
  AuditLog::record('due.recorded',$due,['member'=>$member->email,'amount'=>$amount,'type'=>$type]);
  app(SweepService::class)->sweepUser($member->fresh());
  return $due;
 }
 /** Reversal by counter-entry with mandatory reason; never silent delete. */
 public function reverse(User $actor, Due $due, string $reason): Due {
  if(trim($reason)==='') throw ValidationException::withMessages(['reason'=>'سبب العكس إلزامي.']);
  return DB::transaction(function() use($actor,$due,$reason){
   $due=Due::whereKey($due->id)->lockForUpdate()->firstOrFail();
   if($due->type==='reversal' || $due->status==='reversed' || Due::where('reversal_of_id',$due->id)->exists())
     throw ValidationException::withMessages(['due'=>'لا يمكن عكس هذا القيد.']);
   if(in_array($due->status,['settled','waived','repair'],true) && !$actor->isSuperAdmin())
     throw ValidationException::withMessages(['due'=>'المستحق المسوّى لا يعكسه إلا مدير النظام؛ تسوية المكتب نهائية.']);
   if($due->status==='open' && $due->created_by!==$actor->id && !$actor->isSuperAdmin())
     throw ValidationException::withMessages(['due'=>'المستحق غير المسوّى يعكسه منشئه أو مدير النظام.']);
   $entry=Due::create(['user_id'=>$due->user_id,'loan_id'=>$due->loan_id,'title_id'=>$due->title_id,'type'=>'reversal','amount'=>-$due->amount,
     'status'=>'settled','reason'=>'عكس: '.$reason,'created_by'=>$actor->id,'reversal_of_id'=>$due->id,
     'settled_by'=>$actor->id,'settled_at'=>now()]);
   $member=$due->user()->withTrashed()->first();
   $due->update(['status'=>'reversed','reversed_by'=>$actor->id,'reversed_at'=>now(),'reversal_reason'=>$reason]);
   AuditLog::record('due.reversed',$due,['member'=>$member?->email,'amount'=>$due->amount,'reason'=>$reason,'counter_entry'=>$entry->id]);
   if($member && !$member->trashed()) $this->suspension->maybeAutoLift($member->fresh());
   return $entry;
  });
 }
}
