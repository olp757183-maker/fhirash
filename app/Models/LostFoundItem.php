<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
class LostFoundItem extends Model { use SoftDeletes; protected $table='lost_found_items';
 public const STATUSES=['waiting'=>'بانتظار المالك','delivered'=>'تم التسليم','archived'=>'مؤرشف'];
 protected $fillable=['name','description','found_place','found_at','status','recipient_name','delivered_at','notes','recorded_by'];
 protected function casts(): array { return ['found_at'=>'date','delivered_at'=>'date']; }
 public function recorder(){return $this->belongsTo(User::class,'recorded_by');}
}
