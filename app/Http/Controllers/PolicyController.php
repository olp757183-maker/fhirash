<?php
namespace App\Http\Controllers;
use App\Models\{AuditLog,LoanPolicy};
use App\Services\SweepService;
use Illuminate\Http\Request;
class PolicyController extends Controller {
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
  $rawAmounts=$data['manual_due_amounts']??null;
  $data['manual_due_amounts']=$rawAmounts
    ? array_values(array_filter(array_map(fn($v)=>(int)trim($v),explode(',',(string)$rawAmounts)),fn($v)=>$v>0)) : [];
  $before=$policy->only(array_keys($data));
  $policy->update($data); // non-retroactive: existing loans keep copied terms
  AuditLog::record('policy.updated',$policy,['holder'=>$policy->holder_key,'before'=>$before,'after'=>$data]);
  $summary=SweepService::summaryText($sweep->sweepAll());
  return back()->with('success','حُفظت سياسة '.$policy->label.' (تطبق على الإعارات الجديدة فقط).'
    .($summary?' '.$summary:''));
 }
}
