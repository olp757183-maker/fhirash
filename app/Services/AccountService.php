<?php
namespace App\Services;
use App\Models\{AuditLog,CustomField,CustomFieldValue,User};
use Illuminate\Support\Facades\{DB,Hash};
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
class AccountService {
 public function temporaryPassword(): string { return 'Fihr-'.Str::upper(Str::random(6)).'-'.random_int(10,99); }
 public function findPossibleDuplicate(string $name, ?string $phone): ?User {
   if(!$phone) return null;
   $norm=fn($s)=>preg_replace('/\s+/u',' ',trim(mb_strtolower($s)));
   return User::where('phone',$phone)->get()->first(fn($u)=>$norm($u->name)===$norm($name)
     || levenshtein($norm($u->name),$norm($name))<=2);
 }
 /** @return array{user:User,temporary_password:string} */
 public function create(User $actor, array $data): array {
   $type=$data['user_type'];
   if(!$actor->canCreateType($type)) throw ValidationException::withMessages(['user_type'=>'ليس لديك صلاحية إنشاء هذا النوع من الحسابات.']);
   if($type==='custom'){
     \App\Models\Role::findOrFail($data['role_id']);
   }
   $temp=$this->temporaryPassword();
   $user=DB::transaction(function() use($actor,$data,$type,$temp){
     $u=User::create([
       'name'=>$data['name'],'email'=>mb_strtolower(trim($data['email'])),'password'=>Hash::make($temp),
       'user_type'=>$type,'role_id'=>$type==='custom'?$data['role_id']:null,
       'phone'=>$data['phone']??null,'academic_number'=>$type==='student'?($data['academic_number']??null):null,
       'department'=>$data['department']??null,'specialization'=>$data['specialization']??null,
       'status'=>'active','must_change_password'=>true,'created_by'=>$actor->id,
       'subjects'=>!empty($data['subjects'])?(is_array($data['subjects'])?$data['subjects']:array_values(array_filter(array_map('trim',explode(',',$data['subjects']))))):null,
     ]);
     foreach(CustomField::where('user_type',$type)->where('active',true)->get() as $f){
       $v=$data['custom'][$f->key]??null;
       if($v!==null && $v!=='') CustomFieldValue::create(['user_id'=>$u->id,'custom_field_id'=>$f->id,'value'=>is_array($v)?implode(',',$v):$v]);
     }
     AuditLog::record('account.created',$u,['user_type'=>$type,'email'=>$u->email]);
     return $u;
   });
   return ['user'=>$user,'temporary_password'=>$temp];
 }
 public function resetPassword(User $actor, User $target): string {
   $temp=$this->temporaryPassword();
   $target->forceFill(['password'=>Hash::make($temp),'must_change_password'=>true])->save();
   AuditLog::record('account.password_reset',$target);
   return $temp;
 }
 public function disable(User $actor, User $target): void {
   if($target->isSuperAdmin() && User::where('user_type','super_admin')->where('status','active')->count()<=1)
     throw ValidationException::withMessages(['user'=>'لا يمكن تعطيل آخر مدير نظام نشط.']);
   $tickets=$target->loans()->blocking()->pluck('ticket_number');
   if($tickets->isNotEmpty())
     throw ValidationException::withMessages(['user'=>'لا يمكن تعطيل حساب لديه إعارات نشطة/متأخرة: '.$tickets->implode('، ')]);
   $cancelled=app(SuspensionService::class)->cancelOpenRequests($target,'تعطيل الحساب');
   $target->update(['status'=>'disabled']);
   \App\Models\MemberNotification::send($target,'عُطّل حسابك','عُطّل حسابك'
     .(count($cancelled)?' وأُلغيت طلباتك: '.collect($cancelled)->map(fn($r)=>$r->title?->title)->filter()->implode('، '):'').'.');
   AuditLog::record('account.disabled',$target,['cancelled_requests'=>count($cancelled)]);
 }
 public function enable(User $target): void { $target->update(['status'=>'active']); AuditLog::record('account.enabled',$target); }
 public function deleteNeverUsed(User $target): void {
   $used=$target->last_login_at!==null
     || $target->loans()->withTrashed()->exists()
     || $target->loanRequests()->withTrashed()->exists()
     || $target->dues()->withTrashed()->exists()
     || $target->notifications()->exists()
     || AuditLog::where('actor_id',$target->id)->exists();
   if($used) throw ValidationException::withMessages(['user'=>'الحذف متاح فقط لحساب خطأ لم يُستخدم أبدًا؛ عطّل الحساب بدلًا من ذلك.']);
   if($target->isSuperAdmin() && User::where('user_type','super_admin')->count()<=1)
     throw ValidationException::withMessages(['user'=>'لا يمكن حذف آخر مدير نظام.']);
   AuditLog::record('account.deleted',$target,['email'=>$target->email]);
   $target->delete(); // soft delete
 }
}
