<?php
namespace App\Support;
/** Prototype structure: groups, order, labels. All modules built (academic-year omitted by owner decision 2026-12-20). */
class Modules {
 public const GROUPS=[
  ['title'=>'الرئيسية','modules'=>[['id'=>'dashboard','name'=>'لوحة التحكم','route'=>'dashboard','built'=>true]]],
  ['title'=>'المكتبة','modules'=>[
   ['id'=>'books','name'=>'الكتب','route'=>'books.index','built'=>true],
   ['id'=>'digital-library','name'=>'المكتبة الإلكترونية','route'=>'digital.index','built'=>true],
   ['id'=>'categories','name'=>'الكليات / الأقسام','route'=>'categories.index','built'=>true],
   ['id'=>'authorities','name'=>'قوائم الاستناد','route'=>'authorities.index','built'=>true],
   ['id'=>'inventory','name'=>'المخزون','route'=>'inventory.index','built'=>true],
   ['id'=>'shelf-audit','name'=>'جرد الرفوف بالمسح','route'=>'shelf_audit.index','built'=>true]]],
  ['title'=>'التداول','modules'=>[
   ['id'=>'loans','name'=>'الاستعارات','route'=>'loans.requests','built'=>true],
   ['id'=>'damage','name'=>'التلف والإهلاك','route'=>'damage.index','built'=>true],
   ['id'=>'dues','name'=>'المستحقات','route'=>'dues.index','built'=>true],
   ['id'=>'lost-found','name'=>'المفقودات','route'=>'lost_found.index','built'=>true]]],
  ['title'=>'الطلاب والمسؤولون','modules'=>[
   ['id'=>'users','name'=>'المستخدمون','route'=>'members.index','built'=>true],
   ['id'=>'admins','name'=>'المسؤولون','route'=>'admins.index','built'=>true]]],
  ['title'=>'النظام والتقارير','modules'=>[
   ['id'=>'reports','name'=>'التقارير','route'=>'reports.index','built'=>true],
   ['id'=>'activity-log','name'=>'سجل النشاط','route'=>'audit.index','built'=>true],
   ['id'=>'settings','name'=>'الإعدادات','route'=>'settings.index','built'=>true]]],
 ];
 public const PERSONAL=[
  'student-browse'=>['name'=>'تصفح الكتب','route'=>'catalogue.index'],
  'my-loans'=>['name'=>'استعاراتي','route'=>'loans.mine'],
  'teacher-home'=>['name'=>'صفحتي / موادي','route'=>'teacher.home'],
 ];
 public static function allIds(): array { $o=[]; foreach(self::GROUPS as $g) foreach($g['modules'] as $m) $o[]=$m['id']; return $o; }
 public static function find(string $id): ?array { foreach(self::GROUPS as $g) foreach($g['modules'] as $m) if($m['id']===$id) return $m; return null; }
}
