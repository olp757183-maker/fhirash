@extends('layouts.app')@section('title','سياسات الإعارة')@section('content')
<div class="card"><h1>سياسات الإعارة — مقارنة كل حاملي السياسة</h1>
<p class="muted">تعديل السياسة لمدير النظام فقط، ويطبق على الإعارات الجديدة فقط؛ الإعارة القائمة تحتفظ بشروطها المنسوخة عند التسليم.
إطفاء مفتاح إيقاف لا يرفع إيقافًا قائمًا؛ الرفع قرار بشري موثق.</p>
<p>الموقوفون الآن: {{ $breakdown['total'] }} فريدًا (مستحقات فقط {{ $breakdown['dues'] }}، تأخير فقط {{ $breakdown['overdue'] }}، كلاهما {{ $breakdown['both'] }}، يدوي {{ $breakdown['manual'] }})</p>
<table><tr><th>الحامل</th><th>حد الكتب</th><th>الأيام</th><th>التجديدات</th><th>السماح</th><th>الغرامة اليومية</th>
<th>إيقاف مستحقات</th><th>عتبة المستحقات</th><th>إيقاف تأخير</th><th>عتبة التأخير (يوم)</th><th>مبالغ يدوية</th><th></th></tr>
@foreach($policies as $p)<tr><form method="post" action="{{ route('policies.update',$p) }}">@csrf
<td>{{ $p->label }} <span class="muted">({{ $p->holder_key }})</span></td>
<td><input type="number" name="max_books" value="{{ $p->max_books }}" min="0"></td>
<td><input type="number" name="loan_days" value="{{ $p->loan_days }}" min="1"></td>
<td><input type="number" name="renewals" value="{{ $p->renewals }}" min="0"></td>
<td><input type="number" name="grace_days" value="{{ $p->grace_days }}" min="0"></td>
<td><input type="number" name="daily_fine" value="{{ $p->daily_fine }}" min="0"></td>
<td><input type="checkbox" name="auto_suspend_dues" value="1" style="width:auto" @checked($p->auto_suspend_dues)></td>
<td><input type="number" name="dues_threshold" value="{{ $p->dues_threshold }}" min="0"></td>
<td><input type="checkbox" name="auto_suspend_overdue" value="1" style="width:auto" @checked($p->auto_suspend_overdue)></td>
<td><input type="number" name="overdue_days_threshold" value="{{ $p->overdue_days_threshold }}" min="0"></td>
<td><input name="manual_due_amounts" value="{{ implode(',', $p->manual_due_amounts??[]) }}"></td>
<td><button class="btn small">حفظ</button></td></form></tr>@endforeach</table></div>@endsection
