<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
class Copy extends Model {
 use SoftDeletes;
 public const STATUSES=['available'=>'متاحة','loaned'=>'معارة','reserved'=>'محجوزة','damaged'=>'تالفة','lost'=>'مفقودة','processing'=>'قيد المعالجة','written_off'=>'مهلكة'];
 protected $fillable=['title_id','barcode','status','shelf'];
 protected static function booted(): void {
   static::deleting(fn(Copy $c) => RetiredBarcode::retire($c->barcode, $c->id, 'deleted'));
 }
 public function title(){ return $this->belongsTo(Title::class); }
 public function activeLoan(){ return $this->hasOne(Loan::class)->where('status','active')->whereNull('returned_at'); }
 public function statusLabel(): string { return self::STATUSES[$this->status]??$this->status; }
 public function hasHistory(): bool {
   return Loan::withTrashed()->where('copy_id',$this->id)->exists()
     || LoanRequest::withTrashed()->where('copy_id',$this->id)->exists()
     || DamageRecord::withTrashed()->where('copy_id',$this->id)->exists()
     || WriteOff::withTrashed()->where('copy_id',$this->id)->exists()
     || ShelfAuditScan::where('copy_id',$this->id)->exists();
 }
}
