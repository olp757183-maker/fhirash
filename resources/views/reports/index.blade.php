@extends('layouts.app')@section('title','التقارير')@section('content')
<h1>التقارير</h1><p class="sub">تقارير محسوبة حيًا من قاعدة البيانات.</p>
<form method="get" class="card"><div class="grid3">
<div><label>نوع التقرير *</label><select name="type">
@foreach($types as $k=>$v)<option value="{{ $k }}" @selected($type===$k)>{{ $v }}</option>@endforeach</select></div>
<div><label>من تاريخ</label><input type="date" name="from" value="{{ request('from') }}"></div>
<div><label>إلى تاريخ</label><input type="date" name="to" value="{{ request('to') }}"></div>
<div><label>الكلية / القسم (لتقرير الكتب)</label><select name="category_id"><option value="">كل الكليات / الأقسام</option>
@foreach($categories as $c)<option value="{{ $c->id }}" @selected(request('category_id')==$c->id)>{{ $c->name_ar }}</option>@endforeach</select></div>
<div><label>حامل السياسة</label><select name="holder"><option value="">الكل</option>
<option value="student" @selected($holder==='student')>طالب</option>
<option value="doctor" @selected($holder==='doctor')>دكتور</option>
<option value="staff" @selected($holder==='staff')>موظف</option></select></div>
</div><p><button class="btn" name="generate" value="1">توليد التقرير</button>
<a class="btn secondary" href="{{ route('reports.export',request()->query()) }}">تصدير CSV</a>
<button type="button" class="btn ghost" onclick="window.print()">طباعة</button>
<span class="muted">آخر توليد: اليوم — {{ now()->format('H:i') }}</span></p></form>
<p>مستحقات مفتوحة مجمعة حسب حامل السياسة:
@foreach($byHolder as $k=>$v)<span class="badge">{{ $k }}: {{ number_format($v) }}</span> @endforeach</p>
<div class="grid four">@foreach($stats as $k=>$v)
<div class="card"><div class="stat">{{ number_format($v) }}</div><div class="muted">{{ $k }}</div></div>@endforeach</div>
<div class="card"><h2>{{ $types[$type] }} — {{ count($rows) }} صفًا</h2>
<div class="tbl-wrap"><table><tr>@foreach($headers as $h)<th>{{ $h }}</th>@endforeach</tr>
@forelse($rows as $row)<tr>@foreach($row as $i=>$cell)<td @if($i===1)style="white-space:normal;font-weight:700"@endif>{{ is_numeric($cell)?number_format($cell):$cell }}</td>@endforeach</tr>
@empty<tr><td colspan="{{ count($headers) }}">لا صفوف في هذا التقرير ضمن الفلاتر.</td></tr>@endforelse
</table></div></div>
@endsection
