<?php
namespace App\Http\Controllers\Auth;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Auth,Hash,RateLimiter};
use Illuminate\Validation\ValidationException;
class LoginController extends Controller {
 public function show(){ return view('auth.login'); }
 public function store(Request $request){
   $data=$request->validate(['email'=>['required','email'],'password'=>['required','string']]);
   $key='login:'.mb_strtolower($data['email']).'|'.$request->ip();
   if(RateLimiter::tooManyAttempts($key,5)) throw ValidationException::withMessages(['email'=>'محاولات كثيرة. حاول بعد دقيقة.']);
   if(!Auth::attempt(['email'=>mb_strtolower(trim($data['email'])),'password'=>$data['password']],$request->boolean('remember'))){
     RateLimiter::hit($key,60);
     $failedUser=\App\Models\User::where('email',mb_strtolower(trim($data['email'])))->first();
     AuditLog::record('auth.login_failed',$failedUser,['email'=>mb_strtolower(trim($data['email']))]);
     throw ValidationException::withMessages(['email'=>'بيانات الدخول غير صحيحة.']);
   }
   $user=Auth::user();
   if(!$user->isActive()){ Auth::logout(); throw ValidationException::withMessages(['email'=>'هذا الحساب معطّل. راجع إدارة المكتبة.']); }
   RateLimiter::clear($key);
   $request->session()->regenerate();
   $user->forceFill(['last_login_at'=>now()])->save();
   AuditLog::record('auth.login',$user);
   $sweep=app(\App\Services\SweepService::class)->sweepAll();
   if($user->canManageMembers() && ($summary=\App\Services\SweepService::summaryText($sweep)))
     session()->flash('sweep_summary',$summary);
   return redirect()->intended($user->must_change_password?route('password.change'):route($user->homeRoute()));
 }
 public function logout(Request $request){
   AuditLog::record('auth.logout',$request->user());
   Auth::logout(); $request->session()->invalidate(); $request->session()->regenerateToken();
   return redirect()->route('login')
     ->header('Cache-Control','no-store, no-cache, must-revalidate, max-age=0, private')
     ->header('Pragma','no-cache')
     ->header('Expires','Sat, 01 Jan 2000 00:00:00 GMT');
 }
 public function showChangePassword(){ return view('auth.change-password'); }
 public function updatePassword(Request $request){
   $data=$request->validate(['current_password'=>['required'],'password'=>['required','string','min:10','confirmed']]);
   $user=$request->user();
   if(!Hash::check($data['current_password'],$user->password)) throw ValidationException::withMessages(['current_password'=>'كلمة المرور الحالية غير صحيحة.']);
   $user->forceFill(['password'=>Hash::make($data['password']),'must_change_password'=>false])->save();
   AuditLog::record('auth.password_changed',$user);
   return redirect()->route(auth()->user()->homeRoute())->with('success','تم تغيير كلمة المرور.');
 }
}
