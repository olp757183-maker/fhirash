@extends('layouts.app')@section('title',$title?'تعديل كتاب':'إضافة كتاب')@section('content')
@php($backUrl = url()->previous() && url()->previous() !== url()->current() ? url()->previous() : route('books.index'))
<div class="card" style="max-width:52rem;margin:auto;width:100%">
<div class="row" style="align-items:center;margin-bottom:.75rem">
  <div><h1 style="margin:0">{{ $title?'تعديل كتاب':'إضافة كتاب جديد (يدوي)' }}</h1></div>
  <div style="flex:0;white-space:nowrap"><a class="btn ghost" href="{{ $backUrl }}">→ رجوع</a></div>
</div>
<div class="info-box">النموذج اليدوي هو المفعّل؛ تُشتق باركودات النسخ من الباركود الأساسي للعنوان.</div>
<form method="post" action="{{ $title?route('books.update',$title):route('books.store') }}" enctype="multipart/form-data">@csrf
<div class="grid2">
<div><label>العنوان بالعربية *</label><input name="title" required value="{{ old('title',$title?->title) }}"></div>
<div><label>العنوان بالإنجليزية</label><input name="title_en" dir="ltr" value="{{ old('title_en',$title?->title_en) }}"></div>
<div><label>المؤلف بالعربية *</label><input name="author" required value="{{ old('author',$title?->author) }}"></div>
<div><label>المؤلف بالإنجليزية</label><input name="author_en" dir="ltr" value="{{ old('author_en',$title?->author_en) }}"></div>
<div><label>الكلية / القسم *</label><select name="category_id" required><option value="">— اختر —</option>
@foreach($categories as $c)<option value="{{ $c->id }}" @selected(old('category_id',$title?->category_id)==$c->id)>{{ $c->icon }} {{ $c->name_ar }} ({{ $c->dewey }})</option>@endforeach</select></div>
<div><label>ISBN (اختياري — 10 أو 13 خانة)</label><input name="isbn" dir="ltr" value="{{ old('isbn',$title?->isbn) }}" placeholder="مثال: 978-0-13-110362-7"></div>
<div><label>الباركود الأساسي للعنوان</label><input name="barcode" dir="ltr" value="{{ old('barcode',$title?->barcode) }}" placeholder="BC1001"></div>
<div><label>عدد النسخ *</label><input type="number" name="copies" min="1" required value="{{ old('copies',$title?$title->copies()->count():1) }}"></div>
<div><label>الرف</label><input name="shelf" value="{{ old('shelf',$title?->shelf) }}" placeholder="مثال: A-3"></div>
<div><label>كود ديوي</label><input name="dewey_code" dir="ltr" value="{{ old('dewey_code',$title?->dewey_code) }}"></div>
<div><label>سنة النشر</label><input type="number" name="publish_year" value="{{ old('publish_year',$title?->publish_year) }}"></div>
<div><label>دار النشر</label><input name="publisher" value="{{ old('publisher',$title?->publisher) }}"></div>
<div><label>مصدر الاقتناء</label><select name="acq_source"><option value="">—</option>
@foreach($acqSources as $s)<option @selected(old('acq_source',$title?->acq_source)===$s)>{{ $s }}</option>@endforeach</select></div>
<div><label>اسم المستلم منه</label><input name="acq_from" value="{{ old('acq_from',$title?->acq_from) }}"></div>
<div><label>سعر الشراء (ريال)</label><input type="number" name="purchase_price" min="0" value="{{ old('purchase_price',$title?->purchase_price) }}"></div>
<div><label>سعر الاستبدال * (لحساب مستحقات التلف)</label><input type="number" name="replacement_price" min="0" required value="{{ old('replacement_price',$title?->replacement_price) }}"></div>
<div><label>الحالة</label>
@if($title)<select name="status">
@foreach(\App\Models\Title::STATUSES as $k=>$v)<option value="{{ $k }}" @selected(old('status',$title->status??'available')===$k)>{{ $v }}</option>@endforeach</select>
@else<input type="hidden" name="status" value="available"><input value="متاح" readonly style="background:var(--surface2);color:var(--ok);font-weight:700">@endif</div>
<div><label>غلاف الكتاب (اختياري)</label><input type="file" name="cover_image" accept="image/*" style="padding:.35rem">
@if($title?->cover_image)<div style="display:flex;align-items:center;gap:.65rem;margin-top:.4rem">
<img src="{{ route('books.cover',$title) }}" alt="{{ $title->title }}" style="width:2.5rem;height:3.25rem;object-fit:cover;border-radius:.35rem;border:1px solid var(--border)">
<label style="margin:0;font-weight:400"><input type="checkbox" name="remove_cover" value="1" style="width:auto"> إزالة الغلاف الحالي</label>
</div>@endif</div>
<div><label style="font-weight:400"><input type="checkbox" name="internal_only" value="1" style="width:auto" @checked(old('internal_only',$title?->internal_only))> للقراءة داخل المكتبة فقط</label></div>
</div>
@if($fields->isNotEmpty())<fieldset style="margin-top:1rem"><legend>حقول مخصصة أضافتها المؤسسة</legend><div class="grid2">
@foreach($fields as $f)<div><label>{{ $f->label }}@if($f->required) *@endif</label>
@if($f->type==='select')<select name="custom[{{ $f->key }}]"><option value="">—</option>
@foreach($f->options??[] as $o)<option @selected(old('custom.'.$f->key,$values[$f->id]??null)===$o)>{{ $o }}</option>@endforeach</select>
@else<input type="{{ $f->type==='number'?'number':($f->type==='date'?'date':'text') }}" name="custom[{{ $f->key }}]" value="{{ old('custom.'.$f->key,$values[$f->id]??'') }}">@endif</div>@endforeach
</div></fieldset>@endif
<p><a class="btn ghost" href="{{ route('books.index') }}">إلغاء</a> <button class="btn">{{ $title?'حفظ التعديلات':'حفظ الكتاب' }}</button></p>
</form></div>@endsection
