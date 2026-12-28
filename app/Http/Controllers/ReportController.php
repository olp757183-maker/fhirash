<?php
namespace App\Http\Controllers;
use App\Models\{AuditLog,Category,Copy,Due,Loan,LoanPolicy,Title,User};
use App\Support\Csv;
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
    $headers=['التيكيت','المستفيد','الكتاب','النسخة','تاريخ الاستعارة','موعد الإرجاع','الحالة'];
    $loans=Loan::with(['user','title','copy'])->when($ownScope,fn($q)=>$q->where('user_id',auth()->id()))
      ->when($holder,fn($q)=>$q->where('policy_holder',$holder))
      ->when($from,fn($q)=>$q->where(fn($w)=>$w->whereNotNull('loaned_at')->whereDate('loaned_at','>=',$from)->orWhere(fn($o)=>$o->whereNull('loaned_at')->whereDate('created_at','>=',$from))))
      ->when($to,fn($q)=>$q->where(fn($w)=>$w->whereNotNull('loaned_at')->whereDate('loaned_at','<=',$to)->orWhere(fn($o)=>$o->whereNull('loaned_at')->whereDate('created_at','<=',$to))))
      ->latest()->get();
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
    $cats=Category::when($request->category_id,fn($q)=>$q->where('id',$request->category_id))->orderBy('dewey')->get();
    $totalTitles=0;$totalCopies=0;$totalAvail=0;
    foreach($cats as $c){
      $titleBase=$range(Title::where('category_id',$c->id),'created_at');
      $titleIds=(clone $titleBase)->pluck('id');
      $titlesCount=$titleIds->count();
      $copies=$titleIds->isEmpty()?0:Copy::whereIn('title_id',$titleIds)->count();
      if($copies===0&&$titlesCount===0) continue;
      $avail=Copy::whereIn('title_id',$titleIds)->where('status','available')->count();
      $value=(clone $titleBase)->withCount('copies')->get()->sum(fn($t)=>(int)$t->replacement_price*$t->copies_count);
      $totalTitles+=$titlesCount;$totalCopies+=$copies;$totalAvail+=$avail;
      $rows[]=[$c->name_ar.' ('.$c->dewey.')',$titlesCount,$copies,$avail,$value];
    }
    $stats=['إجمالي العناوين'=>$totalTitles,'إجمالي النسخ'=>$totalCopies,
      'النسخ المتاحة'=>$totalAvail,'الكليات / الأقسام الممثلة'=>count($rows)];
  }
  return compact('type','headers','rows','stats')+['generated'=>$request->boolean('generate')||$request->has('type')];
 }
 public function index(Request $request){
  abort_unless(auth()->user()->hasModule('reports'),403);
  LoanPolicy::ensureDefaults();
  $r=$this->build($request);
  $ownScope=auth()->user()->user_type==='department_head';
  $byHolder=Due::open()->when($ownScope,fn($q)=>$q->where('user_id',auth()->id()))
    ->with(['user'=>fn($q)=>$q->withTrashed()])->get()
    ->filter(fn($d)=>$d->user!==null)
    ->groupBy(fn($d)=>LoanPolicy::holderKeyFor($d->user))->map(fn($g)=>$g->sum('amount'));
  return view('reports.index',$r+['types'=>self::TYPES,'categories'=>Category::orderBy('dewey')->get(),
    'holder'=>$request->holder,'byHolder'=>$byHolder]);
 }
 public function export(Request $request){
  abort_unless(auth()->user()->hasModule('reports'),403);
  $r=$this->build($request);
  $csv="\xEF\xBB\xBF".Csv::encodeRow($r['headers']);
  foreach($r['rows'] as $row) $csv.=Csv::encodeRow($row);
  AuditLog::record('report.exported',null,['type'=>$r['type'],'rows'=>count($r['rows'])]);
  return response($csv,200,['Content-Type'=>'text/csv; charset=UTF-8',
    'Content-Disposition'=>'attachment; filename="fihristak-report.csv"']);
 }
}
