<?php
namespace App\Http\Controllers;
use App\Models\{Copy,Loan,LoanRequest,Title,User};
use App\Services\LoanService;
use App\Support\{Digits,Search};
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
class LoanController extends Controller {
 private function desk(){ abort_unless(auth()->user()->isStaff()||auth()->user()->hasPermission('loans.manage'),403); }
 public function catalogue(Request $request){
  $u=auth()->user();
  $titles=Title::with('category')->withCount(['copies','copies as available_count'=>fn($q)=>$q->where('status','available')])
   ->search($request->q)
   ->latest()->paginate(24)->withQueryString();
  $myTitleIds=$u->loans()->active()->pluck('title_id')->merge($u->loanRequests()->open()->pluck('title_id'))->all();
  return view('catalogue.index',['titles'=>$titles,'member'=>$u,'myTitleIds'=>$myTitleIds,
    'activeCount'=>$u->activeLoansCount(),'pendingCount'=>$u->loanRequests()->where('status','pending')->count(),
    'policy'=>$u->policy()]);
 }
 public function books(Request $request){ return app(BookController::class)->index($request); }
 public function teacherHome(Request $request){
  abort_unless(auth()->user()->hasModule('teacher-home'),403);
  $u=auth()->user();
  $results=Title::with('category')->withCount(['copies','copies as available_count'=>fn($q)=>$q->where('status','available')])
    ->search($request->q)
    ->latest()->take(8)->get();
  return view('teacher.home',['member'=>$u,'loans'=>$u->loans()->with('title')->latest()->get(),
    'requests'=>$u->loanRequests()->with('title')->latest()->get(),'results'=>$results,'policy'=>$u->policy(),
    'nearestDue'=>$u->loans()->active()->min('due_at')]);
 }
 public function storeTitle(Request $request){ // legacy quick-add kept working, delegates to full cataloguing fields
  $this->desk();
  $request->merge(['author'=>$request->author?:'—','barcode'=>$request->barcode_prefix,
    'copies'=>$request->copies??1,
    'replacement_price'=>$request->replacement_price??0,
    'category_id'=>$request->category_id??\App\Models\Category::first()?->id]);
  return app(BookController::class)->store($request);
 }
 public function myLoans(){
  $u=auth()->user();
  return view('loans.mine',['loans'=>$u->loans()->with('title','copy')->latest()->get(),
    'requests'=>$u->loanRequests()->with('title','copy')->latest()->get(),'member'=>$u,'policy'=>$u->policy()]);
 }
 public function requestTitle(Title $title, LoanService $loans){
  $loans->request(auth()->user(),$title);
  return back()->with('success','أُرسل طلبك؛ يظهر فورًا عند الأمين بحالة «انتظار».');
 }
 /** Unified circulation screen (prototype tabs). */
 public function requests(Request $request){
  $this->desk();
  $tab=$request->get('tab','all');
  $reqs=LoanRequest::with(['user','title','copy'])->latest()->get();
  $loans=Loan::with(['user','title','copy'])->latest()->get();
  $items=collect();
  foreach($reqs as $r){ if($r->status==='fulfilled') continue;
    $items->push(['kind'=>'request','obj'=>$r,'status'=>match($r->status){'pending'=>'pending','approved'=>'approved','rejected'=>'rejected',default=>'cancelled'},
      'date'=>$r->created_at]); }
  foreach($loans as $l) $items->push(['kind'=>'loan','obj'=>$l,
    'status'=>$l->status==='active'?($l->isOverdue()?'overdue':'active'):'returned','date'=>$l->created_at]);
  $counts=['all'=>$items->count()];
  foreach(['pending','approved','active','overdue','returned','rejected','cancelled'] as $s) $counts[$s]=$items->where('status',$s)->count();
  if($tab!=='all') $items=$items->where('status',$tab);
  $sorted=$items->sortByDesc('date')->values();
  $perPage=30;
  $page=max(1,(int)$request->integer('page',1));
  $pagedItems=new LengthAwarePaginator($sorted->forPage($page,$perPage)->values(),$sorted->count(),$perPage,$page,[
    'path'=>$request->url(),'query'=>$request->query(),
  ]);
  $members=User::where('status','active')->whereNotIn('user_type',['super_admin','librarian'])
    ->whereNull('suspended_at')->orderBy('name')->limit(20)->get();
  $availableTitles=Title::whereHas('copies',fn($q)=>$q->where('status','available'))
    ->withCount(['copies as available_count'=>fn($q)=>$q->where('status','available')])->orderBy('title')->limit(50)->get();
  return view('loans.requests',['items'=>$pagedItems,'tab'=>$tab,'counts'=>$counts,
    'members'=>$members,'availableTitles'=>$availableTitles]);
 }
 public function membersSearch(Request $request){
  $this->desk();
  $term=trim((string)$request->q);
  $canSee=auth()->user()->canSeeContact();
  $members=User::with('role')->where('status','active')->whereNotIn('user_type',['super_admin','librarian'])
    ->whereNull('suspended_at')
    ->when($term!=='',fn($q)=>$q->where(function($w) use($term,$canSee){
      Search::whereLike($w,'name',$term);
      Search::orWhereLike($w,'academic_number',$term);
      if($canSee) Search::orWhereLike($w,'email',$term);
    }))
    ->orderBy('name')->limit(20)->get()
    ->map(fn(User $m)=>[
      'id'=>$m->id,
      'name'=>$m->name,
      'academic_number'=>$m->academic_number,
      'type_label'=>$m->typeLabel(),
    ]);
  return response()->json(['members'=>$members]);
 }
 public function approve(LoanRequest $loanRequest, LoanService $loans){
  $this->desk(); $loans->approve(auth()->user(),$loanRequest);
  return back()->with('success','اعُتمد الطلب وحُجزت نسخة.');
 }
 public function reject(Request $request, LoanRequest $loanRequest, LoanService $loans){
  $this->desk(); $loans->reject(auth()->user(),$loanRequest,$request->reason);
  return back()->with('success','رُفض الطلب وأُشعر العضو.');
 }
 public function pickup(LoanRequest $loanRequest, LoanService $loans){
  $this->desk(); $loan=$loans->pickup(auth()->user(),$loanRequest);
  return back()->with('success','تأكد الاستلام وسُلّمت النسخة. التيكيت: '.$loan->ticket_number);
 }
 /** Deliver panel: barcode of copy OR title code/barcode + existing beneficiary. */
 public function directLend(Request $request, LoanService $loans){
  $this->desk();
  $data=$request->validate(['member_id'=>['required','exists:users,id'],'barcode'=>['required','string']]);
  $copy=$this->resolveCopy(trim($data['barcode']));
  $loan=$loans->directLend(User::findOrFail($data['member_id']),$copy);
  return back()->with('success','سُلّم الكتاب. التيكيت: '.$loan->ticket_number.' — النسخة '.$copy->barcode);
 }
 /** Beneficiary modal equivalent: existing member + chosen title, or register-and-lend new member. */
 public function checkout(Request $request, LoanService $loans){
  $this->desk();
  if($request->filled('new_email')) $request->merge(['new_email'=>mb_strtolower(trim((string)$request->input('new_email')))]);
  $data=$request->validate(['title_id'=>['required','exists:titles,id'],'member_id'=>['nullable','exists:users,id'],
    'new_name'=>['nullable','string','max:255'],'new_email'=>['nullable','email','unique:users,email',function($attr,$val,$fail){
      if($val && User::withTrashed()->whereRaw('LOWER(email) = ?',[mb_strtolower(trim((string)$val))])->exists())
        $fail('البريد الإلكتروني مسجّل بالفعل.');
    }],
    'new_phone'=>['nullable','string','max:30'],'new_academic_number'=>['nullable','string','max:50','unique:users,academic_number'],
    'new_type'=>['nullable','in:student,doctor']]);
  $title=Title::findOrFail($data['title_id']);
  if($title->internal_only) return back()->withErrors(['title_id'=>'هذا الكتاب للقراءة داخل المكتبة فقط ولا يُعار.']);
  if(empty($data['member_id']) && (empty($data['new_name'])||empty($data['new_email'])||empty($data['new_phone'])))
    return back()->withInput()->withErrors(['new_name'=>'اختر مستفيدًا موجودًا أو املأ بيانات تسجيل مستفيد جديد.']);
  [$member,$loan,$tempNote,$copy]=DB::transaction(function() use($data,$title,$loans){
    $copy=Copy::where('title_id',$title->id)->where('status','available')->orderBy('id')->lockForUpdate()->first();
    if(!$copy) throw ValidationException::withMessages(['title_id'=>'لا نسخة متاحة من هذا العنوان.']);
    $temp='';
    if(!empty($data['member_id'])){
      $m=User::findOrFail($data['member_id']);
    } else {
      $res=app(\App\Services\AccountService::class)->create(auth()->user(),[
        'user_type'=>$data['new_type']??'student','name'=>$data['new_name'],'email'=>$data['new_email'],
        'phone'=>$data['new_phone'],'academic_number'=>$data['new_academic_number']??null]);
      $m=$res['user']; $temp=' كلمة مروره المؤقتة (مرة واحدة): '.$res['temporary_password'];
    }
    $l=$loans->directLend($m,$copy);
    return [$m,$l,$temp,$copy];
  });
  return back()->with('success','سُلّم «'.$title->title.'» إلى '.$member->name.'. التيكيت: '.$loan->ticket_number.$tempNote);
 }
 private function resolveCopy(string $code): Copy {
  $code=Digits::normalize($code);
  $low=mb_strtolower($code);
  $copy=Copy::where('barcode',$code)->first() ?? Copy::whereRaw('LOWER(barcode) = ?',[$low])->first();
  if($copy) return $copy;
  $title=Title::where('barcode',$code)->orWhere('code',$code)->first()
    ?? Title::whereRaw('LOWER(barcode) = ? OR LOWER(code) = ?',[$low,$low])->first();
  if($title){ $c=$title->availableCopies()->first();
    if($c) return $c;
    throw ValidationException::withMessages(['barcode'=>'لا نسخة متاحة من هذا العنوان.']); }
  throw ValidationException::withMessages(['barcode'=>'باركود/كود غير معروف: '.$code]);
 }
 /** Return panel: ticket OR copy barcode OR unambiguous title code. */
 public function returnByCode(Request $request){
  $this->desk();
  $data=$request->validate(['code'=>['required','string']]);
  $code=Digits::normalize($data['code']); $low=mb_strtolower($code);
  $loan=Loan::active()->whereRaw('LOWER(ticket_number) = ?',[$low])->first()
    ?? Loan::active()->whereHas('copy',fn($q)=>$q->whereRaw('LOWER(barcode) = ?',[$low]))->first();
  if(!$loan){
    $titleMatches=Loan::active()->whereHas('title',fn($q)=>$q->whereRaw('LOWER(barcode) = ? OR LOWER(code) = ?',[$low,$low]))->get();
    if($titleMatches->count()>1){
      return back()->withErrors(['code'=>"توجد {$titleMatches->count()} إعارات نشطة لهذا العنوان؛ أدخل باركود النسخة نفسها أو رقم التيكيت لتحديد الإعارة المقصودة."]);
    }
    $loan=$titleMatches->first();
  }
  if(!$loan){
    $copy=Copy::whereRaw('LOWER(barcode) = ?',[$low])->first();
    if($copy && $copy->status==='written_off')
      return back()->withErrors(['code'=>'هذه النسخة مُعدَمة وخارج الخدمة وليس لها إعارة نشطة.']);
    return back()->withErrors(['code'=>'لا إعارة نشطة بهذا التيكيت/الباركود/الكود.']);
  }
  return redirect()->route('loans.return_form',$loan);
 }
 public function returnForm(Loan $loan){ $this->desk();
  return view('loans.return',['loan'=>$loan->load(['user','title','copy'])]); }
 public function renew(Loan $loan, LoanService $loans){
  abort_unless(auth()->id()===$loan->user_id||auth()->user()->isStaff()||auth()->user()->hasPermission('loans.manage'),403);
  $loans->renew(auth()->user(),$loan);
  return back()->with('success','جُدّدت الإعارة حتى '.$loan->fresh()->due_at->toDateString());
 }
 public function returnLoan(Request $request, Loan $loan, LoanService $loans){
  $this->desk();
  $data=$request->validate(['condition'=>['required','in:normal,damaged,lost'],
    'damage_amount'=>['nullable','integer','min:0'],'notes'=>['nullable','string']]);
  $loans->returnLoan(auth()->user(),$loan,$data['condition'],$data['damage_amount']??null,$data['notes']??null);
  return redirect()->route('loans.requests')->with('success','أُرجعت النسخة وسُجّلت المستحقات/التلف إن وجدت.');
 }
}
