<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
class Role extends Model {
 use SoftDeletes;
 public const PERMISSIONS=['dashboard'=>'لوحة التحكم','accounts.view'=>'عرض الحسابات','accounts.create_student_doctor'=>'إنشاء طالب/دكتور','accounts.disable'=>'تعطيل/تفعيل حساب','accounts.reset_password'=>'إعادة تعيين كلمة مرور','accounts.register_and_lend'=>'سجّل وأَعِر','members.view'=>'عرض الأعضاء','members.suspend'=>'إيقاف/رفع إيقاف عضو','dues.manage'=>'إدارة المستحقات','loans.manage'=>'إدارة الطلبات والإعارة','reports.view'=>'التقارير','catalogue.view'=>'تصفح الفهرس','books.manage'=>'الكتب/الفهرسة','categories.manage'=>'الكليات / الأقسام','inventory.view'=>'المخزون','shelf_audit.manage'=>'جرد الرفوف','damage.manage'=>'التلف والإهلاك','lost_found.manage'=>'المفقودات','digital.manage'=>'المكتبة الإلكترونية','authorities.manage'=>'قوائم الاستناد','activity.view'=>'سجل النشاط','books.view'=>'عرض الكتب','categories.view'=>'عرض الكليات / الأقسام','damage.view'=>'عرض التلف','lost_found.view'=>'عرض المفقودات','digital.view'=>'عرض المكتبة الإلكترونية','authorities.view'=>'عرض الاستناد'];
 // roles.manage and settings.manage are deliberately never grantable to custom roles.
 protected $fillable=['name','slug','level','permissions','is_system','created_by'];
 protected function casts(): array { return ['permissions'=>'array','is_system'=>'boolean']; }
 public function users(){ return $this->hasMany(User::class); }
 public function policy(){ return $this->hasOne(LoanPolicy::class); }
}
