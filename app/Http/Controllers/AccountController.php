<?php
namespace App\Http\Controllers;
use App\Models\{CustomField,Role,User};
use App\Services\AccountService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
class AccountController extends Controller {
 public function __construct(private AccountService $accounts){}
 public function index(Request $request){
   $this->authorize('viewAny',User::class);
   $users=User::with(['role','creator'])
     ->when($request->q,fn($q)=>$q->where(fn($w)=>$w->where('name','like',"%{$request->q}%")->orWhere('email','like',"%{$request->q}%")->orWhere('phone','like',"%{$request->q}%")->orWhere('academic_number','like',"%{$request->q}%")))
     ->when($request->user_type,fn($q)=>$q->where('user_type',$request->user_type))
     ->latest()->paginate(20)->withQueryString();
   return view('accounts.index',compact('users'));
 }
 public function create(Request $request){
   $this->authorize('create',User::class);
   $type=$request->get('user_type', 'student');
   abort_unless(array_key_exists($type,User::TYPES) && auth()->user()->canCreateType($type),403);
   return view('accounts.create',[
     'type'=>$type,'types'=>$this->allowedTypes(),
     'roles'=>Role::orderBy('level','desc')->get(),
     'customFields'=>CustomField::where('user_type',$type)->where('active',true)->orderBy('sort_order')->get(),
     'registerAndLend'=>false,
   ]);
 }
 public function registerAndLend(Request $request){
   abort_unless(auth()->user()->hasPermission('accounts.register_and_lend')||auth()->user()->isSuperAdmin(),403);
   $type=in_array($request->get('user_type'),['student','doctor'],true)?$request->get('user_type'):'student';
   return view('accounts.create',[
     'type'=>$type,'types'=>['student'=>'طالب','doctor'=>'دكتور'],'roles'=>collect(),
     'customFields'=>CustomField::where('user_type',$type)->where('active',true)->orderBy('sort_order')->get(),
     'registerAndLend'=>true,
   ]);
 }
 private function allowedTypes(): array {
   return auth()->user()->isSuperAdmin() ? User::TYPES : ['student'=>'طالب','doctor'=>'دكتور'];
 }
 public function store(Request $request){
   $this->authorize('create',User::class);
   $data=$this->validateAccount($request);
   if(!$request->boolean('duplicate_confirmed')){
     $dup=$this->accounts->findPossibleDuplicate($data['name'],$data['phone']??null);
     if($dup) return back()->withInput()->with('duplicate_warning',"يوجد حساب مشابه: {$dup->name} ({$dup->email}) بنفس رقم الهاتف. إن كان شخصًا مختلفًا فعّل تأكيد الإنشاء رغم التشابه.");
   }
   $result=$this->accounts->create(auth()->user(),$data);
   $msg='تم إنشاء الحساب. كلمة المرور المؤقتة (تظهر مرة واحدة): '.$result['temporary_password'];
   if($request->boolean('register_and_lend') && $request->filled('lend_barcode')){
     $bc=\App\Support\Digits::normalize($request->lend_barcode); $low=mb_strtolower($bc);
     $copy=\App\Models\Copy::whereRaw('LOWER(barcode) = ?',[$low])->first()
       ?? \App\Models\Title::whereRaw('LOWER(barcode) = ? OR LOWER(code) = ?',[$low,$low])
            ->first()?->availableCopies()->first();
     if(!$copy) $msg.=' — لكن لم تُوجد نسخة متاحة بالباركود المدخل، فلم تتم الإعارة.';
     else { try{ $loan=app(\App\Services\LoanService::class)->directLend($result['user'],$copy);
       $msg.=' — وسُلّم الكتاب فورًا (سجّل وأَعِر). التيكيت: '.$loan->ticket_number;
     }catch(\Illuminate\Validation\ValidationException $e){ $msg.=' — لكن تعذّرت الإعارة: '.collect($e->errors())->flatten()->implode(' '); } }
   }
   return redirect()->route('accounts.index')->with('success',$msg)->with('temporary_password',$result['temporary_password']);
 }
 private function validateAccount(Request $request): array {
   if($request->filled('email')) $request->merge(['email'=>mb_strtolower(trim((string)$request->input('email')))]);
   $type=$request->input('user_type');
   $rules=[
     'user_type'=>['required',Rule::in(array_keys(User::TYPES))],
     'name'=>['required','string','max:255'],
     'email'=>['required','email','max:255','unique:users,email'],
     'phone'=>['required','string','max:30'],
     'department'=>['nullable','string','max:255'],
     'specialization'=>['nullable','string','max:255'],
     'academic_number'=>[Rule::requiredIf($type==='student'),'nullable','string','max:50','unique:users,academic_number'],
     'role_id'=>[Rule::requiredIf($type==='custom'),'nullable','exists:roles,id'],
     'custom'=>['nullable','array'],'subjects'=>['nullable','string','max:1000'],'lend_barcode'=>['nullable','string','max:60'],
   ];
   foreach(CustomField::where('user_type',$type)->where('active',true)->get() as $f){
     $r=[$f->required?'required':'nullable'];
     $r[]=match($f->type){'number'=>'numeric','date'=>'date','boolean'=>'boolean','email'=>'email',default=>'string'};
     if($f->type==='select' && $f->options) $r[]=Rule::in($f->options);
     $rules['custom.'.$f->key]=$r;
   }
   return $request->validate($rules,[],['academic_number'=>'الرقم الأكاديمي','email'=>'البريد الإلكتروني']);
 }
 public function show(User $user){ $this->authorize('view',$user); $user->load(['role','creator','customFieldValues.field','loans']); return view('accounts.show',compact('user')); }
 public function disable(User $user){ $this->authorize('disable',$user); $this->accounts->disable(auth()->user(),$user); return back()->with('success','تم تعطيل الحساب.'); }
 public function enable(User $user){ $this->authorize('disable',$user); $this->accounts->enable($user); return back()->with('success','تم تفعيل الحساب.'); }
 public function resetPassword(User $user){ $this->authorize('resetPassword',$user); $temp=$this->accounts->resetPassword(auth()->user(),$user);
   return back()->with('success','كلمة المرور المؤقتة الجديدة (تظهر مرة واحدة): '.$temp)->with('temporary_password',$temp); }
 public function destroy(User $user){ $this->authorize('delete',$user); $this->accounts->deleteNeverUsed($user); return redirect()->route('accounts.index')->with('success','تم حذف الحساب غير المستخدم.'); }
}
