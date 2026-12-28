<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
class LoanRequest extends Model {
 use SoftDeletes;
 protected $fillable=['user_id','title_id','copy_id','status','approved_by','approved_at','cancelled_reason','loan_id','ticket_number'];
 protected function casts(): array { return ['approved_at'=>'datetime']; }
 public function user(){ return $this->belongsTo(User::class); }
 public function title(){ return $this->belongsTo(Title::class); }
 public function copy(){ return $this->belongsTo(Copy::class); }
 public function scopeOpen($q){ return $q->whereIn('status',['pending','approved']); }
}
