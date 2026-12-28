<?php
namespace App\Services;
use App\Models\{AuditLog,Copy,DamageRecord,Due,Loan,LoanRequest,MemberNotification,Title,User};
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
/** Minimal real circulation foundation for members rules; full circulation UI is a later slice. */
class LoanService {
 public function __construct(private EligibilityService $eligibility, private SuspensionService $suspension){}
 /** Next ticket = highest existing numeric suffix across loans AND requests + 1.
     (Count-based numbering collided with seeded tickets, e.g. TKT-00015.) */
 public static function nextTicketNumber(): string {
  $max=0;
  foreach([Loan::withTrashed()->pluck('ticket_number'),LoanRequest::withTrashed()->pluck('ticket_number')] as $tickets)
   foreach($tickets as $t) if($t && preg_match('/^TKT-(\d+)$/',$t,$m)) $max=max($max,(int)$m[1]);
  return 'TKT-'.str_pad((string)($max+1),5,'0',STR_PAD_LEFT);
 }
 /** Create with a fresh ticket, retrying if a concurrent insert took it first. */
 private function createWithTicket(callable $create) {
  for($attempt=1;;$attempt++){
   try { return $create(self::nextTicketNumber()); }
   catch(UniqueConstraintViolationException $e){ if($attempt>=5) throw $e; }
  }
 }
 public function request(User $member, Title $title): LoanRequest {
  $this->eligibility->assert($member,'request',$title);
  $req=$this->createWithTicket(fn($ticket)=>LoanRequest::create(['user_id'=>$member->id,'title_id'=>$title->id,'status'=>'pending',
    'ticket_number'=>$ticket]));
  AuditLog::record('loan_request.created',$req,['member'=>$member->email,'title'=>$title->title]);
  return $req;
 }
 public function approve(User $actor, LoanRequest $req): LoanRequest {
  if($req->status!=='pending') throw ValidationException::withMessages(['request'=>'الطلب ليس معلقًا.']);
  $member=$req->user;
  if(!$member) throw ValidationException::withMessages(['request'=>'حساب صاحب الطلب غير موجود أو محذوف.']);
  $this->eligibility->assert($member,'approve',$req->title,$req->id);
  $copy=$req->title->availableCopies()->first();
  if(!$copy) throw ValidationException::withMessages(['request'=>'لا نسخة متاحة لحجزها لهذا الطلب.']);
  $copy->update(['status'=>'reserved']);
  $req->update(['status'=>'approved','copy_id'=>$copy->id,'approved_by'=>$actor->id,'approved_at'=>now()]);
  MemberNotification::send($member,'اعُتمد طلبك',"اعُتمد طلب «{$req->title->title}» وحُجزت لك نسخة {$copy->barcode}.");
  AuditLog::record('loan_request.approved',$req,['member'=>$member->email,'barcode'=>$copy->barcode]);
  return $req;
 }
 public function reject(User $actor, LoanRequest $req, ?string $reason=null): LoanRequest {
  if(!in_array($req->status,['pending','approved'],true)) throw ValidationException::withMessages(['request'=>'الطلب ليس قائمًا.']);
  if($req->copy && $req->copy->status==='reserved') $req->copy->update(['status'=>'available']);
  $req->update(['status'=>'rejected','cancelled_reason'=>$reason ?: 'رُفض الطلب من مكتب الاستعارة']);
  $member=$req->user()->withTrashed()->first();
  if($member && !$member->trashed()) MemberNotification::send($member,'رُفض طلبك',"رُفض طلب «{$req->title?->title}»: ".($reason ?: 'راجع مكتب الاستعارة'));
  AuditLog::record('loan_request.rejected',$req,['member'=>$member?->email,'reason'=>$reason]);
  return $req;
 }
 public function pickup(User $actor, LoanRequest $req): Loan {
  if($req->status!=='approved' || !$req->copy) throw ValidationException::withMessages(['request'=>'الطلب ليس معتمدًا بنسخة محجوزة.']);
  $member=$req->user;
  if(!$member) throw ValidationException::withMessages(['request'=>'حساب صاحب الطلب غير موجود أو محذوف.']);
  $this->eligibility->assert($member,'pickup',$req->title,$req->id);
  $loan=$this->lend($member,$req->copy);
  $req->update(['status'=>'fulfilled','loan_id'=>$loan->id]);
  AuditLog::record('loan_request.fulfilled',$req,['ticket'=>$loan->ticket_number]);
  return $loan;
 }
 public function directLend(User $member, Copy $copy): Loan {
  $this->eligibility->assert($member,'borrow',$copy->title);
  if($copy->status==='written_off') throw ValidationException::withMessages(['copy'=>'هذه النسخة مُعدَمة وخارج الخدمة ولا يمكن إعارتها.']);
  if($copy->status!=='available') throw ValidationException::withMessages(['copy'=>"النسخة غير متاحة حاليًا (حالتها: {$copy->statusLabel()})."]);
  return $this->lend($member,$copy);
 }
 private function lend(User $member, Copy $copy): Loan {
  return DB::transaction(function() use($member,$copy){
   $policy=$member->policy();
   $loan=$this->createWithTicket(fn($ticket)=>Loan::create(['user_id'=>$member->id,'title_id'=>$copy->title_id,'copy_id'=>$copy->id,
     'ticket_number'=>$ticket,
     'status'=>'active','loaned_at'=>InstitutionClock::now(),
     'due_at'=>InstitutionClock::today()->addDays($policy->loan_days)->endOfDay(),
     'policy_holder'=>$policy->holder_key,'policy_loan_days'=>$policy->loan_days,
     'policy_renewals'=>$policy->renewals,'policy_grace_days'=>$policy->grace_days,'policy_daily_fine'=>$policy->daily_fine]));
   $copy->update(['status'=>'loaned']);
   AuditLog::record('loan.created',$loan,['member'=>$member->email,'barcode'=>$copy->barcode,'ticket'=>$loan->ticket_number]);
   return $loan;
  });
 }
 public function renew(User $actor, Loan $loan): Loan {
  $block=function(string $msg) use($actor,$loan){
   AuditLog::record('loan.renewal_blocked',$loan,['member'=>$loan->user?->email,'reason'=>$msg]);
   throw ValidationException::withMessages(['renewal'=>$msg]);
  };
  if($loan->status!=='active'||$loan->returned_at) $block('الإعارة ليست نشطة.');
  if(!$loan->user) $block('حساب المستعير غير نشط أو محذوف.');
  if($loan->effectiveOverdueDays()>0) $block('أرجع الكتاب وسوّ غرامته ثم استعر من جديد');
  $r=$this->eligibility->check($loan->user,'renew');
  if(!$r['allowed']) $block(implode(' ',$r['reasons']));
  if($loan->renewals_used>=(int)($loan->policy_renewals??0)) $block('استنفدت عدد التجديدات المسموح في سياستك.');
  $loan->update(['renewals_used'=>$loan->renewals_used+1,
    'due_at'=>\Carbon\CarbonImmutable::parse($loan->due_at)->addDays((int)($loan->policy_loan_days??7))]);
  AuditLog::record('loan.renewed',$loan,['member'=>$loan->user->email,'due_at'=>$loan->due_at->toDateString()]);
  return $loan;
 }
 /** Return: late fine and damage/lost dues are separate entries. */
 public function returnLoan(User $actor, Loan $loan, string $condition='normal', ?int $damageAmount=null, ?string $notes=null): Loan {
  if($loan->status!=='active'||$loan->returned_at) throw ValidationException::withMessages(['loan'=>'الإعارة ليست نشطة.']);
  return DB::transaction(function() use($actor,$loan,$condition,$damageAmount,$notes){
   $fine=$loan->accruedFine();
   $loan->update(['status'=>'returned','returned_at'=>now(),'return_condition'=>$condition,'return_notes'=>$notes]);
   if($loan->copy) $loan->copy->update(['status'=>match($condition){'damaged'=>'damaged','lost'=>'lost',default=>'available'}]);
   if($fine>0) Due::create(['user_id'=>$loan->user_id,'loan_id'=>$loan->id,'title_id'=>$loan->title_id,'type'=>'late','amount'=>$fine,'status'=>'open',
     'reason'=>"غرامة تأخير {$loan->effectiveOverdueDays()} يومًا بعد السماح",'created_by'=>$actor->id]);
   if(in_array($condition,['damaged','lost'],true)){
     $amount=$damageAmount ?? (int)($loan->title?->replacement_price ?? 0);
     $due=null;
     if($amount>0) $due=Due::create(['user_id'=>$loan->user_id,'loan_id'=>$loan->id,'title_id'=>$loan->title_id,'type'=>$condition==='damaged'?'damage':'lost','amount'=>$amount,
       'status'=>'open','reason'=>$condition==='damaged'?'تقييم تلف عند الإرجاع (سعر الاستبدال)':'قيمة فقد عند الإرجاع (سعر الاستبدال)','created_by'=>$actor->id]);
     DamageRecord::create(['user_id'=>$loan->user_id,'title_id'=>$loan->title_id,'copy_id'=>$loan->copy_id,'loan_id'=>$loan->id,
       'due_id'=>$due?->id,'kind'=>$condition,'status'=>'processing','notes'=>$notes,'recorded_by'=>$actor->id]);
   }
   $member=$loan->user()->withTrashed()->first();
   AuditLog::record('loan.returned',$loan,['member'=>$member?->email,'condition'=>$condition,'late_fine'=>$fine]);
   if($member && !$member->trashed()){
     $this->suspension->maybeAutoLift($member->fresh());
     app(SweepService::class)->sweepUser($member->fresh());
   }
   return $loan;
  });
 }
}
