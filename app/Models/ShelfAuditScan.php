<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class ShelfAuditScan extends Model { protected $table='shelf_audit_scans';
 protected $fillable=['session_id','copy_id','scanned_by'];
 public function copy(){return $this->belongsTo(Copy::class);}
}
