<?php
namespace App\Console\Commands;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
class CreateAdminCommand extends Command {
 protected $signature='fihristak:create-admin {--name=} {--email=} {--password=} {--force : قسر موثق عند وجود مدير نظام}';
 protected $description='إنشاء أول مدير نظام (للإنتاج، دون بيانات عرض)';
 public function handle(): int {
   $name=$this->option('name') ?: $this->ask('اسم مدير النظام');
   $email=$this->option('email') ?: $this->ask('البريد الإلكتروني');
   $password=$this->option('password') ?: $this->secret('كلمة المرور (10 أحرف على الأقل)');
   if(strlen($password)<10){ $this->error('كلمة المرور قصيرة.'); return self::FAILURE; }
   $email=mb_strtolower(trim((string)$email));
   if(User::withTrashed()->whereRaw('LOWER(email) = ?',[$email])->exists()){ $this->error('البريد مستخدم.'); return self::FAILURE; }
   if(User::where('user_type','super_admin')->exists() && !$this->option('force')){
     $this->error('يوجد مدير نظام بالفعل. استخدم --force فقط بقسر موثق.'); return self::FAILURE; }
   $admin=User::create(['name'=>$name,'email'=>$email,'password'=>Hash::make($password),'user_type'=>'super_admin','status'=>'active','must_change_password'=>false]);
   \App\Models\AuditLog::record('admin.created_via_command',$admin,['force'=>(bool)$this->option('force')]);
   $this->info('تم إنشاء مدير النظام: '.$email);
   return self::SUCCESS;
 }
}
