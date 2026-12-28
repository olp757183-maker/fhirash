@extends('layouts.app')@section('title',$member->name)@section('content')
<div class="card"><h1>{{ $member->name }} <span class="badge">{{ $member->typeLabel() }}</span>
@if($member->isSuspended())<span class="badge">موقوف: {{ $member->suspension_reason }}</span>@endif</h1>
<table>
@if(auth()->user()->canSeeContact()||auth()->id()===$member->id)
<tr><th>البريد</th><td dir="ltr">{{ $member->email }}</td></tr>
<tr><th>الهاتف</th><td dir="ltr">{{ $member->phone }}</td></tr>@endif
@if($member->academic_number)<tr><th>الرقم الأكاديمي</th><td>{{ $member->academic_number }}</td></tr>@endif
@if($member->specialization)<tr><th>التخصص</th><td>{{ $member->specialization }}</td></tr>@endif
@if($member->subjects)<tr><th>المواد</th><td>{{ implode('، ',$member->subjects) }}</td></tr>@endif
<tr><th>سياسة الإعارة</th><td>{{ $policy->label }}: حد {{ $policy->max_books }} كتب، {{ $policy->loan_days }} يومًا، {{ $policy->renewals }} تجديد، سماح {{ $policy->grace_days }}، غرامة يومية {{ $policy->daily_fine }}</td></tr>
<tr><th>إعارات نشطة</th><td>{{ $member->activeLoansCount() }}</td></tr>
<tr><th>إجمالي المستحق</th><td>{{ $member->totalOwed() }} (مفتوح {{ $member->openDuesTotal() }} + غرامات متراكمة {{ $member->accruedFinesTotal() }})</td></tr>
</table>
@php($canSuspend=auth()->user()->isSuperAdmin()||auth()->user()->user_type==='librarian'||auth()->user()->hasPermission('members.suspend'))
@php($canDues=auth()->user()->isSuperAdmin()||auth()->user()->user_type==='librarian'||auth()->user()->hasPermission('dues.manage'))
@php($canLoans=auth()->user()->isStaff()||auth()->user()->hasPermission('loans.manage'))
@if(auth()->id()!==$member->id && $canSuspend)
<div class="row" style="margin-top:14px">
@if(!$member->isSuspended())<form method="post" action="{{ route('members.suspend',$member) }}">@csrf
<label>سبب الإيقاف (تُلغى الطلبات المعلقة والمعتمدة غير المسلمة فورًا وتُحرَّر نسخها ويُشعر العضو)</label>
<input name="reason" required><button class="btn danger">إيقاف العضوية</button></form>
@else<form method="post" action="{{ route('members.lift',$member) }}">@csrf<button class="btn">رفع الإيقاف</button></form>@endif
</div>
@endif
@if(auth()->id()!==$member->id && $canDues)
<form method="post" action="{{ route('dues.store',$member) }}" style="margin-top:14px">@csrf
<h3>تسجيل مستحق يدوي</h3><div class="row">
<div><label>المبلغ (من مبالغ السياسة: {{ implode('، ',$policy->manual_due_amounts??[]) }})</label>
<select name="amount">@foreach($policy->manual_due_amounts??[] as $a)<option value="{{ $a }}">{{ $a }}</option>@endforeach</select></div>
<div><label>السبب</label><input name="reason" required></div></div>
<button class="btn secondary">تسجيل المستحق</button></form>
@endif</div>

<div class="card"><h2>الإعارات</h2><table><tr><th>التيكيت</th><th>العنوان</th><th>الاستحقاق</th><th>الحالة</th><th>غرامة متراكمة</th><th></th></tr>
@foreach($loans as $l)<tr><td>{{ $l->ticket_number }}</td><td>{{ $l->title?->title ?? '—' }}</td>
<td>{{ $l->due_at?->toDateString() }}</td><td>{{ $l->status==='active' ? ($l->isOverdue() ? 'متأخرة '.$l->effectiveOverdueDays().' يومًا' : 'نشطة') : 'مرجعة' }}</td>
<td>{{ $l->accruedFine() }}</td>
<td>@if($l->status==='active')<form method="post" action="{{ route('loans.renew',$l) }}">@csrf<button class="btn small">تجديد</button></form>
@if($canLoans)<form method="post" action="{{ route('loans.return',$l) }}">@csrf
<select name="condition"><option value="normal">إرجاع سليم</option><option value="damaged">تالف</option><option value="lost">مفقود</option></select>
<input type="number" name="damage_amount" min="0" placeholder="قيمة التلف/الفقد">
<button class="btn small secondary">إرجاع</button></form>@endif @endif</td></tr>@endforeach</table></div>

<div class="card"><h2>الطلبات</h2><table><tr><th>العنوان</th><th>الحالة</th><th>سبب الإلغاء</th></tr>
@foreach($requests as $r)<tr><td>{{ $r->title?->title }}</td><td>{{ $r->status }}</td><td>{{ $r->cancelled_reason }}</td></tr>@endforeach</table></div>

<div class="card"><h2>المستحقات</h2><table><tr><th>النوع</th><th>المبلغ</th><th>الحالة</th><th>السبب</th><th>سجّله</th><th></th></tr>
@foreach($dues as $d)<tr><td>{{ \App\Models\Due::TYPES[$d->type]??$d->type }}</td><td>{{ $d->amount }}</td><td>{{ $d->statusLabel() }}</td>
<td>{{ $d->reason }}@if($d->reversal_reason) — عُكس: {{ $d->reversal_reason }}@endif</td><td>{{ $d->creator?->name }}</td>
<td>@if($canDues && $d->status==='open')
<form method="post" action="{{ route('dues.settle',$d) }}">@csrf<button class="btn small">تسوية موثقة</button></form>@endif
@if($canDues && $d->status!=='reversed' && $d->type!=='reversal')
<form method="post" action="{{ route('dues.reverse',$d) }}">@csrf<input name="reason" placeholder="سبب العكس (إلزامي)" required>
<button class="btn small danger">عكس بقيد</button></form>@endif</td></tr>@endforeach</table></div>

<div class="card" id="notifications"><h2>الإشعارات</h2>@forelse($notifications as $n)<p><strong>{{ $n->title }}</strong> — {{ $n->body }} <span class="muted">{{ $n->created_at }}</span></p>@empty<p class="muted">لا توجد إشعارات.</p>@endforelse</div>
<div class="card"><h2>النشاط</h2>@foreach($activity as $a)<p>{{ $a->action }} <span class="muted">{{ $a->created_at }}</span></p>@endforeach</div>
@endsection
