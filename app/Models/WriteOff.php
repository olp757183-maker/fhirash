<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
class WriteOff extends Model { use SoftDeletes; protected $table='write_offs';
 public const REASONS=['تلف غير قابل للإصلاح','تلف كامل — حريق أو تسرب مياه','تقادم الطبعة ووجود طبعة أحدث','تلف الغلاف والتجليد بشكل كامل','فقد نهائي بعد استنفاد البحث والمتابعة','أخرى — يُوضّح في التفاصيل'];
 public const FATES=['keep'=>'يبقى معلّقًا','collect'=>'يُحصَّل الآن مع الإعدام','waive'=>'يُسقَط مع الإعدام'];
 protected $fillable=['title_id','title_label','copy_id','copies_count','previous_status','reason','detail','damage_record_id','due_id','dues_fate','decided_by'];
 public function title(){return $this->belongsTo(Title::class);} public function copy(){return $this->belongsTo(Copy::class);}
 public function due(){return $this->belongsTo(Due::class);} public function decider(){return $this->belongsTo(User::class,'decided_by');}
}
