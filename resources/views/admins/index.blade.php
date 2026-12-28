@extends('layouts.app')@section('title','المسؤولون')@section('content')
<div class="row"><div><h1>المسؤولون</h1>
<p class="sub">حسابات الإدارة وصلاحياتها في المكتبة المركزية — شاشة Super Admin فقط. كلمات المرور لا تُعرض؛ تُولَّد مؤقتة وتظهر مرة واحدة.</p></div>
<div style="flex:0"><button type="button" class="btn" onclick="openInlineModal('addAdminModal')">إضافة مسؤول</button></div></div>
<p><span class="badge b-sky">إجمالي المسؤولين: {{ $admins->count() }} — النشطون: {{ $admins->where('status','active')->count() }}</span></p>
<div class="card tbl-wrap"><table><tr><th>الاسم</th><th>البريد</th><th>الصلاحية</th><th>الحالة</th><th>آخر دخول</th><th>تاريخ الإضافة</th><th>إجراءات</th></tr>
@foreach($admins as $a)<tr><td><strong>{{ $a->name }}</strong></td><td dir="ltr">{{ $a->email }}</td>
<td>{{ $a->admin_role_label ?? $a->typeLabel() }}</td>
<td><span class="badge {{ $a->status==='active'?'b-green':'b-slate' }}">{{ $a->status==='active'?'نشط':'معطّل' }}</span></td>
<td>{{ $a->last_login_at?->format('Y-m-d H:i') ?? 'لم يدخل بعد' }}</td><td>{{ $a->created_at->toDateString() }}</td>
<td><form method="post" action="{{ route('admins.reset',$a) }}" style="display:inline">@csrf
<button class="btn small secondary">إعادة تعيين كلمة المرور</button></form>
<form method="post" action="{{ route('admins.toggle',$a) }}" style="display:inline"
onsubmit="return confirm('{{ $a->status==='active'?'تعطيل':'تفعيل' }} هذا المسؤول؟')">@csrf
<button class="btn small {{ $a->status==='active'?'danger':'green' }}">{{ $a->status==='active'?'تعطيل':'تفعيل' }}</button></form></td></tr>
@endforeach</table></div>
<div id="addAdminModal" class="app-modal-backdrop" onclick="if(event.target===this)closeInlineModal('addAdminModal')">
<div class="app-modal-window" style="max-width:44rem" role="dialog" aria-modal="true">
<div class="app-modal-bar"><span>إضافة مسؤول</span>
<button type="button" class="btn small ghost" style="color:#fff;border-color:rgba(255,255,255,.3)" onclick="closeInlineModal('addAdminModal')">✕ إغلاق</button></div>
<div class="app-modal-body"><div class="card" id="add" style="margin-bottom:0">
<form method="post" action="{{ route('admins.store') }}">@csrf<div class="grid2">
<div><label>الاسم *</label><input name="name" required></div>
<div><label>البريد الإلكتروني *</label><input name="email" type="email" dir="ltr" required></div>
<div><label>رقم الهاتف *</label><input name="phone" dir="ltr" required></div>
<div><label>الصلاحية *</label><select name="admin_role_label">
<option>Super Admin</option><option selected>أمين مكتبة</option><option>أدمن دولي</option><option>حساب المفقودات</option></select></div>
</div><div class="info-box" style="margin-top:1rem">لا تُدخل كلمة مرور هنا: يولّد النظام كلمة مؤقتة تظهر مرة واحدة ويُجبر صاحبها على تغييرها عند أول دخول.</div>
<p style="margin-bottom:0"><button class="btn">إضافة المسؤول</button> <button type="button" class="btn ghost" onclick="closeInlineModal('addAdminModal')">إلغاء</button></p>
</form></div></div></div></div>
<div class="card"><h2>الأدوار المخصصة</h2>
<p class="sub">منشئ الأدوار الكامل في <a href="{{ route('settings.index',['tab'=>'roles']) }}">الإعدادات — منشئ الأدوار</a>
أو <a href="{{ route('roles.index') }}">شاشة الأدوار</a>.</p>
@foreach($roles as $r)<div class="drow"><span>{{ $r->name }} <span class="badge" style="background:#fef9c3;color:#854d0e">دور مخصص</span></span>
<span class="muted">{{ $r->users_count }} حساب — {{ count($r->permissions??[]) }} صلاحية</span></div>@endforeach</div>
@endsection
