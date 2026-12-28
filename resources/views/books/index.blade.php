@extends('layouts.app')@section('title','الكتب')@section('content')
<div class="row"><div><h1>الكتب</h1><p class="sub">فهرس المكتبة المركزية — {{ $titles->total() }} عنوانًا ظاهرًا
@unless($staff) — وضع العرض فقط لدورك الحالي@endunless</p></div>
@if($staff)<div style="flex:0;display:flex;gap:.5rem;white-space:nowrap">@if(auth()->user()->isSuperAdmin())<a class="btn ghost" href="{{ route('books.fields') }}" data-modal>حقول مخصصة ({{ $fields->count() }})</a>@endif
<a class="btn" href="{{ route('books.create') }}" data-modal>إضافة كتاب</a></div>@endif</div>
<form method="get" class="card row">
<div><label>بحث</label><input name="q" value="{{ request('q') }}" placeholder="بحث بأي حقل (العنوان، المؤلف، الناشر، ISBN، الكود، أو الحقول المخصصة)…"></div>
<div><label>الكلية / القسم</label><select name="category_id"><option value="">كل الكليات / الأقسام</option>
@foreach($categories as $c)<option value="{{ $c->id }}" @selected(request('category_id')==$c->id)>{{ $c->icon }} {{ $c->name_ar }}</option>@endforeach</select></div>
<div><label>الحالة</label><select name="status"><option value="">الكل</option>
@foreach(\App\Models\Title::STATUSES as $k=>$v)<option value="{{ $k }}" @selected(request('status')===$k)>{{ $v }}</option>@endforeach</select></div>
<div style="flex:0"><button class="btn secondary">بحث</button> <a class="btn ghost" href="{{ route('books.index') }}">مسح الفلاتر</a></div>
</form>
<div id="selbar" class="card" style="display:none;background:var(--brand800);color:#fff">
  <div style="display:flex;align-items:center;justify-content:space-between;gap:.75rem;flex-wrap:wrap">
    <span>تم تحديد <span id="selcount">0</span> كتابًا</span>
    <span style="display:inline-flex;gap:.5rem;flex-wrap:wrap">
      <button type="button" class="btn small acc" onclick="printSelectedLabels()">طباعة ملصقات المحدّد</button>
      <button type="button" class="btn small secondary" style="color:#fff;border-color:rgba(255,255,255,.4)" onclick="exportSelectedBooks()">تصدير المحدّد (CSV)</button>
      @if($staff)<button type="button" class="btn small danger" onclick="deleteSelectedBooks()">حذف المحدّد</button>@endif
      <button type="button" class="btn small ghost" style="color:#fff" onclick="clearSel()">إلغاء التحديد</button>
    </span>
  </div>
</div>
<div class="card tbl-wrap"><table style="min-width:860px"><tr><th><input type="checkbox" style="width:auto" onchange="toggleAll(this)"></th>
<th></th><th>العنوان</th><th>الكلية / القسم</th><th>الكود</th><th>النسخ</th><th>الحالة</th>
@foreach($fields as $f)<th style="color:var(--acc600)">{{ $f->label }}</th>@endforeach<th>تاريخ الإضافة</th><th>إجراءات</th></tr>
@forelse($titles as $t)<tr>
<td><input type="checkbox" class="sel" value="{{ $t->id }}" style="width:auto" onchange="updSel()"></td>
<td>@if($t->cover_image)<img src="{{ route('books.cover',$t) }}" alt="{{ $t->title }}" class="cover" style="object-fit:cover">@else<span class="cover">{{ mb_substr($t->title,0,2) }}</span>@endif</td>
<td style="white-space:normal"><a href="{{ route('books.show',$t) }}"><strong>{{ $t->title }}</strong></a>
<br><span class="muted">{{ $t->author }}</span>@if($t->internal_only) <span class="badge b-amber">داخلي فقط</span>@endif</td>
<td>{{ $t->category?->name_ar ?? '—' }}</td><td class="mono" dir="ltr">{{ $t->code }}</td>
<td>{{ $t->available_count }}/{{ $t->copies_count }}</td>
<td>@php($sl=$t->statusLabel())<span class="badge {{ ['متاح'=>'b-green','معار'=>'b-sky','محجوز'=>'b-violet','تالف'=>'b-red','مفقود'=>'b-slate'][$sl]??'' }}">{{ $sl }}</span></td>
@foreach($fields as $f)<td>{{ $t->custom_map[$f->id]??'—' }}</td>@endforeach
<td>{{ $t->created_at->toDateString() }}</td>
<td><div style="display:inline-flex;gap:.3rem;align-items:center">
<a class="btn small ghost" href="{{ route('books.show',$t) }}" data-modal title="عرض" aria-label="عرض" style="padding:.35rem .45rem;line-height:0">
<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg></a>
<a class="btn small ghost" href="{{ route('books.card',$t) }}" data-modal title="طباعة" aria-label="طباعة" style="padding:.35rem .45rem;line-height:0">
<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 6 2 18 2 18 9"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/></svg></a>
@if($staff)<a class="btn small secondary" href="{{ route('books.edit',$t) }}" data-modal title="تعديل" aria-label="تعديل" style="padding:.35rem .45rem;line-height:0">
<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/></svg></a>
<form method="post" action="{{ route('books.destroy',$t) }}" style="display:inline" onsubmit="return confirm('حذف كتاب «{{ $t->title }}» حذفًا ناعمًا؟')">@csrf @method('DELETE')
<button class="btn small danger" title="حذف" aria-label="حذف" style="padding:.35rem .45rem;line-height:0">
<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/></svg></button></form>@endif
</div></td></tr>
@empty<tr><td colspan="12">لا كتب مطابقة. <a href="{{ route('books.index') }}">مسح الفلاتر</a></td></tr>@endforelse
</table>{{ $titles->links() }}</div>
<script>
function updSel(){let n=document.querySelectorAll('.sel:checked').length;document.getElementById('selcount').textContent=n;
document.getElementById('selbar').style.display=n?'block':'none';}
function toggleAll(c){document.querySelectorAll('.sel').forEach(x=>x.checked=c.checked);updSel();}
function clearSel(){document.querySelectorAll('.sel').forEach(x=>x.checked=false);updSel();}
function printSelectedLabels(){
  const ids=[...document.querySelectorAll('.sel:checked')].map(x=>x.value);
  if(!ids.length) return;
  openAppModal('{{ route('books.labels') }}?ids='+encodeURIComponent(ids.join(',')),'طباعة ملصقات النسخ');
}
function exportSelectedBooks(){
  const ids=[...document.querySelectorAll('.sel:checked')].map(x=>x.value);
  if(!ids.length) return;
  window.location.href='{{ route('books.export') }}?ids='+encodeURIComponent(ids.join(','));
}
function deleteSelectedBooks(){
  const ids=[...document.querySelectorAll('.sel:checked')].map(x=>x.value);
  if(!ids.length) return;
  openAppModal('{{ route('books.bulk_delete.confirm') }}?ids='+encodeURIComponent(ids.join(',')),'تأكيد الحذف الجماعي للكتب');
}
</script>
@endsection
