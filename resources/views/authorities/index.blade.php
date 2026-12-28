@extends('layouts.app')@section('title','قوائم الاستناد')@section('content')
<div class="row"><div><h1>قوائم الاستناد</h1>
<p class="sub">قوائم استناد المؤلفين والناشرين والموضوعات. <span class="badge b-amber">إضافة صغيرة: النموذج عرضها «قيد البناء» فقط، فبُنيت هنا قوائم وظيفية بسيطة.</span></p></div>
@if($staff)<div style="flex:0"><button type="button" class="btn" onclick="openInlineModal('addAuthorityModal')">إضافة سجل استناد</button></div>@endif</div>
<div><a class="chip {{ !request('type')?'active':'' }}" href="{{ route('authorities.index') }}">الكل</a>
@foreach(\App\Models\Authority::TYPES as $k=>$v)<a class="chip {{ request('type')===$k?'active':'' }}" href="{{ route('authorities.index',['type'=>$k]) }}">{{ $v }}</a>@endforeach</div>
<form method="get" class="row"><div><input name="q" value="{{ request('q') }}" placeholder="بحث بالاسم…"></div>
<div style="flex:0"><button class="btn secondary">بحث</button></div></form>
<div class="card tbl-wrap"><table><tr><th>النوع</th><th>الاسم</th><th>بالإنجليزية</th><th>عناوين مرتبطة</th><th>الحالة</th><th>ملاحظات</th>@if($staff)<th>إجراءات</th>@endif</tr>
@forelse($items as $a)<tr><td>{{ \App\Models\Authority::TYPES[$a->type] }}</td><td><strong>{{ $a->name }}</strong></td>
<td dir="ltr">{{ $a->name_en }}</td><td>{{ $a->titles_count }}</td>
<td><span class="badge {{ $a->status==='approved'?'b-green':'b-amber' }}">{{ $a->status==='approved'?'معتمد':'قيد المراجعة' }}</span></td>
<td style="white-space:normal">{{ $a->notes }}</td>
@if($staff)<td><details><summary class="btn small secondary">تعديل</summary>
<form method="post" action="{{ route('authorities.update',$a) }}">@csrf
<label>الاسم</label><input name="name" required value="{{ $a->name }}">
<label>بالإنجليزية</label><input name="name_en" dir="ltr" value="{{ $a->name_en }}">
<label>الحالة</label><select name="status"><option value="approved" @selected($a->status==='approved')>معتمد</option>
<option value="pending" @selected($a->status==='pending')>قيد المراجعة</option></select>
<label>ملاحظات</label><textarea name="notes">{{ $a->notes }}</textarea>
<button class="btn small">حفظ</button></form>
<form method="post" action="{{ route('authorities.destroy',$a) }}" onsubmit="return confirm('حذف سجل الاستناد؟')">@csrf @method('DELETE')
<button class="btn small danger">حذف</button></form></details></td>@endif</tr>
@empty<tr><td colspan="7">لا سجلات استناد.</td></tr>@endforelse</table>{{ $items->links() }}</div>
@if($staff)<div id="addAuthorityModal" class="app-modal-backdrop" onclick="if(event.target===this)closeInlineModal('addAuthorityModal')">
<div class="app-modal-window" style="max-width:44rem" role="dialog" aria-modal="true">
<div class="app-modal-bar"><span>إضافة سجل استناد</span>
<button type="button" class="btn small ghost" style="color:#fff;border-color:rgba(255,255,255,.3)" onclick="closeInlineModal('addAuthorityModal')">✕ إغلاق</button></div>
<div class="app-modal-body"><div class="card" style="margin-bottom:0">
<form method="post" action="{{ route('authorities.store') }}">@csrf<div class="grid2">
<div><label>النوع</label><select name="type">@foreach(\App\Models\Authority::TYPES as $k=>$v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></div>
<div><label>الاسم *</label><input name="name" required></div>
<div><label>الاسم بالإنجليزية</label><input name="name_en" dir="ltr"></div>
<div><label>ملاحظات</label><input name="notes"></div></div>
<p style="margin-bottom:0"><button class="btn">إضافة</button> <button type="button" class="btn ghost" onclick="closeInlineModal('addAuthorityModal')">إلغاء</button></p>
</form></div></div></div></div>@endif
@endsection
