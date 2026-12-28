<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
class User extends Authenticatable {
 use HasFactory, Notifiable, SoftDeletes;
 public const TYPES=['super_admin'=>'مدير النظام','librarian'=>'أمين مكتبة','department_head'=>'رئيس قسم','doctor'=>'دكتور','student'=>'طالب','custom'=>'دور مخصص'];
 public const LEVELS=['super_admin'=>100,'librarian'=>60,'department_head'=>50,'doctor'=>30,'student'=>10];
 protected $fillable=['name','email','password','user_type','role_id','phone','academic_number','department','specialization','status','must_change_password','created_by','last_login_at','suspended_at','suspension_reason','suspension_cause','suspended_by','subjects','admin_role_label'];
 protected $hidden=['password','remember_token'];
 protected function casts(): array { return ['email_verified_at'=>'datetime','password'=>'hashed','must_change_password'=>'boolean','last_login_at'=>'datetime','suspended_at'=>'datetime','subjects'=>'array']; }
 public function role(){ return $this->belongsTo(Role::class); }
 public function creator(){ return $this->belongsTo(User::class,'created_by'); }
 public function customFieldValues(){ return $this->hasMany(CustomFieldValue::class); }
 public function loans(){ return $this->hasMany(Loan::class); }
 public function loanRequests(){ return $this->hasMany(LoanRequest::class); }
 public function dues(){ return $this->hasMany(Due::class); }
 public function notifications(){ return $this->hasMany(MemberNotification::class)->latest('id'); }
 public function policy(): LoanPolicy { return LoanPolicy::forUser($this); }
 public function isSuspended(): bool { return $this->suspended_at!==null; }
 public function activeLoansCount(): int { return $this->loans()->active()->count(); }
 public function openDuesTotal(): int { return (int)$this->dues()->open()->sum('amount'); }
 public function accruedFinesTotal(): int { return $this->loans()->active()->get()->sum(fn($l)=>$l->accruedFine()); }
 public function totalOwed(): int { return $this->openDuesTotal() + $this->accruedFinesTotal(); }
 public function maxEffectiveOverdueDays(): int { return (int)($this->loans()->active()->get()->max(fn($l)=>$l->effectiveOverdueDays()) ?? 0); }
 public function canManageMembers(): bool { return $this->isSuperAdmin() || $this->user_type==='librarian' || $this->hasPermission('members.view'); }
 public function canSeeContact(): bool { return $this->isSuperAdmin() || $this->user_type==='librarian'; }
 public function isStaff(): bool { return $this->isSuperAdmin() || $this->user_type==='librarian'; }
 public function isSuperAdmin(): bool { return $this->user_type==='super_admin'; }
 public function isActive(): bool { return $this->status==='active' && !$this->trashed(); }
 public function level(): int { return $this->user_type==='custom' ? (int)($this->role?->level ?? 0) : (self::LEVELS[$this->user_type] ?? 0); }
 public function typeLabel(): string { return $this->user_type==='custom' ? ($this->role?->name ?? 'دور مخصص') : (self::TYPES[$this->user_type] ?? $this->user_type); }
 public function hasPermission(string $p): bool {
   if($this->isSuperAdmin()) return true;
   $map=[
    'librarian'=>['dashboard','books.manage','categories.manage','inventory.view','shelf_audit.manage','damage.manage','lost_found.manage','digital.manage','authorities.manage','activity.view','accounts.view','accounts.create_student_doctor','accounts.disable','accounts.reset_password','accounts.register_and_lend','members.view','members.suspend','dues.manage','loans.manage','reports.view','catalogue.view'],
    'department_head'=>['catalogue.view','reports.view'],
    'doctor'=>['catalogue.view'],'student'=>['catalogue.view'],
   ];
   if($this->user_type==='custom') return in_array($p,$this->role?->permissions ?? [],true);
   return in_array($p,$map[$this->user_type] ?? [],true);
 }
 /** Prototype v36 ROLE_MODULES exactly. */
 public function modules(): array {
   $all=\App\Support\Modules::allIds();
   return match($this->user_type){
     'super_admin'=>$all,
     'librarian'=>array_values(array_diff($all,['admins','settings'])),
     'department_head'=>['student-browse','my-loans','books','digital-library','users','reports','lost-found'],
     'doctor'=>['teacher-home','student-browse','my-loans','digital-library','lost-found'],
     'student'=>['student-browse','my-loans','digital-library','lost-found'],
     'custom'=>$this->customModules(),
     default=>['student-browse','my-loans'],
   };
 }
 private function customModules(): array {
   $m=['student-browse','my-loans']; $perms=$this->role?->permissions ?? [];
   $map=['dashboard'=>'dashboard','accounts.view'=>'users','members.view'=>'users','loans.manage'=>'loans','dues.manage'=>'dues','reports.view'=>'reports','books.manage'=>'books','categories.manage'=>'categories','inventory.view'=>'inventory','shelf_audit.manage'=>'shelf-audit','damage.manage'=>'damage','lost_found.manage'=>'lost-found','digital.manage'=>'digital-library','authorities.manage'=>'authorities','activity.view'=>'activity-log','books.view'=>'books','categories.view'=>'categories','damage.view'=>'damage','lost_found.view'=>'lost-found','digital.view'=>'digital-library','authorities.view'=>'authorities'];
   foreach($map as $perm=>$mod) if(in_array($perm,$perms,true)) $m[]=$mod;
   return array_values(array_diff(array_unique($m),['admins','settings']));
 }
 public function hasModule(string $id): bool { return in_array($id,$this->modules(),true); }
 public function homeRoute(): string { return $this->hasModule('dashboard') ? 'dashboard' : ($this->user_type==='doctor' ? 'teacher.home' : 'catalogue.index'); }
 public function canCreateType(string $type): bool {
   if($this->isSuperAdmin()) return true;
   if($this->user_type==='librarian' || $this->hasPermission('accounts.create_student_doctor'))
     return in_array($type,['student','doctor'],true);
   return false;
 }
}
