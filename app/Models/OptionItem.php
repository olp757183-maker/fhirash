<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class OptionItem extends Model { protected $table='option_items';
 protected $fillable=['list_key','value','sort_order'];
 public const LISTS=['subjects'=>['المواد الدراسية','ملفات الدكاترة'],'acq_sources'=>['مصادر الاقتناء','نموذج الكتاب']];
 public const DEFAULTS=['subjects'=>['الأحياء الجزيئية','علم الوراثة','التفاضل والتكامل','الجبر الخطي','الإحصاء','الكيمياء الحيوية','تاريخ الحضارة الإسلامية','اللغة العربية','العلوم','الرياضيات'],
  'acq_sources'=>['شراء','إهداء','تبرع','تبادل','إيداع']];
 public static function values(string $key): array {
   $v=static::where('list_key',$key)->orderBy('sort_order')->orderBy('id')->pluck('value')->all();
   return $v!==[]?$v:(self::DEFAULTS[$key]??[]);
 }
 public static function ensureDefaults(): void {
   foreach(self::DEFAULTS as $k=>$vals) foreach($vals as $i=>$v)
     static::firstOrCreate(['list_key'=>$k,'value'=>$v],['sort_order'=>$i]);
 }
}
