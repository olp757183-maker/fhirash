<?php
namespace App\Http\Controllers;
use App\Models\{AuditLog,LoanPolicy,User};
use App\Services\{SuspensionService,SweepService};
use Illuminate\Http\Request;
class MemberController extends Controller {
 private function manager(){ abort_unless(auth()->user()->canManageMembers(),403); }
 public function index(Request $request, SweepService $sweep){
  if(auth()->user()->user_type==='department_head') return redirect()->route('members.show',auth()->user());
  $this->manager();
  $summary=SweepService::summaryText($sweep->sweepAll());
  $canSee=auth()->user()->canSeeContact();
  $term=trim((string)$request->q);
  $members=User::with('role')
   ->when($term!=='',fn($q)=>$q->where(function($w) use($term,$canSee){
     \App\Support\Search::whereLike($w,'name',$term);
     \App\Support\Search::orWhereLike($w,'academic_number',$term);
     if($canSee){
       \App\Support\Search::orWhereLike($w,'phone',$term);
       \App\Support\Search::orWhereLike($w,'email',$term);
     }
   }))
   ->when($request->user_type,fn($q)=>$q->where('user_type',$request->user_type))
   ->when($request->holder,fn($q)=>$this->filterHolder($q,$request->holder))
   ->when($request->suspended,fn($q)=>$q->whereNotNull('suspended_at'))
   ->latest()->paginate(20)->withQueryString();
  return view('members.index',compact('members','summary'));
 }
 public static function filterHolder($q,string $holder){
  return match($holder){
   'student'=>$q->where('user_type','student'),
   'doctor'=>$q->where('user_type','doctor'),
   'staff'=>$q->whereIn('user_type',['librarian','department_head','super_admin']),
   default=>str_starts_with($holder,'role:') ? $q->where('user_type','custom')->where('role_id',(int)substr($holder,5)) : $q,
  };
 }
 public function show(User $user){
  abort_unless(auth()->id()===$user->id || auth()->user()->canManageMembers(),403);
  $user->load(['role','creator','customFieldValues.field']);
  return view('members.show',[
   'member'=>$user,'policy'=>$user->policy(),
   'loans'=>$user->loans()->with('title','copy')->latest()->get(),
   'requests'=>$user->loanRequests()->with('title')->latest()->get(),
   'dues'=>$user->dues()->with('creator')->latest()->get(),
   'activity'=>AuditLog::where('subject_type',User::class)->where('subject_id',$user->id)->latest()->limit(30)->get(),
   'notifications'=>$user->notifications()->limit(20)->get(),
  ]);
 }
 public function suspend(Request $request, User $user, SuspensionService $s){
  abort_unless(auth()->user()->isSuperAdmin()||auth()->user()->user_type==='librarian'||auth()->user()->hasPermission('members.suspend'),403);
  $data=$request->validate(['reason'=>['required','string','max:500']]);
  $cancelled=$s->suspend($user,$data['reason'],'manual',auth()->user());
  return back()->with('success','أُوقف العضو وأُلغي '.count($cancelled).' طلبًا وحُرّرت نسخها وأُشعر بالسبب.');
 }
 public function lift(User $user, SuspensionService $s){
  abort_unless(auth()->user()->isSuperAdmin()||auth()->user()->user_type==='librarian'||auth()->user()->hasPermission('members.suspend'),403);
  $s->lift($user,'رفع إيقاف يدوي',auth()->user());
  return back()->with('success','رُفع إيقاف العضو؛ يعيد الطلب من جديد.');
 }
}
