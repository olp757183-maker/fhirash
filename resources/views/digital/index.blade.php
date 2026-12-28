@extends('layouts.app')@section('title','المكتبة الإلكترونية')@section('content')
<h1>المكتبة الإلكترونية</h1>
<p class="sub">كتب PDF بأقسام موضوعية، قراءة داخل الموقع أو تنزيل بحسب وضع الوصول لكل كتاب.</p>
<div><a class="chip {{ $tab==='public'?'active':'' }}" href="{{ route('digital.index') }}">المكتبة العامة</a>
<a class="chip {{ $tab==='all'?'active':'' }}" href="{{ route('digital.index',['tab'=>'all']) }}">عرض الكل</a></div>
@if($tab==='public')
<div class="row"><form method="get" class="row"><div><input name="q" value="{{ request('q') }}" placeholder="بحث بعنوان الكتاب أو المؤلف…"></div>
<div style="flex:0"><button class="btn secondary">بحث</button></div></form>
@if($staff)<div style="flex:0"><button type="button" class="btn" onclick="openInlineModal('uploadEbookModal')">رفع كتاب PDF</button></div>@endif
@if(auth()->user()->isSuperAdmin())<div style="flex:0"><a class="btn ghost" href="{{ route('digital.customize') }}" data-modal>تخصيص المكتبة العامة</a></div>@endif</div>
<div><a class="chip {{ !request('section_id')?'active':'' }}" href="{{ route('digital.index') }}">كل الأقسام</a>
@foreach($sections as $s)<a class="chip {{ request('section_id')==$s->id?'active':'' }}"
href="{{ route('digital.index',['section_id'=>$s->id]) }}">{{ $s->name }}@if($s->hidden) (مخفي)@endif</a>@endforeach</div>
<div class="cats-grid" style="margin-top:1rem">
@forelse($ebooks as $e)<div class="card">
<span class="cover" style="width:2.75rem;height:3.5rem">PDF</span>
<h2>{{ $e->title }}</h2><p class="muted">{{ $e->author }}@if($e->pages) — {{ $e->pages }} صفحة @endif</p>
<p><span class="badge b-sky">{{ $e->section?->name }}</span>
<span class="badge {{ ['both'=>'b-green','read'=>'b-amber','download'=>'b-violet'][$e->access_mode] }}">{{ \App\Models\Ebook::ACCESS[$e->access_mode] }}</span>
@if($e->section?->hidden)<span class="badge b-red">قسم مخفي</span>@endif</p>
<p class="muted">أضافه: {{ $e->adder?->name ?? 'إدارة المكتبة' }}</p>
<p>@if($e->canRead())<a class="btn small" href="{{ route('digital.read',$e) }}">قراءة</a>@endif
@if($e->canDownload())<a class="btn small secondary" href="{{ route('digital.download',$e) }}">تنزيل PDF</a>@endif
@if($staff)<form method="post" action="{{ route('digital.destroy',$e) }}" style="display:inline" onsubmit="return confirm('حذف الكتاب الإلكتروني؟')">@csrf @method('DELETE')
<button class="btn small danger">حذف</button></form>@endif</p></div>
@empty<div class="card">لا كتب إلكترونية مطابقة.</div>@endforelse</div>
@if($staff)<div id="uploadEbookModal" class="app-modal-backdrop" onclick="if(event.target===this)closeInlineModal('uploadEbookModal')">
<div class="app-modal-window" style="max-width:44rem" role="dialog" aria-modal="true">
<div class="app-modal-bar"><span>رفع كتاب PDF</span>
<button type="button" class="btn small ghost" style="color:#fff;border-color:rgba(255,255,255,.3)" onclick="closeInlineModal('uploadEbookModal')">✕ إغلاق</button></div>
<div class="app-modal-body"><div class="card" id="upload" style="margin-bottom:0">
<form method="post" action="{{ route('digital.store') }}" enctype="multipart/form-data">@csrf<div class="grid2">
<div><label>عنوان الكتاب *</label><input name="title" required></div>
<div><label>المؤلف *</label><input name="author" required></div>
<div><label>القسم الموضوعي</label><select name="section_id"><option value="">— بلا قسم —</option>
@foreach($allSections as $s)<option value="{{ $s->id }}">{{ $s->name }}@if($s->hidden) (مخفي)@endif</option>@endforeach</select></div>
<div><label>وضع الوصول</label><select name="access_mode">
@foreach(\App\Models\Ebook::ACCESS as $k=>$v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></div>
<div><label>عدد الصفحات</label><input type="number" name="pages" min="1"></div>
<div><label>ملف PDF *</label><input type="file" name="file" accept=".pdf,application/pdf" required></div></div>
<p style="margin-bottom:0"><button class="btn">رفع الكتاب</button> <button type="button" class="btn ghost" onclick="closeInlineModal('uploadEbookModal')">إلغاء</button></p>
</form></div></div></div></div>@endif
@else
<form method="get" class="row"><input type="hidden" name="tab" value="all">
<div><input name="q" value="{{ request('q') }}" placeholder="بحث موحّد: كتب PDF + الفهرس الورقي…"></div>
<div style="flex:0"><button class="btn secondary">بحث</button></div></form>
@if(!request('q'))<div class="card">اكتب كلمة للبحث الموحّد في المكتبة الإلكترونية والفهرس الورقي معًا.</div>
@else
<div class="card"><h2>من المكتبة العامة ({{ $ebooks->count() }})</h2>
@forelse($ebooks as $e)<div class="drow"><span><span class="badge b-violet">PDF</span> <strong>{{ $e->title }}</strong>
<span class="muted">{{ $e->author }} — {{ $e->section?->name }}</span></span>
<span>@if($e->canRead())<a class="btn small" href="{{ route('digital.read',$e) }}">قراءة</a>@endif
@if($e->canDownload())<a class="btn small secondary" href="{{ route('digital.download',$e) }}">تنزيل PDF</a>@endif</span></div>
@empty<p class="muted">لا نتائج إلكترونية.</p>@endforelse</div>
<div class="card"><h2>من الفهرس الورقي ({{ $paper->count() }})</h2>
@forelse($paper as $t)<div class="drow"><span><span class="badge">ورقي</span> <strong>{{ $t->title }}</strong>
<span class="muted">{{ $t->author }} — متاح {{ $t->available_count }}/{{ $t->copies_count }}</span></span>
<span class="badge b-green">{{ $t->statusLabel() }}</span></div>
@empty<p class="muted">لا نتائج ورقية.</p>@endforelse</div>
@endif
@endif
@endsection
