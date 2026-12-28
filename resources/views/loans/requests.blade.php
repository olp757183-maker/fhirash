@extends('layouts.app')@section('title','الاستعارات')@section('content')
<style>
.modal-backdrop{position:fixed;inset:0;background:rgba(4,13,32,.45);backdrop-filter:blur(2px);z-index:60;display:none;align-items:center;justify-content:center;padding:1.5rem}
.modal-backdrop.open{display:flex}
.modal-box{background:var(--surface);border:1px solid var(--border2);border-radius:1rem;width:100%;max-width:46rem;max-height:85vh;overflow-y:auto;padding:1.25rem 1.5rem;box-shadow:0 24px 64px rgba(4,13,32,.35)}
.modal-head{display:flex;align-items:center;justify-content:space-between;padding-bottom:.75rem;margin-bottom:1rem;border-bottom:1px solid var(--border)}
.pick-list{max-height:13.5rem;overflow-y:auto;border:1px solid var(--border);border-radius:.75rem;margin-top:.5rem;background:var(--surface)}
.pick-item{display:flex;align-items:center;justify-content:space-between;gap:.75rem;padding:.65rem .9rem;border-bottom:1px solid var(--border);cursor:pointer;font-size:.875rem;transition:background .12s}
.pick-item:last-child{border-bottom:0}
.pick-item:hover{background:var(--hover)}
.pick-item.selected{background:var(--brand50);color:var(--brand800);font-weight:700;box-shadow:inset 3px 0 0 var(--brand600)}
body.dark .pick-item.selected{color:#fff}
.seg-tabs{display:flex;gap:.5rem;margin:1rem 0 .65rem}
.seg-btn{padding:.45rem .9rem;border-radius:.5rem;border:1px solid var(--border2);background:var(--surface2);color:var(--text);font:inherit;font-size:.85rem;font-weight:700;cursor:pointer}
.seg-btn.active{background:var(--brand800);color:#fff;border-color:var(--brand800)}
.inline-form{display:flex;gap:.5rem;align-items:center;flex-wrap:wrap;margin-top:.65rem}
.inline-form input,.inline-form select{flex:1;min-width:10rem}
.inline-form button{flex:0 0 auto;white-space:nowrap}
.ac-wrap{position:relative;flex:1;min-width:12rem}
.ac-list{position:absolute;top:calc(100% + 4px);inset-inline:0;z-index:50;max-height:13rem;overflow-y:auto;background:var(--surface);border:1px solid var(--border2);border-radius:.65rem;box-shadow:0 12px 28px rgba(0,0,0,.15);display:none}
.ac-list.open{display:block}
.ac-item{display:flex;align-items:center;justify-content:space-between;gap:.5rem;padding:.55rem .75rem;border-bottom:1px solid var(--border);cursor:pointer;font-size:.85rem}
.ac-item:last-child{border-bottom:0}
.ac-item:hover{background:var(--hover)}
</style>

<div class="row" style="align-items:center;margin-bottom:.75rem">
  <div>
    <h1>الاستعارات</h1>
    <p class="sub" style="margin:0">إجمالي الاستعارات والطلبات: {{ $counts['all'] }} — السياسات بحسب نوع العضو (طالب 7 أيام، دكتور/موظف 14 يومًا افتراضيًا)، وغرامة التأخير بحسب سياسة العضو.</p>
  </div>
  <div style="flex:0">
    <button type="button" class="btn" onclick="openCheckoutModal()">⇄ تسليم كتاب جديد</button>
  </div>
</div>

<div class="grid2" style="margin-bottom:1rem">
  <div class="card" style="background:var(--brand50);border-color:var(--brand200);margin-bottom:0">
    <h2 style="margin-top:0;font-size:1.05rem">⊡ تسليم كتاب</h2>
    <p class="sub" style="margin:0">امسح باركود النسخة أو اكتب باركود النسخة/كود الكتاب يدويًا واختر المستفيد.</p>
    <form method="post" action="{{ route('loans.direct') }}" class="inline-form" onsubmit="return validateDirectLend()">@csrf
      <div class="ac-wrap">
        <input type="hidden" name="member_id" id="directMemberId" value="{{ old('member_id') }}">
        <input type="text" id="directMemberSearch" autocomplete="off" required placeholder="ابحث باسم المستفيد أو رقمه…"
               oninput="searchDirectMembers(this.value)" onfocus="searchDirectMembers(this.value)">
        <div id="directMemberSuggestions" class="ac-list">
          @foreach($members as $m)
            <div class="ac-item"
                 data-id="{{ $m->id }}"
                 data-name="{{ $m->name }}"
                 onclick="pickDirectMember(this)">
              <span>{{ $m->name }}@if($m->academic_number) <span class="muted mono" dir="ltr">({{ $m->academic_number }})</span>@endif</span>
              <span class="badge">{{ $m->typeLabel() }}</span>
            </div>
          @endforeach
        </div>
      </div>
      <input name="barcode" id="directBarcodeInput" dir="ltr" required placeholder="امسح أو اكتب باركود النسخة أو الكود" data-barcode-input data-barcode-next="directLendSubmit">
      <button type="button" class="btn secondary" onclick="openCameraScanner('directBarcodeInput','directLendSubmit',{autoSubmit:true,canAutoSubmit:()=>!!document.getElementById('directMemberId').value,onPending:onDirectBarcodeScanned})" title="مسح بالكاميرا" aria-label="مسح بالكاميرا">📷 مسح بالكاميرا</button>
      <button type="submit" id="directLendSubmit" class="btn">تسليم</button>
    </form>
    <p id="directScanHint" class="sub" style="display:none;margin:.45rem 0 0;color:var(--ok);font-weight:700"></p>
  </div>
  <div class="card" style="margin-bottom:0">
    <h2 style="margin-top:0;font-size:1.05rem">↩ إرجاع كتاب</h2>
    <p class="sub" style="margin:0">أدخل رقم التيكيت أو باركود النسخة المرجَعة.</p>
    <form method="post" action="{{ route('loans.return_by_code') }}" class="inline-form">@csrf
      <input name="code" id="returnBarcodeInput" dir="ltr" required placeholder="رقم التيكيت أو باركود النسخة" data-barcode-input data-barcode-next="returnByCodeSubmit">
      <button type="button" class="btn secondary" onclick="openCameraScanner('returnBarcodeInput','returnByCodeSubmit',{autoSubmit:true})" title="مسح بالكاميرا" aria-label="مسح بالكاميرا">📷 مسح بالكاميرا</button>
      <button type="submit" id="returnByCodeSubmit" class="btn sky">إرجاع</button>
    </form>
  </div>
</div>

<div style="margin-bottom:.75rem">
  @foreach(['all'=>'الكل','pending'=>'انتظار','approved'=>'موافق','active'=>'نشطة','overdue'=>'متأخرة','returned'=>'مرتجعة','rejected'=>'مرفوضة','cancelled'=>'ملغاة'] as $k=>$v)
    <a class="chip {{ $tab===$k?'active':'' }}" href="{{ route('loans.requests',['tab'=>$k]) }}">{{ $v }} ({{ $counts[$k] }})</a>
  @endforeach
</div>

<div class="card tbl-wrap">
  <table style="min-width:880px">
    <tr><th>المستفيد</th><th>الكتاب</th><th>النسخة المستعارة</th><th>تاريخ الطلب</th><th>موعد الاستلام</th><th>موعد الإرجاع</th><th>الحالة</th><th>التيكيت</th><th>إجراءات</th></tr>
    @forelse($items as $it)@php($o=$it['obj'])<tr>
      <td>{{ $o->user?->name }}</td>
      <td style="white-space:normal">{{ $o->title?->title }}</td>
      <td class="mono" dir="ltr">{{ $o->copy?->barcode ?? 'تُحدّد عند الاستلام' }}</td>
      <td>{{ $o->created_at->toDateString() }}</td>
      <td>{{ $it['kind']==='loan'?$o->loaned_at?->toDateString():($o->approved_at?->toDateString()??'—') }}</td>
      <td>{{ $it['kind']==='loan'?$o->due_at?->toDateString():'—' }}</td>
      <td><span class="badge {{ ['pending'=>'b-amber','approved'=>'b-violet','active'=>'b-sky','overdue'=>'b-red','returned'=>'b-green','rejected'=>'b-slate','cancelled'=>'b-slate'][$it['status']]??'' }}">
        {{ ['pending'=>'انتظار','approved'=>'موافق','active'=>'نشطة','overdue'=>'متأخرة','returned'=>'مرتجعة','rejected'=>'مرفوضة','cancelled'=>'ملغاة'][$it['status']] }}</span></td>
      <td class="mono" dir="ltr">{{ $o->ticket_number ?? '—' }}</td>
      <td>
        @if($it['status']==='pending')
          <form method="post" action="{{ route('loans.approve',$o) }}" style="display:inline">@csrf<button class="btn small violet">موافقة</button></form>
          <form method="post" action="{{ route('loans.reject',$o) }}" style="display:inline" onsubmit="return confirm('رفض الطلب؟')">@csrf<button class="btn small ghost">رفض</button></form>
        @elseif($it['status']==='approved')
          <form method="post" action="{{ route('loans.pickup',$o) }}" style="display:inline">@csrf<button class="btn small violet">تأكيد الاستلام</button></form>
          <form method="post" action="{{ route('loans.reject',$o) }}" style="display:inline" onsubmit="return confirm('رفض الطلب وتحرير النسخة؟')">@csrf<button class="btn small ghost">رفض</button></form>
        @elseif(in_array($it['status'],['active','overdue']))
          <a class="btn small green" href="{{ route('loans.return_form',$o) }}" data-modal>إرجاع</a>
          <form method="post" action="{{ route('loans.renew',$o) }}" style="display:inline">@csrf<button class="btn small sky">تمديد</button></form>
        @else — @endif
      </td>
    </tr>@empty<tr><td colspan="9">لا عناصر في هذا التبويب.</td></tr>@endforelse
  </table>
  {{ $items->links() }}
</div>

<div id="checkoutModal" class="modal-backdrop" onclick="if(event.target===this)closeCheckoutModal()">
  <div class="modal-box" role="dialog" aria-modal="true" aria-labelledby="checkoutModalTitle">
    <div class="modal-head">
      <h2 id="checkoutModalTitle" style="margin:0;font-size:1.1rem">تسليم كتاب — إضافة مستفيد</h2>
      <button type="button" class="btn small ghost" onclick="closeCheckoutModal()" aria-label="إغلاق">✕</button>
    </div>

    <form method="post" action="{{ route('loans.checkout') }}" id="checkoutForm">@csrf
      <label style="margin-top:0">الكتاب</label>
      <input type="text" id="bookSearchInput" placeholder="🔍 ابحث بعنوان الكتاب أو كوده…" oninput="filterPickList('bookPickList', this.value)">
      <input type="hidden" name="title_id" id="selectedTitleId" value="{{ old('title_id') }}" required>
      <div id="bookPickList" class="pick-list">
        @forelse($availableTitles as $t)
          <div class="pick-item {{ (string)old('title_id')===(string)$t->id?'selected':'' }}"
               data-search="{{ mb_strtolower($t->title.' '.$t->barcode.' '.$t->code) }}"
               onclick="selectBook(this, '{{ $t->id }}')">
            <span>{{ $t->title }} <span class="muted mono" dir="ltr">({{ $t->barcode ?? $t->code }})</span></span>
            <span class="muted">متاح: {{ $t->available_count }}</span>
          </div>
        @empty
          <div class="pick-item muted">لا توجد عناوين متاحة حاليًا.</div>
        @endforelse
      </div>

      <div class="seg-tabs">
        <button type="button" id="tabExistingBtn" class="seg-btn active" onclick="switchMemberMode('existing')">🔍 مستفيد موجود</button>
        <button type="button" id="tabNewBtn" class="seg-btn" onclick="switchMemberMode('new')">👤 تسجيل مستفيد جديد</button>
      </div>

      <div id="existingMemberPane">
        <input type="text" id="memberSearchInput" placeholder="ابحث بالاسم أو الرقم الأكاديمي…" oninput="searchModalMembers(this.value)">
        <input type="hidden" name="member_id" id="selectedMemberId" value="{{ old('member_id') }}">
        <div id="memberPickList" class="pick-list" style="max-height:10rem">
          @foreach($members as $m)
            <div class="pick-item {{ (string)old('member_id')===(string)$m->id?'selected':'' }}"
                 data-id="{{ $m->id }}"
                 onclick="selectMember(this, '{{ $m->id }}')">
              <span>{{ $m->name }} @if($m->academic_number)<span class="muted mono" dir="ltr">({{ $m->academic_number }})</span>@endif</span>
              <span class="badge">{{ $m->typeLabel() }}</span>
            </div>
          @endforeach
        </div>
      </div>

      <div id="newMemberPane" style="display:none">
        <div class="grid2">
          <div><label style="margin-top:4px">الاسم الكامل *</label><input name="new_name" value="{{ old('new_name') }}"></div>
          <div><label style="margin-top:4px">البريد الإلكتروني *</label><input name="new_email" type="email" dir="ltr" value="{{ old('new_email') }}"></div>
          <div><label style="margin-top:4px">رقم الهاتف *</label><input name="new_phone" dir="ltr" value="{{ old('new_phone') }}"></div>
          <div><label style="margin-top:4px">الرقم الأكاديمي (للطالب)</label><input name="new_academic_number" value="{{ old('new_academic_number') }}"></div>
          <div><label style="margin-top:4px">النوع</label><select name="new_type"><option value="student" @selected(old('new_type')==='student')>طالب</option><option value="doctor" @selected(old('new_type')==='doctor')>دكتور</option></select></div>
        </div>
      </div>

      <div style="display:flex;gap:.5rem;margin-top:1.25rem">
        <button class="btn" type="submit" onclick="return validateCheckoutForm()">⇄ تأكيد التسليم</button>
        <button type="button" class="btn ghost" onclick="closeCheckoutModal()">إلغاء</button>
      </div>
    </form>
  </div>
</div>

<script>
function openCheckoutModal(){ document.getElementById('checkoutModal').classList.add('open'); }
function closeCheckoutModal(){ document.getElementById('checkoutModal').classList.remove('open'); }
function filterPickList(listId, query){
  const q = query.trim().toLowerCase();
  document.querySelectorAll('#'+listId+' .pick-item[data-search]').forEach(el=>{
    el.style.display = (!q || el.dataset.search.includes(q)) ? 'flex' : 'none';
  });
}
function selectBook(el, id){
  document.querySelectorAll('#bookPickList .pick-item').forEach(x=>x.classList.remove('selected'));
  el.classList.add('selected');
  document.getElementById('selectedTitleId').value = id;
}
function selectMember(el, id){
  document.querySelectorAll('#memberPickList .pick-item').forEach(x=>x.classList.remove('selected'));
  el.classList.add('selected');
  document.getElementById('selectedMemberId').value = id;
}
function switchMemberMode(mode){
  const isNew = mode === 'new';
  document.getElementById('existingMemberPane').style.display = isNew ? 'none' : 'block';
  document.getElementById('newMemberPane').style.display = isNew ? 'block' : 'none';
  document.getElementById('tabExistingBtn').classList.toggle('active', !isNew);
  document.getElementById('tabNewBtn').classList.toggle('active', isNew);
  if(isNew){
    document.getElementById('selectedMemberId').value = '';
    document.querySelectorAll('#memberPickList .pick-item').forEach(x=>x.classList.remove('selected'));
  }
}
function validateCheckoutForm(){
  if(!document.getElementById('selectedTitleId').value){
    alert('اختر الكتاب أولًا من القائمة.');
    return false;
  }
  return true;
}
document.addEventListener('keydown', e=>{ if(e.key==='Escape'){ closeCheckoutModal(); document.getElementById('directMemberSuggestions').classList.remove('open'); } });
document.addEventListener('click', e=>{
  const wrap = document.querySelector('.ac-wrap');
  if(wrap && !wrap.contains(e.target)) document.getElementById('directMemberSuggestions').classList.remove('open');
});
const MEMBERS_SEARCH_URL = @json(route('loans.members_search'));
let directTimer = null;
let modalTimer = null;
function escapeHtml(s){
  return String(s||'').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
}
async function fetchMembersList(query){
  const res = await fetch(MEMBERS_SEARCH_URL + '?q=' + encodeURIComponent(query||''), {
    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
  });
  if(!res.ok) return [];
  const data = await res.json();
  return Array.isArray(data.members) ? data.members : [];
}
function searchDirectMembers(query){
  const list = document.getElementById('directMemberSuggestions');
  document.getElementById('directMemberId').value = '';
  clearTimeout(directTimer);
  directTimer = setTimeout(async ()=>{
    try{
      const members = await fetchMembersList(query);
      list.innerHTML = members.map(m =>
        `<div class="ac-item" data-id="${m.id}" data-name="${escapeHtml(m.name)}" onclick="pickDirectMember(this)">` +
        `<span>${escapeHtml(m.name)}${m.academic_number ? ' <span class="muted mono" dir="ltr">(' + escapeHtml(m.academic_number) + ')</span>' : ''}</span>` +
        `<span class="badge">${escapeHtml(m.type_label)}</span></div>`
      ).join('');
      list.classList.toggle('open', members.length > 0);
    }catch(e){}
  }, 160);
}
function searchModalMembers(query){
  const list = document.getElementById('memberPickList');
  const selectedId = document.getElementById('selectedMemberId').value;
  clearTimeout(modalTimer);
  modalTimer = setTimeout(async ()=>{
    try{
      const members = await fetchMembersList(query);
      list.innerHTML = members.length
        ? members.map(m =>
            `<div class="pick-item${String(selectedId)===String(m.id)?' selected':''}" data-id="${m.id}" onclick="selectMember(this,'${m.id}')">` +
            `<span>${escapeHtml(m.name)}${m.academic_number ? ' <span class="muted mono" dir="ltr">(' + escapeHtml(m.academic_number) + ')</span>' : ''}</span>` +
            `<span class="badge">${escapeHtml(m.type_label)}</span></div>`
          ).join('')
        : '<div class="pick-item muted">لا توجد نتائج مطابقة.</div>';
    }catch(e){}
  }, 160);
}
function pickDirectMember(el){
  document.getElementById('directMemberId').value = el.dataset.id;
  document.getElementById('directMemberSearch').value = el.dataset.name;
  document.getElementById('directMemberSuggestions').classList.remove('open');
  const hint = document.getElementById('directScanHint');
  const bc = document.getElementById('directBarcodeInput');
  if(bc && bc.value.trim()){
    if(hint) hint.style.display = 'none';
    const btn = document.getElementById('directLendSubmit');
    if(btn) btn.focus();
  } else if(bc){ bc.focus(); }
}
function onDirectBarcodeScanned(code){
  const hint = document.getElementById('directScanHint');
  if(hint){
    hint.textContent = '✓ تمت قراءة الباركود (' + code + ') — اختر المستفيد ثم اضغط تسليم';
    hint.style.display = 'block';
  }
  const s = document.getElementById('directMemberSearch');
  if(s) s.focus();
}
function validateDirectLend(){
  if(!document.getElementById('directMemberId').value){
    alert('اختر المستفيد من قائمة التلميحات الظاهرة.');
    document.getElementById('directMemberSearch').focus();
    return false;
  }
  return true;
}
@if($errors->hasAny(['title_id','new_name','new_email','new_phone','new_academic_number']))
  openCheckoutModal();
  @if(old('new_name')||old('new_email')||$errors->hasAny(['new_name','new_email','new_phone']))
    switchMemberMode('new');
  @endif
@endif
</script>
@endsection
