<?php
namespace App\Http\Controllers;
use App\Models\{AuditLog,DamageRecord,Due,Loan,RetiredBarcode,WriteOff};
use App\Services\DuesService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
class DamageController extends Controller {
 private function staff(){ abort_unless(auth()->user()->isStaff()||auth()->user()->hasPermission('damage.manage'),403); }
 public function index(Request $request){
  abort_unless(auth()->user()->hasModule('damage'),403);
  $tab=$request->get('tab','damage');
  $term=trim((string)$request->q);
  $damages=DamageRecord::with(['user','title','copy','due'])
    ->when($term!=='',fn($q)=>$q->where(fn($w)=>$w->whereHas('user',fn($u)=>\App\Support\Search::whereLike($u,'name',$term))
      ->orWhereHas('title',fn($t)=>\App\Support\Search::whereLike($t,'title',$term))))
    ->latest()->paginate(50)->withQueryString();
  $writeOffs=WriteOff::with(['title','copy','due','decider'])->latest()->paginate(50)->withQueryString();
  $overdue=Loan::active()->with(['user','title','copy'])->get()->filter(fn($l)=>$l->isOverdue())->values();
  return view('damage.index',['tab'=>$tab,'damages'=>$damages,'writeOffs'=>$writeOffs,'overdue'=>$overdue,
    'staff'=>auth()->user()->isStaff()||auth()->user()->hasPermission('damage.manage'),
    'counts'=>['damage'=>DamageRecord::count(),'writeoff'=>WriteOff::count(),'overdue'=>$overdue->count()]]);
 }
 public function settleDue(Request $request, DamageRecord $damage, DuesService $dues){ $this->staff();
  $d=$request->validate(['mode'=>['required',Rule::in(['collect','waive','repair'])]]);
  abort_unless($damage->due && $damage->due->status==='open',422,'لا مستحق معلّق مرتبط.');
  $dues->settle(auth()->user(),$damage->due,$d['mode']);
  return back()->with('success','سُوّي المستحق المرتبط ووثّق بالاسم والتاريخ.');
 }
 public function repair(DamageRecord $damage){ $this->staff();
  abort_unless($damage->status==='processing'&&$damage->kind==='damaged',422);
  $damage->update(['status'=>'repaired']);
  AuditLog::record('damage.repaired',$damage);
  return back()->with('success','سُجّلت الإصلاح؛ أعد النسخة إلى المتاح عند جاهزيتها.');
 }
 public function restore(DamageRecord $damage){ $this->staff();
  abort_unless(in_array($damage->status,['processing','repaired'],true),422);
  DB::transaction(function() use($damage){
    $damage->update(['status'=>'restored']);
    $damage->copy?->update(['status'=>'available']);
  });
  AuditLog::record('damage.restored',$damage);
  return back()->with('success','أُعيدت النسخة إلى المتاح.');
 }
 public function writeOffForm(DamageRecord $damage){ $this->staff();
  abort_unless(in_array($damage->status,['processing','repaired'],true),422);
  return view('damage.writeoff',['damage'=>$damage->load(['user','title','copy','due'])]);
 }
 public function writeOff(Request $request, DamageRecord $damage, DuesService $dues){ $this->staff();
  abort_unless(in_array($damage->status,['processing','repaired'],true),422);
  $d=$request->validate(['reason'=>['required',Rule::in(WriteOff::REASONS)],'detail'=>['nullable','string'],
    'dues_fate'=>['nullable',Rule::in(array_keys(WriteOff::FATES))]]);
  if(str_starts_with($d['reason'],'أخرى')&&trim($d['detail']??'')==='')
    return back()->withInput()->withErrors(['detail'=>'تفاصيل القرار إلزامية عند اختيار «أخرى».']);
  $due=$damage->due;
  if($due&&$due->status==='open'&&empty($d['dues_fate']))
    return back()->withInput()->withErrors(['dues_fate'=>'مصير المستحق المرتبط يُحسَم في هذا القرار.']);
  DB::transaction(function() use($d,$damage,$due,$dues){
    $wo=WriteOff::create(['title_id'=>$damage->title_id,'title_label'=>$damage->title?->title??'—',
      'copy_id'=>$damage->copy_id,'copies_count'=>1,'previous_status'=>$damage->copy?->statusLabel(),
      'reason'=>$d['reason'],'detail'=>$d['detail']??null,'damage_record_id'=>$damage->id,
      'due_id'=>$due?->id,'dues_fate'=>$d['dues_fate']??null,'decided_by'=>auth()->id()]);
    if($damage->copy){
      $damage->copy->update(['status'=>'written_off']);
      RetiredBarcode::retire($damage->copy->barcode,$damage->copy->id,'written_off');
    }
    $damage->update(['status'=>'written_off']);
    if($due&&$due->status==='open'&&($d['dues_fate']??'keep')!=='keep')
      $dues->settle(auth()->user(),$due,$d['dues_fate']==='collect'?'collect':'waive');
    AuditLog::record('copy.written_off',$wo,['title'=>$wo->title_label,'reason'=>$d['reason'],'dues_fate'=>$d['dues_fate']??null]);
  });
  return redirect()->route('damage.index',['tab'=>'writeoff'])->with('success','أُعدمت النسخة نهائيًا وسُجّل قرار الإهلاك ومصير المستحق.');
 }
}
