@extends('layouts.app')@section('title', $registerAndLend?'سجّل وأَعِر':'إنشاء حساب')@section('content')
<div class="card"><h1>{{ $registerAndLend?'سجّل وأَعِر':'إنشاء حساب' }}</h1>
@if($registerAndLend)<p class="muted">تسجيل مستفيد جديد فورًا دون تسجيل دخوله على جهاز الأمين. أدخل باركود نسخة متاحة لتسليمها فورًا في نفس الخطوة.</p>@endif
<div class="row">@foreach($types as $k=>$v)<a class="btn {{ $type===$k?'':'secondary' }}" href="{{ request()->url() }}?user_type={{ $k }}">{{ $v }}</a>@endforeach</div>
<form method="post" action="{{ route('accounts.store') }}">@csrf
<input type="hidden" name="user_type" value="{{ $type }}">
@if($registerAndLend)<input type="hidden" name="register_and_lend" value="1">@endif
<label>الاسم الكامل</label><input name="name" value="{{ old('name') }}" required>
<label>البريد الإلكتروني</label><input type="email" name="email" value="{{ old('email') }}" required dir="ltr">
<label>رقم الهاتف</label><input name="phone" value="{{ old('phone') }}" required dir="ltr">
@if($type==='student')<label>الرقم الأكاديمي</label><input name="academic_number" value="{{ old('academic_number') }}" required>@endif
@if(in_array($type,['student','doctor','department_head']))<label>القسم</label><input name="department" value="{{ old('department') }}">@endif
@if(in_array($type,['student','doctor']))<label>التخصص</label><input name="specialization" value="{{ old('specialization') }}">@endif
@if($type==='custom')<label>الدور المخصص</label><select name="role_id" required>@foreach($roles as $r)<option value="{{ $r->id }}">{{ $r->name }}</option>@endforeach</select>@endif
@foreach($customFields as $f)<label>{{ $f->label }}@if($f->required) *@endif</label>
@if($f->type==='select')<select name="custom[{{ $f->key }}]" @if($f->required) required @endif><option value="">—</option>@foreach($f->options??[] as $o)<option value="{{ $o }}">{{ $o }}</option>@endforeach</select>
@elseif($f->type==='boolean')<select name="custom[{{ $f->key }}]"><option value="">—</option><option value="1">نعم</option><option value="0">لا</option></select>
@else<input type="{{ $f->type==='number'?'number':($f->type==='date'?'date':($f->type==='email'?'email':'text')) }}" name="custom[{{ $f->key }}]" value="{{ old('custom.'.$f->key) }}" @if($f->required) required @endif>@endif
@endforeach
<label style="font-weight:400"><input type="checkbox" name="duplicate_confirmed" value="1" style="width:auto"> تأكيد الإنشاء رغم وجود حساب مشابه (عند ظهور تحذير التشابه)</label>
<p class="muted">كلمة المرور الأولية مؤقتة يولّدها النظام وتظهر مرة واحدة، ويُجبر صاحب الحساب على تغييرها عند أول دخول.</p>
@if($registerAndLend)<label>باركود النسخة المراد تسليمها فورًا (أو كود/باركود العنوان)</label>
<div class="row" style="align-items:center"><div><input name="lend_barcode" id="lendBarcodeInput" dir="ltr" placeholder="BC1001-01" data-barcode-input data-barcode-autosubmit="false" data-barcode-next="accountCreateSubmit"></div>
<div style="flex:0"><button type="button" class="btn secondary" onclick="openCameraScanner('lendBarcodeInput','accountCreateSubmit',{autoSubmit:false})" title="مسح بالكاميرا" aria-label="مسح بالكاميرا">📷 مسح بالكاميرا</button></div></div>@endif
@if($type==='doctor')<label>المواد التي يدرّسها (بفاصلة)</label><input name="subjects" placeholder="الأحياء الجزيئية, علم الوراثة">@endif
<button type="submit" id="accountCreateSubmit" class="btn">{{ $registerAndLend?'تسجيل وتسليم':'إنشاء الحساب' }}</button></form></div>@endsection
