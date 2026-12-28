<?php
namespace App\Http\Controllers;
use App\Models\{Category,Copy,Due,Loan,Title};
use Illuminate\Http\Request;
class InventoryController extends Controller {
 private function guard(){ abort_unless(auth()->user()->hasModule('inventory'),403); }
 public function index(Request $request){
  $this->guard();
  $byStatus=Copy::selectRaw('status,count(*) c')->groupBy('status')->pluck('c','status');
  $copies=Copy::with(['title.category','activeLoan.user'])
    ->when($request->status,fn($q)=>$q->where('status',$request->status))
    ->orderBy('barcode')->paginate(50)->withQueryString();
  $distribution=Category::all()->map(fn($c)=>['name'=>$c->name_ar,'dewey'=>$c->dewey,'copies'=>$c->copiesCount()])
    ->filter(fn($r)=>$r['copies']>0)->sortByDesc('copies')->values();
  $mostBorrowed=Title::withCount('loans')->orderByDesc('loans_count')->take(5)->get();
  // loans relation added dynamically below via Title::loans if missing guard
  $titlesForVal=Title::withCount('copies')->get();
  $financial=[
   'purchase'=>$titlesForVal->sum(fn($t)=>(int)$t->purchase_price*$t->copies_count),
   'replacement'=>$titlesForVal->sum(fn($t)=>(int)$t->replacement_price*$t->copies_count),
   'damage_due'=>(int)Due::open()->whereIn('type',['damage','lost'])->sum('amount'),
   'late_due'=>(int)Due::open()->where('type','late')->sum('amount')
     + Loan::active()->get()->sum(fn($l)=>$l->accruedFine()),
  ];
  return view('inventory.index',compact('byStatus','copies','distribution','mostBorrowed','financial')
    +['total'=>Copy::count()]);
 }
 public function export(){
  $this->guard();
  $rows=Copy::with(['title.category','activeLoan.user'])->orderBy('barcode')->get();
  $csv="\xEF\xBB\xBFالعنوان,كود العنوان,باركود النسخة,الكلية / القسم,الرف,حالة النسخة,المستعير,موعد الإرجاع,سعر الشراء,سعر الاستبدال\n";
  foreach($rows as $c){
    $vals=[$c->title?->title,$c->title?->code,$c->barcode,$c->title?->category?->name_ar,$c->shelf,$c->statusLabel(),
      $c->activeLoan?->user?->name,$c->activeLoan?->due_at?->toDateString(),$c->title?->purchase_price,$c->title?->replacement_price];
    $csv.=implode(',',array_map(fn($v)=>'"'.str_replace('"','""',(string)$v).'"',$vals))."\n";
  }
  return response($csv,200,['Content-Type'=>'text/csv; charset=UTF-8','Content-Disposition'=>'attachment; filename="fihristak-inventory.csv"']);
 }
}
