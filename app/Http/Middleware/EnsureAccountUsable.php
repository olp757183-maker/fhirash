<?php
namespace App\Http\Middleware;
use Closure; use Illuminate\Http\Request; use Illuminate\Support\Facades\Auth;
class EnsureAccountUsable {
 public function handle(Request $request, Closure $next){
   $u=$request->user();
   if($u && !$u->isActive()){ Auth::logout(); $request->session()->invalidate(); $request->session()->regenerateToken();
     return redirect()->route('login')->withErrors(['email'=>'هذا الحساب معطّل. راجع إدارة المكتبة.']); }
   if($u && $u->must_change_password && !$request->routeIs('password.change','password.update','logout'))
     return redirect()->route('password.change');
   return $next($request);
 }
}
