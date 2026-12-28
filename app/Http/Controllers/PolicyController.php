<?php
namespace App\Http\Controllers;
use App\Models\{AuditLog,LoanPolicy,Role};
use App\Services\SweepService;
use Illuminate\Http\Request;
class PolicyController extends Controller {
 public function index(){
  abort_unless(auth()->user()->isSuperAdmin(),403);
  LoanPolicy::ensureDefaults();
  foreach(Role::all() as $r) LoanPolicy::firstOrCreate(['holder_key'=>'role:'.$r->id],
    ['role_id'=>$r->id,'label'=>$r->name]+collect(LoanPolicy::defaults()['staff'])->except('label')->all()
    +['auto_suspend_dues'=>true,'auto_suspend_overdue'=>true,'manual_due_amounts'=>[500,1000,2000,5000]]);
  return view('policies.index',['policies'=>LoanPolicy::orderBy('id')->get(),
    'breakdown'=>SweepService::suspendedBreakdown()]);
 }
 public function update(Request $request, LoanPolicy $policy, SweepService $sweep){
  abort_unless(auth()->user()->isSuperAdmin(),403);
  $data=$request->validate([
   'max_books'=>['required','integer','min:0','max:100'],'loan_days'=>['required','integer','min:1','max:365'],
   'renewals'=>['required','integer','min:0','max:20'],'grace_days'=>['required','integer','min:0','max:60'],
   'daily_fine'=>['required','integer','min:0'],'dues_threshold'=>['nullable','integer','min:0'],
   'overdue_days_threshold'=>['nullable','integer','min:0'],
   'manual_due_amounts'=>['nullable','string']]);
  $data['auto_suspend_dues']=$request->boolean('auto_suspend_dues');
  $data['auto_suspend_overdue']=$request->boolean('auto_suspend_overdue');
  $data['manual_due_amounts']=$data['manual_due_amounts']
    ? array_values(array_filter(array_map(fn($v)=>(int)trim($v),explode(',',$data['manual_due_amounts'])),fn($v)=>$v>0)) : [];
  $before=$policy->only(array_keys($data));
  $policy->update($data); // non-retroactive: existing loans keep copied terms
  AuditLog::record('policy.updated',$policy,['holder'=>$policy->holder_key,'before'=>$before,'after'=>$data]);
  $summary=SweepService::summaryText($sweep->sweepAll());
  return back()->with('success','حُفظت سياسة '.$policy->label.' (تطبق على الإعارات الجديدة فقط).'
    .($summary?' '.$summary:''));
 }
}
