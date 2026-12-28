<?php
namespace App\Http\Controllers;
use App\Models\{AuditLog,Copy,CustomField,Loan,LoanPolicy,LoanRequest,Role,Setting,Title,User};
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
class AdminController extends Controller {
 private function superOnly(){ abort_unless(auth()->user()->isSuperAdmin(),403); }
 public function dashboard(){
   abort_unless(auth()->user()->hasModule('dashboard'),403);
   $cards=[
    ['label'=>'كتب المكتبة','value'=>Copy::count(),'route'=>'books.index','accent'=>'sky','hint'=>Title::count().' عنوانًا'],
    ['label'=>'الكتب المعارة','value'=>Copy::where('status','loaned')->count(),'route'=>'loans.requests','accent'=>'sky','hint'=>'نسخة معارة حاليًا'],
    ['label'=>'الكتب المتأخرة','value'=>Loan::active()->get()->filter(fn($l)=>$l->isOverdue())->count(),'route'=>'loans.requests','accent'=>'amber','hint'=>'إعارة متأخرة'],
    ['label'=>'الكتب التالفة','value'=>Copy::where('status','damaged')->count(),'route'=>'damage.index','accent'=>'red','hint'=>'نسخة تالفة'],
    ['label'=>'طلبات الاستعارة','value'=>LoanRequest::where('status','pending')->count(),'route'=>'loans.requests','accent'=>'violet','hint'=>'بانتظار الموافقة'],
    ['label'=>'الطلاب المسجلون','value'=>User::where('user_type','student')->where('status','active')->count(),'route'=>'members.index','accent'=>'green','hint'=>'طالب نشط'],
   ];
   $studentPolicy=LoanPolicy::where('holder_key','student')->first();
   if(!$studentPolicy){ LoanPolicy::ensureDefaults(); $studentPolicy=LoanPolicy::where('holder_key','student')->first(); }
   return view('dashboard',['cards'=>$cards,
     'counts'=>User::selectRaw('user_type,count(*) c')->groupBy('user_type')->pluck('c','user_type'),
     'total'=>User::count(),'disabled'=>User::where('status','disabled')->count(),'suspended'=>User::whereNotNull('suspended_at')->count(),
     'studentPolicy'=>$studentPolicy]);
 }
 public function modulePlaceholder(string $module){
   $m=\App\Support\Modules::find($module); abort_if(!$m,404);
   abort_unless(auth()->user()->hasModule($module),403);
   return redirect()->route($m['route']);
 }
 public function roles(){ $this->superOnly(); return view('roles.index',['roles'=>Role::withCount('users')->orderByDesc('level')->get()]); }
 public function storeRole(Request $request){
   $this->superOnly();
   $data=$request->validate(['name'=>['required','string','max:100'],'level'=>['required','integer','min:0','max:99'],
     'permissions'=>['nullable','array'],'permissions.*'=>[Rule::in(array_keys(Role::PERMISSIONS))],
     'policy_template'=>['nullable',Rule::in(['student','doctor','staff'])],
     'max_books'=>['nullable','integer','min:0'],'loan_days'=>['nullable','integer','min:1'],
     'renewals'=>['nullable','integer','min:0'],'grace_days'=>['nullable','integer','min:0'],'daily_fine'=>['nullable','integer','min:0']]);
   // Custom role never above creator (Super Admin=100, cap 99) and never gets roles/settings modules.
   // Zero-module roles are allowed (catalogue + own profile only).
   $baseSlug=Str::slug($data['name']) ?: 'role';
   do { $slug=$baseSlug.'-'.Str::lower(Str::random(4)); } while(Role::withTrashed()->where('slug',$slug)->exists());
   $role=Role::create(['name'=>$data['name'],'slug'=>$slug,'level'=>min($data['level'],auth()->user()->level()-1),'permissions'=>array_values($data['permissions']??[]),'created_by'=>auth()->id()]);
   // HYBRID: template copied + edited at creation, then independent.
   LoanPolicy::ensureDefaults();
   $data['policy_template']=$data['policy_template']??'staff';
   $tpl=LoanPolicy::where('holder_key',$data['policy_template'])->first();
   LoanPolicy::create(['holder_key'=>'role:'.$role->id,'role_id'=>$role->id,'label'=>$role->name,
     'max_books'=>$data['max_books']??$tpl->max_books,'loan_days'=>$data['loan_days']??$tpl->loan_days,
     'renewals'=>$data['renewals']??$tpl->renewals,'grace_days'=>$data['grace_days']??$tpl->grace_days,
     'daily_fine'=>$data['daily_fine']??$tpl->daily_fine,'auto_suspend_dues'=>$tpl->auto_suspend_dues,
     'dues_threshold'=>$tpl->dues_threshold,'auto_suspend_overdue'=>$tpl->auto_suspend_overdue,
     'overdue_days_threshold'=>$tpl->overdue_days_threshold,'manual_due_amounts'=>$tpl->manual_due_amounts]);
   AuditLog::record('role.created',$role,['permissions'=>$role->permissions,'policy_template'=>$data['policy_template']]);
   return back()->with('success','تم إنشاء الدور المخصص.');
 }
 public function customFields(){ $this->superOnly(); return view('custom-fields.index',['fields'=>CustomField::orderBy('user_type')->orderBy('sort_order')->get()]); }
 public function storeCustomField(Request $request){
   $this->superOnly();
   $type=$request->input('user_type');
   $data=$request->validate(['user_type'=>['required',Rule::in(array_keys(User::TYPES))],'label'=>['required','string','max:100'],
     'key'=>['required','string','max:50','regex:/^[a-z][a-z0-9_]*$/',Rule::unique('custom_fields','key')->where('user_type',$type)],
     'type'=>['required',Rule::in(['text','number','date','select','boolean','email'])],'options'=>['nullable','string'],'required'=>['nullable','boolean']]);
   $data['options']=($data['options']??null)?array_values(array_filter(array_map('trim',explode(',', $data['options'])))):null;
   if($data['type']==='select' && !$data['options'])
     return back()->withInput()->withErrors(['options'=>'حقل القائمة يحتاج خيارات مفصولة بفاصلة.']);
   $data['required']=$request->boolean('required');
   $f=CustomField::create($data); AuditLog::record('custom_field.created',$f);
   return back()->with('success','تمت إضافة الحقل المخصص.');
 }
 public function settings(){ $this->superOnly(); return view('settings.index',['institution_name'=>Setting::institutionName(),'timezone'=>Setting::get('timezone','Asia/Aden')]); }
 public function updateSettings(Request $request){
   $this->superOnly();
   $data=$request->validate(['institution_name'=>['required','string','max:255'],'timezone'=>['nullable','timezone']]);
   Setting::set('institution_name',$data['institution_name']); if(!empty($data['timezone'])) Setting::set('timezone',$data['timezone']); AuditLog::record('settings.updated',null,$data);
   return back()->with('success','تم حفظ الإعدادات.');
 }
 public function audit(Request $request){ abort_unless(auth()->user()->hasModule('activity-log'),403);
   $logs=AuditLog::with('actor')
     ->when($request->q,fn($q)=>$q->where(fn($w)=>$w->where('action','like',"%{$request->q}%")
       ->orWhereHas('actor',fn($a)=>$a->where('name','like',"%{$request->q}%"))))
     ->when($request->action,fn($q)=>$q->where('action',$request->action))
     ->when($request->actor_id,fn($q)=>$q->where('actor_id',$request->actor_id))
     ->latest()->paginate(30)->withQueryString();
   return view('audit.index',['logs'=>$logs,
     'actions'=>AuditLog::distinct()->orderBy('action')->pluck('action'),
     'actors'=>User::whereIn('id',AuditLog::distinct()->pluck('actor_id')->filter())->orderBy('name')->get()]);
 }
 public function updateRole(Request $request, Role $role){
   $this->superOnly();
   $data=$request->validate(['name'=>['required','string','max:100'],'level'=>['required','integer','min:0','max:99'],
     'permissions'=>['nullable','array'],'permissions.*'=>[Rule::in(array_keys(Role::PERMISSIONS))]]);
   $role->update(['name'=>$data['name'],'level'=>min($data['level'],auth()->user()->level()-1),
     'permissions'=>array_values($data['permissions']??[])]);
   LoanPolicy::where('holder_key','role:'.$role->id)->update(['label'=>$role->name]);
   AuditLog::record('role.updated',$role,['permissions'=>$role->permissions]);
   return back()->with('success','حُفظت تعديلات الدور المخصص.');
 }
 public function destroyRole(Role $role){
   $this->superOnly();
   if($role->users()->exists()) return back()->withErrors(['role'=>'لا يُحذف دور له حسابات؛ انقل حساباته أولًا.']);
   AuditLog::record('role.deleted',$role,['name'=>$role->name]);
   $role->delete();
   return back()->with('success','حُذف الدور المخصص.');
 }
}
