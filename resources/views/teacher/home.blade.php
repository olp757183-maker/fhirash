@extends('layouts.app')@section('title','صفحتي / موادي')@section('content')
<h1>صفحتي — بوابة دكتور</h1>
<p class="sub">أهلًا {{ $member->name }} — {{ $member->specialization ?? $member->department ?? '' }}.
سياستك: {{ $policy->loan_days }} يومًا، حد {{ $policy->max_books }} كتب.</p>
<div class="card"><h2>موادي ({{ count($member->subjects??[]) }})</h2>
@forelse($member->subjects??[] as $s)<span class="badge b-sky" style="font-size:1rem;padding:.5rem 1rem">{{ $s }}</span> @empty
<span class="muted">لم تُسجَّل مواد بعد — تُضبط من ملف العضو/الإدارة.</span>@endforelse</div>
<div class="card"><h2>استعاراتي</h2>
<p>المفتوحة: <strong>{{ $loans->where('status','active')->count() }}</strong>
@if($nearestDue) · أقرب موعد إرجاع: <strong>{{ \Carbon\Carbon::parse($nearestDue)->toDateString() }}</strong>@endif
· طلبات قائمة: {{ $requests->whereIn('status',['pending','approved'])->count() }}
· مستحقات مفتوحة: {{ number_format($member->totalOwed()) }} ريال</p>
<p><a class="btn" href="{{ route('loans.mine') }}">عرض استعاراتي</a>
<a class="btn secondary" href="{{ route('catalogue.index') }}">طلب استعارة جديدة</a></p></div>
<div class="card"><h2>تصفح الفهرس الورقي</h2>
<form method="get" class="row"><div><input name="q" value="{{ request('q') }}" placeholder="بحث في الفهرس الورقي…"></div>
<div style="flex:0"><button class="btn secondary">بحث</button></div></form>
<div class="tbl-wrap"><table style="min-width:640px"><tr><th>العنوان</th><th>المؤلف</th><th>الكلية / القسم</th><th>المتاح</th><th>الحالة</th></tr>
@foreach($results as $t)<tr><td style="white-space:normal">{{ $t->title }}</td><td>{{ $t->author }}</td>
<td>{{ $t->category?->name_ar }}</td><td>{{ $t->available_count }}/{{ $t->copies_count }}</td>
<td><span class="badge b-green">{{ $t->statusLabel() }}</span></td></tr>@endforeach</table></div></div>
@endsection
