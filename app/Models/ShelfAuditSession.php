<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
class ShelfAuditSession extends Model { use SoftDeletes; protected $table='shelf_audit_sessions';
 protected $fillable=['category_id','category_name','shelf','status','started_by','finished_at','summary'];
 protected function casts(): array { return ['finished_at'=>'datetime','summary'=>'array']; }
 public function scans(){return $this->hasMany(ShelfAuditScan::class,'session_id');}
 public function starter(){return $this->belongsTo(User::class,'started_by');}
 /** Expected copies: on this shelf (or all), optional category, excluding written-off. */
 public function expectedCopies(){
   return Copy::with('title')->where('status','!=','written_off')
     ->when($this->shelf!=='كل الرفوف',fn($q)=>$q->where('shelf',$this->shelf))
     ->when($this->category_id,fn($q)=>$q->whereHas('title',fn($t)=>$t->where('category_id',$this->category_id)))
     ->orderBy('barcode')->get();
 }
}
