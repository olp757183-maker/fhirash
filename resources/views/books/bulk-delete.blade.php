@extends('layouts.app')@section('title','تأكيد الحذف الجماعي للكتب')@section('content')
<div class="card" style="max-width:52rem;margin:auto">
  <div class="row" style="align-items:center;margin-bottom:.75rem">
    <div>
      <h1 style="margin:0">تأكيد الحذف الجماعي للكتب</h1>
      <p class="sub" style="margin:0">الحذف ناعم ويحفظ سجل الإعارات والتلف، وتُتقاعد باركودات النسخ تلقائيًا. أي عنوان له إعارة نشطة أو حجز أو طلب مفتوح يُرفض حذفه.</p>
    </div>
    <div style="flex:0"><a class="btn ghost" href="{{ route('books.index') }}">→ رجوع</a></div>
  </div>

  @if($rows->isEmpty())
    <p class="muted">لم يُحدَّد أي عنوان للحذف.</p>
  @else
    <div class="tbl-wrap">
      <table>
        <tr><th>العنوان</th><th>النسخ</th><th>الوضع</th><th>سبب المنع (إن وجد)</th></tr>
        @foreach($rows as $r)
          <tr>
            <td style="white-space:normal"><strong>{{ $r['title']->title }}</strong><br><span class="muted">{{ $r['title']->author }}</span></td>
            <td>{{ $r['title']->copies_count }}</td>
            <td>
              @if($r['blocked'])
                <span class="badge b-red">مرفوض الحذف</span>
              @else
                <span class="badge b-green">قابل للحذف</span>
              @endif
            </td>
            <td style="white-space:normal">{{ $r['blocked'] ? implode('، ', $r['reasons']) : '—' }}</td>
          </tr>
        @endforeach
      </table>
    </div>
    <form method="post" action="{{ route('books.bulk_delete') }}" style="margin-top:1rem">@csrf
      @foreach($ids as $id)<input type="hidden" name="ids[]" value="{{ $id }}">@endforeach
      <label style="font-weight:600;margin-bottom:.75rem">
        <input type="checkbox" name="confirmed" value="1" required style="width:auto">
        أؤكد تنفيذ الحذف الجماعي للعناوين القابلة للحذف (مع رفض العناوين المرتبطة بتداول قائم).
      </label>
      <div style="display:flex;gap:.5rem">
        <button class="btn danger" type="submit">تأكيد الحذف الجماعي</button>
        <a class="btn ghost" href="{{ route('books.index') }}">إلغاء</a>
      </div>
    </form>
  @endif
</div>
@endsection
