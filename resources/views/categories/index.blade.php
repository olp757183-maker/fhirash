@extends('layouts.app')@section('title','الكليات / الأقسام')@section('content')
<div class="row"><div><h1>الكليات / الأقسام — تصنيف ديوي العشري</h1>
<p class="sub">كليات وأقسام المكتبة المركزية بتصنيف ديوي — عدد الكتب في كل كلية / قسم محسوب من الفهرس الحي.</p></div>
@if($staff)<div style="flex:0"><button type="button" class="btn" onclick="openInlineModal('addCategoryModal')">إضافة كلية / قسم</button></div>@endif</div>
<form method="get" class="row" style="max-width:28rem"><div><input name="q" value="{{ request('q') }}" placeholder="بحث باسم الكلية / القسم أو كود ديوي…"></div>
<div style="flex:0"><button class="btn secondary">بحث</button></div></form>
<div class="cats-grid" style="margin-top:1rem">
@forelse($categories as $c)<div class="card">
<div style="font-size:3rem;background:var(--brand50);border-radius:1rem;width:5rem;height:5rem;display:grid;place-items:center">{{ $c->icon }}</div>
<h2>{{ $c->name_ar }}</h2><p class="muted" dir="ltr">{{ $c->name_en }}</p>
<span class="badge" style="background:var(--brand800);color:var(--acc400)">{{ $c->dewey }}</span>
<p style="min-height:2.5rem">{{ $c->description }}</p><hr>
<p><strong>{{ $c->copies_count }} نسخة</strong> <span class="muted">({{ $c->titles_count }} عنوانًا)</span></p>
@if($staff)<details><summary class="btn small secondary">تعديل</summary>
<form method="post" action="{{ route('categories.update',$c) }}">@csrf
<label>الاسم بالعربية *</label><input name="name_ar" required value="{{ $c->name_ar }}">
<label>الاسم بالإنجليزية</label><input name="name_en" dir="ltr" value="{{ $c->name_en }}">
<label>كود ديوي</label><input name="dewey" dir="ltr" value="{{ $c->dewey }}">
<label>أيقونة الكلية / القسم</label><input name="icon" maxlength="4" value="{{ $c->icon }}">
<label>وصف الكلية / القسم</label><textarea name="description" rows="3">{{ $c->description }}</textarea>
<p><button class="btn small">حفظ التعديلات</button></p></form>
<form method="post" action="{{ route('categories.destroy',$c) }}" onsubmit="return confirm('حذف الكلية / القسم؟ الكتب المرتبطة لا تُحذف وتحتاج إعادة تصنيف.')">@csrf @method('DELETE')
<button class="btn small danger">حذف الكلية / القسم</button></form></details>@endif
</div>@empty<div class="card">لا كليات / أقسام مطابقة.</div>@endforelse
</div>
@if($staff)<div id="addCategoryModal" class="app-modal-backdrop" onclick="if(event.target===this)closeInlineModal('addCategoryModal')">
<div class="app-modal-window" style="max-width:44rem" role="dialog" aria-modal="true">
<div class="app-modal-bar"><span>إضافة كلية / قسم</span>
<button type="button" class="btn small ghost" style="color:#fff;border-color:rgba(255,255,255,.3)" onclick="closeInlineModal('addCategoryModal')">✕ إغلاق</button></div>
<div class="app-modal-body"><div class="card" style="margin-bottom:0">
<form method="post" action="{{ route('categories.store') }}">@csrf<div class="grid2">
<div><label>الاسم بالعربية *</label><input name="name_ar" required></div>
<div><label>الاسم بالإنجليزية</label><input name="name_en" dir="ltr"></div>
<div><label>كود ديوي</label><input name="dewey" dir="ltr" placeholder="مثال: 999"></div>
<div><label>أيقونة الكلية / القسم</label><input name="icon" maxlength="4" value="📚"></div>
<div style="grid-column:1/-1"><label>وصف الكلية / القسم</label><textarea name="description" rows="3"></textarea></div></div>
<p class="muted">سيُحفظ في الكليات / الأقسام بالمكتبة المركزية.</p>
<p style="margin-bottom:0"><button class="btn">إضافة كلية / قسم</button> <button type="button" class="btn ghost" onclick="closeInlineModal('addCategoryModal')">إلغاء</button></p>
</form></div></div></div></div>@endif
@endsection
