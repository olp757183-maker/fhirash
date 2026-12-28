<?php
namespace App\Http\Controllers;
use App\Models\{AuditLog,Authority,Title};
use App\Support\Search;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
/** Small functional addition: prototype showed «قيد البناء» only. */
class AuthorityController extends Controller {
 private function staff(){ abort_unless(auth()->user()->isStaff()||auth()->user()->hasPermission('authorities.manage'),403); }
 public function index(Request $request){
  abort_unless(auth()->user()->hasModule('authorities'),403);
  $term=trim((string)$request->q);
  $items=Authority::when($request->type,fn($q)=>$q->where('type',$request->type))
   ->when($term!=='',fn($q)=>$q->where(function($w) use($term){
     Search::whereLike($w,'name',$term);
     Search::orWhereLike($w,'name_en',$term);
   }))
   ->orderBy('type')->orderBy('name')->paginate(50)->withQueryString();
  foreach($items as $a) $a->titles_count=$a->type==='author'?Title::where('author',$a->name)->count()
    :($a->type==='publisher'?Title::where('publisher',$a->name)->count():0);
  return view('authorities.index',['items'=>$items,'staff'=>auth()->user()->isStaff()||auth()->user()->hasPermission('authorities.manage')]);
 }
 public function store(Request $request){ $this->staff();
  $d=$request->validate(['type'=>['required',Rule::in(array_keys(Authority::TYPES))],'name'=>['required','string','max:255'],
   'name_en'=>['nullable','string','max:255'],'notes'=>['nullable','string']]);
  $existing=Authority::withTrashed()->where('type',$d['type'])->where('name',$d['name'])->first();
  if($existing){
   if(!$existing->trashed()) return back()->withErrors(['name'=>'سجل الاستناد موجود.']);
   $existing->restore(); $existing->update($d+['status'=>'approved']);
   AuditLog::record('authority.created',$existing);
   return back()->with('success','أُضيف سجل الاستناد.');
  }
  $a=Authority::create($d+['status'=>'approved']); AuditLog::record('authority.created',$a);
  return back()->with('success','أُضيف سجل الاستناد.');
 }
 public function update(Request $request, Authority $authority){ $this->staff();
  $d=$request->validate(['name'=>['required','string','max:255',Rule::unique('authorities','name')->where('type',$authority->type)->ignore($authority->id)],
   'name_en'=>['nullable','string','max:255'],
   'notes'=>['nullable','string'],'status'=>['required',Rule::in(['approved','pending'])]]);
  $oldName=$authority->name;
  DB::transaction(function() use($authority,$d,$oldName){
   $authority->update($d);
   if($oldName!==$d['name']){
     if($authority->type==='author') Title::where('author',$oldName)->update(['author'=>$d['name']]);
     elseif($authority->type==='publisher') Title::where('publisher',$oldName)->update(['publisher'=>$d['name']]);
   }
   AuditLog::record('authority.updated',$authority,['old_name'=>$oldName,'name'=>$d['name']]);
  });
  return back()->with('success','حُفظ سجل الاستناد.');
 }
 public function destroy(Authority $authority){ $this->staff();
  AuditLog::record('authority.deleted',$authority,['type'=>$authority->type,'name'=>$authority->name]);
  $authority->delete();
  return back()->with('success','حُذف سجل الاستناد (حذف ناعم).'); }
}
