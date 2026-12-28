<?php
namespace App\Http\Controllers;
use App\Models\{Category,Copy,Due,Loan,LoanPolicy,Title,User};
use Illuminate\Http\Request;
class ReportController extends Controller {
 public const TYPES=['books'=>'تقرير الكتب','loans'=>'تقرير الاستعارات','members'=>'تقرير الأعضاء','dues'=>'تقرير المستحقات','inventory'=>'تقرير المخزون'];
 private function build(Request $request): array {
  $type=$request->get('type','books'); if(!isset(self::TYPES[$type])) $type='books';
  $from=$request->from; $to=$request->to; $holder=$request->holder;
  $ownScope=auth()->user()->user_type==='department_head';
  $range=fn($q,$col)=>$q->when($from,fn($x)=>$x->whereDate($col,'>=',$from))->when($to,fn($x)=>$x->whereDate($col,'<=',$to));
  $rows=[];$stats=[];$headers=[];
  if($type==='books'){
    $headers=['الكود','العنوان','المؤلف','الكلية / القسم','النسخ','المتاح','الحالة'];
    $titles=$range(Title::with('category')->withCount(['copies','copies as available_count'=>fn($q)=>$q->where('status','available')])
      ->when($request->category_id,fn($q)=>$q->where('category_id',$request->category_id)),'created_at')->latest()->get();
    foreach($titles as $t) $rows[]=[$t->code,$t->title,$t->author,$t->category?->name_ar,$t->copies_count,$t->available_count,$t->statusLabel()];
    $stats=['إجمالي العناوين'=>$titles->count(),'إجمالي النسخ'=>$titles->sum('copies_count'),
      'النسخ المتاحة'=>$titles->sum('available_count'),
      'قيمة الاستبدال'=>$titles->sum(fn($t)=>(int)$t->replacement_price*$t->copies_count)];
  } elseif($type==='loans'){
    $headers=['التيكيت','المستفيد','الكتاب','النسخة','تاريخ الطلب','موعد الإرجاع','الحالة'];
    $loans=$range(Loan::with(['user','title','copy'])->when($ownScope,fn($q)=>$q->where('user_id',auth()->id()))
      ->when($holder,fn($q)=>$q->where('policy_holder',$holder)),'created_at')->latest()->get();
    foreach($loans as $l) $rows[]=[$l->ticket_number,$l->user?->name,$l->title?->title,$l->copy?->barcode,
      $l->loaned_at?->toDateString(),$l->due_at?->toDateString(),
      $l->status==='active'?($l->isOverdue()?'متأخرة':'نشطة'):'مرتجعة'];
    $stats=['الإجمالي'=>$loans->count(),'نشطة'=>$loans->where('status','active')->filter(fn($l)=>!$l->isOverdue())->count(),
      'متأخرة'=>$loans->filter(fn($l)=>$l->isOverdue())->count(),'مرتجعة'=>$loans->where('status','returned')->count()];
  } elseif($type==='members'){
    $headers=['الاسم','النوع','التخصص/القسم','استعارات حالية','الحالة'];
    $members=$range(User::with('role')->when($ownScope,fn($q)=>$q->where('id',auth()->id()))
      ->when($holder,fn($q)=>MemberController::filterHolder($q,$holder)),'created_at')->latest()->get();
    foreach($members as $m) $rows[]=[$m->name,$m->typeLabel(),$m->specialization??$m->department,$m->activeLoansCount(),
      $m->status!=='active'?'محظور/معطّل':($m->isSuspended()?'موقوف':'نشط')];
    $stats=['الإجمالي'=>$members->count(),'الطلاب'=>$members->where('user_type','student')->count(),
      'الدكاترة'=>$members->where('user_type','doctor')->count(),
      'المحظورون'=>$members->where('status','!=','active')->count()];
  } elseif($type==='dues'){
    $headers=['المستفيد','الكتاب','النوع','المبلغ (ريال)','الحالة','التاريخ','سجّله'];
    $dues=$range(Due::with(['user','title','creator'])->when($ownScope,fn($q)=>$q->where('user_id',auth()->id()))
      ->when($holder,fn($q)=>$q->whereHas('user',fn($u)=>MemberController::filterHolder($u,$holder))),'created_at')->latest()->get();
    foreach($dues as $d) $rows[]=[$d->user?->name,$d->title?->title,Due::TYPES[$d->type]??$d->type,$d->amount,
      $d->statusLabel(),$d->created_at->toDateString(),$d->creator?->name];
    $stats=['المعلّق'=>$dues->where('status','open')->sum('amount'),'المحصّل'=>$dues->where('status','settled')->sum('amount'),
      'المسقط'=>$dues->where('status','waived')->sum('amount'),'عدد السجلات'=>$dues->count()];
  } else {
    $headers=['الكلية / القسم (ديوي)','العناوين','النسخ','المتاح','القيمة التقديرية'];
    $cats=Category::withCount('titles')->orderBy('dewey')->get();
    foreach($cats as $c){ $copies=$c->copiesCount(); if($copies===0&&$c->titles_count===0) continue;
      $avail=Copy::where('status','available')->whereHas('title',fn($q)=>$q->where('category_id',$c->id))->count();
      $value=Title::where('category_id',$c->id)->withCount('copies')->get()->sum(fn($t)=>(int)$t->replacement_price*$t->copies_count);
      $rows[]=[$c->name_ar.' ('.$c->dewey.')',$c->titles_count,$copies,$avail,$value]; }
    $stats=['إجمالي العناوين'=>Title::count(),'إجمالي النسخ'=>Copy::count(),
      'النسخ المتاحة'=>Copy::where('status','available')->count(),'الكليات / الأقسام الممثلة'=>count($rows)];
  }
  return compact('type','headers','rows','stats')+['generated'=>$request->boolean('generate')||$request->has('type')];
 }
 public function index(Request $request){
  abort_unless(auth()->user()->hasModule('reports'),403);
  LoanPolicy::ensureDefaults();
  $r=$this->build($request);
  $byHolder=Due::open()->with(['user'=>fn($q)=>$q->withTrashed()])->get()
    ->filter(fn($d)=>$d->user!==null)
    ->groupBy(fn($d)=>LoanPolicy::holderKeyFor($d->user))->map(fn($g)=>$g->sum('amount'));
  return view('reports.index',$r+['types'=>self::TYPES,'categories'=>Category::orderBy('dewey')->get(),
    'holder'=>$request->holder,'byHolder'=>$byHolder]);
 }
 public function export(Request $request){
  abort_unless(auth()->user()->hasModule('reports'),403);
  $r=$this->build($request);
  $csv="\xEF\xBB\xBF".implode(',',$r['headers'])."\n";
  foreach($r['rows'] as $row) $csv.=implode(',',array_map(fn($v)=>'"'.str_replace('"','""',(string)$v).'"',$row))."\n";
  return response($csv,200,['Content-Type'=>'text/csv; charset=UTF-8',
    'Content-Disposition'=>'attachment; filename="fihristak-report.csv"']);
 }
}
