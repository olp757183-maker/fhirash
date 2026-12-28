@extends('layouts.app')@section('title','تخصيص المكتبة العامة')@section('content')
<div class="card"><h1>تخصيص المكتبة العامة</h1>
<p class="sub">إعادة تسمية الأقسام الموضوعية وترتيبها وإخفاؤها (مدير النظام فقط). القسم المخفي لا يراه غير مدير النظام.</p>
@foreach($sections as $s)<form method="post" action="{{ route('digital.sections.update',$s) }}" class="row">@csrf
<div><input name="name" required value="{{ $s->name }}"></div>
<div style="flex:0"><label style="font-weight:400"><input type="checkbox" name="hidden" value="1" style="width:auto" @checked($s->hidden)> مخفي</label></div>
<div style="flex:0"><button class="btn small">حفظ</button></div></form>
<div class="row"><form method="post" action="{{ route('digital.sections.move',$s) }}">@csrf
<input type="hidden" name="dir" value="up"><button class="btn small ghost">↑</button></form>
<form method="post" action="{{ route('digital.sections.move',$s) }}">@csrf
<input type="hidden" name="dir" value="down"><button class="btn small ghost">↓</button></form></div>
<hr>@endforeach
<form method="post" action="{{ route('digital.sections.store') }}" class="row">@csrf
<div><input name="name" required placeholder="اسم قسم موضوعي جديد…"></div>
<div style="flex:0"><button class="btn">إضافة</button></div></form>
<p><a class="btn ghost" href="{{ route('digital.index') }}">رجوع</a></p></div>
@endsection
