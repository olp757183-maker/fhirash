<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
class DamageRecord extends Model { use SoftDeletes; protected $table='damage_records';
 public const STATUSES=['processing'=>'قيد المعالجة','repaired'=>'تمت الإصلاح','restored'=>'أعيد إلى المتاح','written_off'=>'مُعدَمة'];
 protected $fillable=['user_id','title_id','copy_id','loan_id','due_id','kind','status','notes','recorded_by'];
 public function user(){return $this->belongsTo(User::class);} public function title(){return $this->belongsTo(Title::class);}
 public function copy(){return $this->belongsTo(Copy::class);} public function due(){return $this->belongsTo(Due::class);}
 public function loan(){return $this->belongsTo(Loan::class);}
}
