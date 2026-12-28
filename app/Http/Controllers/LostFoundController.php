<?php
namespace App\Http\Controllers;
use App\Models\{AuditLog,LostFoundItem};
use App\Services\InstitutionClock;
use App\Support\Search;
use Illuminate\Http\Request;
class LostFoundController extends Controller {
 private function staff(){ abort_unless(auth()->user()->isStaff()||auth()->user()->hasPermission('lost_found.manage'),403); }
 public function index(Request $request){
  abort_unless(auth()->user()->hasModule('lost-found'),403);
  $staff=auth()->user()->isStaff()||auth()->user()->hasPermission('lost_found.manage');
  $term=trim((string)$request->q);
  $items=LostFoundItem::when($request->status,fn($q)=>$q->where('status',$request->status))
   ->when($term!=='',fn($q)=>$q->where(function($w) use($term,$staff){
     Search::whereLike($w,'name',$term);
     Search::orWhereLike($w,'description',$term);
     Search::orWhereLike($w,'found_place',$term);
     if($staff){
       Search::orWhereLike($w,'notes',$term);
       Search::orWhereLike($w,'recipient_name',$term);
     }
   }))
   ->latest('found_at')->paginate(50)->withQueryString();
  return view('lost-found.index',['items'=>$items,
    'counts'=>['total'=>LostFoundItem::count(),'waiting'=>LostFoundItem::where('status','waiting')->count(),
      'delivered'=>LostFoundItem::where('status','delivered')->count(),'archived'=>LostFoundItem::where('status','archived')->count()],
    'staff'=>$staff]);
 }
 public function store(Request $request){ $this->staff();
  $today=InstitutionClock::today()->toDateString();
  $d=$request->validate(['name'=>['required','string','max:255'],'description'=>['required','string'],
   'found_place'=>['required','string','max:255'],'found_at'=>['required','date','before_or_equal:'.$today],'notes'=>['nullable','string']]);
  $i=LostFoundItem::create($d+['status'=>'waiting','recorded_by'=>auth()->id()]);
  AuditLog::record('lost_found.registered',$i,['name'=>$i->name]);
  return back()->with('success','سُجّل الغرض الموجود داخل المكتبة.');
 }
 public function deliver(Request $request, LostFoundItem $item){ $this->staff();
  abort_unless($item->status==='waiting',422);
  $today=InstitutionClock::today()->toDateString();
  $d=$request->validate(['recipient_name'=>['required','string','max:255'],
   'delivered_at'=>['required','date','before_or_equal:'.$today,'after_or_equal:'.$item->found_at->toDateString()]]);
  $item->update($d+['status'=>'delivered']);
  AuditLog::record('lost_found.delivered',$item,['recipient'=>$d['recipient_name']]);
  return back()->with('success','سُلّم الغرض لمالكه بعد التحقق.');
 }
 public function archive(LostFoundItem $item){ $this->staff();
  abort_unless($item->status==='waiting',422);
  $item->update(['status'=>'archived']); AuditLog::record('lost_found.archived',$item);
  return back()->with('success','أُرشف الغرض.');
 }
 public function unarchive(LostFoundItem $item){ $this->staff();
  abort_unless($item->status==='archived',422);
  $item->update(['status'=>'waiting']); AuditLog::record('lost_found.unarchived',$item);
  return back()->with('success','أُعيد الغرض للانتظار.');
 }
}
