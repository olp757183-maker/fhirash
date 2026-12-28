<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
class Due extends Model {
 use SoftDeletes;
 public const TYPES=['manual'=>'مستحق يدوي','late'=>'تأخير','damage'=>'تلف','lost'=>'فقد','reversal'=>'قيد عكسي'];
 public const STATUSES=['open'=>'معلق','settled'=>'محصّل','waived'=>'مسقط','repair'=>'محول لإصلاح','reversed'=>'معكوس'];
 protected $fillable=['user_id','loan_id','type','amount','status','reason','created_by','settled_by','settled_at','reversed_by','reversed_at','reversal_reason','reversal_of_id','title_id','settlement_mode'];
 protected function casts(): array { return ['settled_at'=>'datetime','reversed_at'=>'datetime','amount'=>'integer']; }
 public function user(){ return $this->belongsTo(User::class); }
 public function loan(){ return $this->belongsTo(Loan::class); }
 public function title(){ return $this->belongsTo(Title::class); }
 public function settler(){ return $this->belongsTo(User::class,'settled_by'); }
 public function statusLabel(): string { return self::STATUSES[$this->status]??$this->status; }
 public function creator(){ return $this->belongsTo(User::class,'created_by'); }
 public function scopeOpen($q){ return $q->where('status','open'); }
}
