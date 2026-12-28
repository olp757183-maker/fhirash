<?php
namespace App\Http\Controllers;
use App\Models\{AuditLog,Role,User};
use App\Services\AccountService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
class AdminsController extends Controller {
 private function superOnly(){ abort_unless(auth()->user()->isSuperAdmin(),403); }
 public function index(){ $this->superOnly();
  $admins=User::whereIn('user_type',['super_admin','librarian'])->orWhereNotNull('admin_role_label')
    ->orderBy('created_at')->get();
  return view('admins.index',['admins'=>$admins,'roles'=>Role::withCount('users')->orderBy('id')->get()]);
 }
 public function store(Request $request, AccountService $accounts){ $this->superOnly();
  if($request->filled('email')) $request->merge(['email'=>mb_strtolower(trim((string)$request->input('email')))]);
  $d=$request->validate(['name'=>['required','string','max:255'],'email'=>['required','email','unique:users,email',function($attr,$val,$fail){
    if(User::withTrashed()->whereRaw('LOWER(email) = ?',[mb_strtolower(trim((string)$val))])->exists())
      $fail('البريد الإلكتروني مسجّل بالفعل.');
  }],
   'phone'=>['required','string','max:30'],'admin_role_label'=>['required',Rule::in(['Super Admin','أمين مكتبة','أدمن دولي','حساب المفقودات'])]]);
  $type=$d['admin_role_label']==='Super Admin'?'super_admin':'librarian';
  $result=$accounts->create(auth()->user(),['user_type'=>$type,'name'=>$d['name'],'email'=>$d['email'],'phone'=>$d['phone']]);
  $result['user']->update(['admin_role_label'=>$d['admin_role_label']]);
  AuditLog::record('admin.created',$result['user'],['role_label'=>$d['admin_role_label']]);
  return back()->with('success','أُضيف المسؤول. كلمة المرور المؤقتة (تظهر مرة واحدة وتُغيَّر عند أول دخول): '.$result['temporary_password'])
    ->with('temporary_password',$result['temporary_password']);
 }
 public function toggle(User $user, AccountService $accounts){ $this->superOnly();
  abort_if($user->id===auth()->id(),422,'لا تعطّل حسابك.');
  if($user->status==='active') $accounts->disable(auth()->user(),$user); else $accounts->enable($user);
  return back()->with('success',$user->fresh()->status==='active'?'فُعّل المسؤول.':'عُطّل المسؤول.');
 }
 public function reset(User $user, AccountService $accounts){ $this->superOnly();
  $temp=$accounts->resetPassword(auth()->user(),$user);
  return back()->with('success','كلمة المرور المؤقتة الجديدة (تظهر مرة واحدة): '.$temp)->with('temporary_password',$temp);
 }
}
