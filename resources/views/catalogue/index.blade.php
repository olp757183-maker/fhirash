@extends('layouts.app')@section('title','تصفح الكتب')@section('content')
<div class="row"><div><h1>تصفح الكتب</h1>
<p class="sub">أهلًا {{ $member->name }} — استعاراتك النشطة: {{ $activeCount }}، وطلباتك المعلّقة: {{ $pendingCount }}،
والحد الأقصى لسياستك: {{ $policy->max_books }} كتب. طلبك يصل فورًا إلى شاشة الاستعارات عند الأمين بحالة «انتظار».</p></div>
<div style="flex:0"><a class="btn secondary" href="{{ route('loans.mine') }}">استعاراتي</a></div></div>
<form method="get" class="row"><div><input name="q" value="{{ request('q') }}" placeholder="بحث بالعنوان، المؤلف، الناشر، ISBN، الكود، أو أي حقل مخصص…"></div>
<div style="flex:0"><button class="btn secondary">بحث</button></div></form>
<div class="cats-grid" style="margin-top:1rem">
@forelse($titles as $t)<div class="card">
@php($canShowCover = $t->cover_image && (!$t->internal_only || $member->isStaff() || $member->hasPermission('books.manage') || $member->hasModule('books')))
@if($canShowCover)<img src="{{ route('books.cover',$t) }}" alt="{{ $t->title }}" class="cover cover-lg" style="object-fit:cover">@else<span class="cover cover-lg">{{ mb_substr($t->title,0,2) }}</span>@endif
<h2>{{ $t->title }}</h2><p class="muted">{{ $t->author }} — {{ $t->category?->name_ar }}</p>
<p><span class="badge b-green">{{ $t->statusLabel() }}</span>
@if($t->internal_only)<span class="badge b-amber">داخلي فقط</span>@endif
<span class="muted">متاح: {{ $t->available_count }}/{{ $t->copies_count }} — الرف {{ $t->shelf }}</span></p>
@if(in_array($t->id,$myTitleIds))<button class="btn ghost" style="width:100%" disabled>لديك طلب/استعارة قائمة لهذا الكتاب</button>
@elseif($t->internal_only)<button class="btn ghost" style="width:100%" disabled>للقراءة داخل المكتبة فقط</button>
@elseif($t->available_count===0)<button class="btn ghost" style="width:100%" disabled>غير متاح حاليًا — كل النسخ معارة</button>
@else<form method="post" action="{{ route('loans.request',$t) }}">@csrf
<button class="btn" style="width:100%">طلب استعارة</button></form>@endif
</div>@empty<div class="card">لا كتب مطابقة.</div>@endforelse
</div>{{ $titles->links() }}
@endsection
