@php($u=auth()->user())
@foreach(\App\Support\Modules::GROUPS as $g)
@php($visible=collect($g['modules'])->filter(fn($m)=>$u->hasModule($m['id'])))
@php($personal=$g['title']==='الرئيسية'?collect(\App\Support\Modules::PERSONAL)->filter(fn($m,$id)=>$u->hasModule($id)):collect())
@if($visible->isNotEmpty()||$personal->isNotEmpty())<div class="side-group">{{ $g['title'] }}</div>
@foreach($visible as $m)<a class="side-item {{ request()->routeIs($m['route'])?'active':'' }}" href="{{ route($m['route']) }}">{{ $m['name'] }}</a>@endforeach
@foreach($personal as $id=>$m)<a class="side-item {{ request()->routeIs($m['route'])?'active':'' }}" href="{{ route($m['route']) }}">{{ $m['name'] }}</a>@endforeach
@endif
@endforeach
<a class="side-item {{ request()->routeIs('members.show')&&request()->route('user')?->id===$u->id?'active':'' }}" href="{{ route('members.show',$u) }}">ملفي</a>
<a class="side-item {{ request()->routeIs('password.change')?'active':'' }}" href="{{ route('password.change') }}">تغيير كلمة المرور</a>
@if($u->isSuperAdmin())<div class="side-group">إعدادات النظام</div>
<a class="side-item" href="{{ route('settings.index',['tab'=>'policy']) }}">سياسات الإعارة</a>
<a class="side-item" href="{{ route('accounts.index') }}">الحسابات</a>@endif
@if($u->user_type==='librarian')<div class="side-group">مكتب الإعارة</div>
<a class="side-item" href="{{ route('accounts.index') }}">الحسابات</a>
<a class="side-item" href="{{ route('accounts.register_and_lend') }}">سجّل وأَعِر</a>@endif
