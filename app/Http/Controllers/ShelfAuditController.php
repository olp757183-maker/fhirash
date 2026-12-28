<?php
namespace App\Http\Controllers;
use App\Models\{AuditLog,Category,Copy,ShelfAuditScan,ShelfAuditSession};
use Illuminate\Http\Request;
class ShelfAuditController extends Controller {
 private function staff(){ abort_unless(auth()->user()->isStaff()||auth()->user()->hasPermission('shelf_audit.manage'),403); }
 public function index(){
  abort_unless(auth()->user()->hasModule('shelf-audit'),403);
  $shelves=Copy::whereNotNull('shelf')->distinct()->orderBy('shelf')->pluck('shelf');
  $running=ShelfAuditSession::where('status','running')->latest()->first();
  $classified=$running?$this->classify($running):null;
  return view('shelf-audit.index',['categories'=>Category::orderBy('dewey')->get(),'shelves'=>$shelves,
    'running'=>$running,'classified'=>$classified,
    'sessions'=>ShelfAuditSession::latest()->take(20)->get(),
    'staff'=>auth()->user()->isStaff()||auth()->user()->hasPermission('shelf_audit.manage')]);
 }
 private function classify(ShelfAuditSession $s): array {
  $expected=$s->expectedCopies(); $scannedIds=$s->scans()->pluck('copy_id')->all();
  $found=[];$missing=[];$loaned=[];$other=[];
  foreach($expected as $c){
    if(in_array($c->id,$scannedIds,true)) $found[]=$c;
    elseif($c->status==='available') $missing[]=$c;
    elseif($c->status==='loaned') $loaned[]=$c;
    else $other[]=$c;
  }
  return compact('expected','found','missing','loaned','other');
 }
 public function store(Request $request){ $this->staff();
  $d=$request->validate(['category_id'=>['nullable','exists:categories,id'],'shelf'=>['required','string','max:32']]);
  if(ShelfAuditSession::where('status','running')->exists()) return back()->withErrors(['shelf'=>'توجد جلسة جرد جارية؛ أنهِها أولًا.']);
  $cat=!empty($d['category_id'])?Category::find($d['category_id']):null;
  $s=ShelfAuditSession::create(['category_id'=>$cat?->id,'category_name'=>$cat?->name_ar,'shelf'=>$d['shelf'],
    'status'=>'running','started_by'=>auth()->id()]);
  AuditLog::record('shelf_audit.started',$s,['shelf'=>$d['shelf'],'category'=>$cat?->name_ar]);
  return back()->with('success','بدأت جلسة الجرد. المتوقع: '.$s->expectedCopies()->count().' نسخة.');
 }
 public function scan(Request $request, ShelfAuditSession $session){ $this->staff();
  abort_unless($session->status==='running',422);
  $d=$request->validate(['barcode'=>['required','string']]); $code=\App\Support\Digits::normalize($d['barcode']); $low=mb_strtolower($code);
  $copy=Copy::where('barcode',$code)->first() ?? Copy::whereRaw('LOWER(barcode) = ?',[$low])->first();
  if(!$copy){
    $title=\App\Models\Title::whereRaw('LOWER(barcode) = ? OR LOWER(code) = ?',[$low,$low])->first();
    return back()->withErrors(['barcode'=>$title?'هذا باركود عنوان لا نسخة؛ امسح باركود النسخة نفسها (مثل '.$title->barcode.'-01).':'باركود مجهول: '.$code]);
  }
  if($copy->status==='written_off')
    return back()->withErrors(['barcode'=>'هذه النسخة مُعدَمة ومشطوبة من المخزون ولا تدخل في الجرد.']);
  if(!$session->expectedCopies()->contains('id',$copy->id))
    return back()->withErrors(['barcode'=>'هذه النسخة لا تخص جلسة الجرد الحالية (رف/قسم مختلف).']);
  if($session->scans()->where('copy_id',$copy->id)->exists())
    return back()->withErrors(['barcode'=>'هذه النسخة مُسحت مسبقًا في هذه الجلسة.']);
  ShelfAuditScan::create(['session_id'=>$session->id,'copy_id'=>$copy->id,'scanned_by'=>auth()->id()]);
  return back()->with('success','وُجدت النسخة '.$copy->barcode.' — '.$copy->title?->title);
 }
 public function finish(ShelfAuditSession $session){ $this->staff();
  abort_unless($session->status==='running',422);
  $c=$this->classify($session);
  $summary=['expected'=>count($c['expected']),'found'=>count($c['found']),'loaned'=>count($c['loaned']),
    'other'=>count($c['other']),'missing'=>count($c['missing']),
    'found_barcodes'=>collect($c['found'])->pluck('barcode')->all(),
    'missing_barcodes'=>collect($c['missing'])->pluck('barcode')->all(),
    'loaned_barcodes'=>collect($c['loaned'])->pluck('barcode')->all(),
    'other_barcodes'=>collect($c['other'])->pluck('barcode')->all()];
  $session->update(['status'=>'finished','finished_at'=>now(),'summary'=>$summary]);
  AuditLog::record('shelf_audit.finished',$session,$summary);
  return back()->with('success','انتهى الجرد: المتوقع '.$summary['expected'].' = وُجدت '.$summary['found']
    .' + معارة موثّقة '.$summary['loaned'].' + موثّقة بحالة أخرى '.$summary['other'].' + مفقودة فعلًا '.$summary['missing'].'.');
 }
}
