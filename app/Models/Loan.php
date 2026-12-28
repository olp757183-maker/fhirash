<?php
namespace App\Models;
use App\Services\InstitutionClock;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
class Loan extends Model {
 use SoftDeletes;
 protected $fillable=['user_id','title_id','copy_id','ticket_number','status','due_at','returned_at','loaned_at','renewals_used','policy_holder','policy_loan_days','policy_renewals','policy_grace_days','policy_daily_fine','return_condition','return_notes','source'];
 protected function casts(): array { return ['due_at'=>'datetime','returned_at'=>'datetime','loaned_at'=>'datetime']; }
 public function user(){ return $this->belongsTo(User::class); }
 public function title(){ return $this->belongsTo(Title::class); }
 public function copy(){ return $this->belongsTo(Copy::class); }
 public function dues(){ return $this->hasMany(Due::class); }
 public function scopeBlocking($q){ return $q->where('status','active')->whereNull('returned_at'); }
 public function scopeActive($q){ return $q->where('status','active')->whereNull('returned_at'); }
 /** Days past due date in institution timezone (derived, never stored stale). */
 public function daysPastDue(): int { return $this->returned_at ? 0 : max(0, InstitutionClock::daysPast($this->due_at)); }
 /** Overdue after grace days; grace precedes fine and suspension. */
 public function effectiveOverdueDays(): int { return max(0, $this->daysPastDue() - (int)($this->policy_grace_days ?? 0)); }
 public function isOverdue(): bool { return $this->status==='active' && !$this->returned_at && $this->effectiveOverdueDays()>0; }
 /** Accruing late fine (keeps accruing during suspension). */
 public function accruedFine(): int { return $this->effectiveOverdueDays() * (int)($this->policy_daily_fine ?? 0); }
}
