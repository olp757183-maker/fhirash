<?php
namespace App\Http\Controllers;
use App\Models\{Copy,CustomField,Role,Title,User};
use App\Services\AccountService;
use App\Support\{Digits,Search};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\{Rule,ValidationException};
class AccountController extends Controller {
 public function __construct(private AccountService $accounts){}
 public function index(Request $request){
   $this->authorize('viewAny',User::class);
   $canSee=auth()->user()->canSeeContact();
   $term=trim((string)$request->q);
   $users=User::with(['role','creator'])
     ->when($term!=='',fn($q)=>$q->where(function($w) use($term,$canSee){
       Search::whereLike($w,'name',$term);
       Search::orWhereLike($w,'academic_number',$term);
       if($canSee){
         Search::orWhereLike($w,'email',$term);
         Search::orWhereLike($w,'phone',$term);
       }
     }))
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
     'roles'=>Role::orderBy('id')->get(),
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
   if($request->boolean('register_and_lend')){
     abort_unless(auth()->user()->hasPermission('accounts.register_and_lend')||auth()->user()->isSuperAdmin(),403);
     if(trim((string)($data['lend_barcode']??''))===''){
       return back()->withInput()->withErrors(['lend_barcode'=>'أدخل باركود النسخة المراد تسليمها لإتمام «سجّل وأَعِر».']);
     }
   }
   if(!$request->boolean('duplicate_confirmed')){
     $dup=$this->accounts->findPossibleDuplicate($data['name'],$data['phone']??null);
     if($dup) return back()->withInput()->with('duplicate_warning',"يوجد حساب مشابه: {$dup->name} ({$dup->email}) بنفس رقم الهاتف. إن كان شخصًا مختلفًا فعّل تأكيد الإنشاء رغم التشابه.");
   }
   if($request->boolean('register_and_lend')){
     try {
       [$result,$loan]=DB::transaction(function() use($data){
         $res=$this->accounts->create(auth()->user(),$data);
         $bc=Digits::normalize($data['lend_barcode']); $low=mb_strtolower($bc);
         $copy=Copy::whereRaw('LOWER(barcode) = ?',[$low])->first()
           ?? Title::whereRaw('LOWER(barcode) = ? OR LOWER(code) = ?',[$low,$low])->first()?->availableCopies()->first();
         if(!$copy){
           throw ValidationException::withMessages(['lend_barcode'=>'لم تُوجد نسخة متاحة بالباركود المدخل، فلم يُنشأ الحساب ولم تتم الإعارة.']);
         }
         $l=app(\App\Services\LoanService::class)->directLend($res['user'],$copy);
         return [$res,$l];
       });
     } catch(ValidationException $e){
       return back()->withInput()->withErrors($e->errors());
     }
     $msg='تم إنشاء الحساب وتسليم الكتاب فورًا (سجّل وأَعِر). التيكيت: '.$loan->ticket_number
       .' — كلمة المرور المؤقتة (تظهر مرة واحدة): '.$result['temporary_password'];
     return redirect()->route('accounts.index')->with('success',$msg)->with('temporary_password',$result['temporary_password']);
   }
   $result=$this->accounts->create(auth()->user(),$data);
   $msg='تم إنشاء الحساب. كلمة المرور المؤقتة (تظهر مرة واحدة): '.$result['temporary_password'];
   return redirect()->route('accounts.index')->with('success',$msg)->with('temporary_password',$result['temporary_password']);
 }
 private function validateAccount(Request $request): array {
   if($request->filled('email')) $request->merge(['email'=>mb_strtolower(trim((string)$request->input('email')))]);
   $type=$request->input('user_type');
   $rules=[
     'user_type'=>['required',Rule::in(array_keys(User::TYPES))],
     'name'=>['required','string','max:255'],
     'email'=>['required','email','max:255','unique:users,email',function($attr,$val,$fail){
       if(User::withTrashed()->whereRaw('LOWER(email) = ?',[mb_strtolower(trim((string)$val))])->exists())
         $fail('البريد الإلكتروني مسجّل بالفعل.');
     }],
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
