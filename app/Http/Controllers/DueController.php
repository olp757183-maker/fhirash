<?php
namespace App\Http\Controllers;
use App\Models\{Due,User};
use App\Services\DuesService;
use Illuminate\Http\Request;
class DueController extends Controller {
 private function manager(){ abort_unless(auth()->user()->isSuperAdmin()||auth()->user()->user_type==='librarian'||auth()->user()->hasPermission('dues.manage'),403); }
 public function store(Request $request, User $user, DuesService $dues){
  $this->manager();
  $data=$request->validate(['amount'=>['required','integer','min:1'],'reason'=>['required','string','max:500']]);
  $dues->recordManual(auth()->user(),$user,(int)$data['amount'],$data['reason']);
  return back()->with('success','سُجّل المستحق اليدوي.');
 }
 public function settle(Due $due, DuesService $dues){
  $this->manager(); $dues->settle(auth()->user(),$due);
  return back()->with('success','سُوّي المستحق ووثّق.');
 }
 public function reverse(Request $request, Due $due, DuesService $dues){
  $this->manager();
  $data=$request->validate(['reason'=>['required','string','max:500']]);
  $dues->reverse(auth()->user(),$due,$data['reason']);
  return back()->with('success','عُكس المستحق بقيد موثق بسبب ظاهر.');
 }
}
