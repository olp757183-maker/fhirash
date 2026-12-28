<!DOCTYPE html><html lang="ar" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="js-base" content="{{ asset('js') }}">
<title>@yield('title','فهرستك') — {{ \App\Models\Setting::institutionName() }}</title>
<style>
:root{--bg:#f9fafb;--surface:#fff;--surface2:#f4f8fc;--surface3:#eaf3fa;--border:#dee9f2;--border2:#bfd4e4;--text:#1f2937;--heading:#0a1f44;--muted:#5b6b7c;--faint:#8ca3b8;--hover:#f0f7fd;
--brand50:#eef6fd;--brand100:#d8eefc;--brand200:#aedbf8;--brand300:#7cc4f2;--brand400:#2e6da8;--brand500:#1e4e84;--brand600:#14386a;--brand700:#0f2a52;--brand800:#0a1f44;--brand900:#071631;--brand950:#040d20;
--acc300:#8fdcff;--acc400:#5ccbff;--acc500:#33c1ff;--acc600:#0284c7;--danger:#dc2626;--ok:#047857}
body.dark{--bg:#040d20;--surface:#0a1f44;--surface2:#0f2a52;--surface3:#12325f;--border:#1b3a66;--border2:#26507f;--text:#e6f1fa;--heading:#fff;--muted:#a9c4dc;--faint:#7e9dbd;--brand50:#0f2a52;--hover:#0f2a52}
*{box-sizing:border-box}body{margin:0;font-family:'Cairo','Tajawal',system-ui,'Segoe UI',Tahoma,Arial,sans-serif;background:var(--bg);color:var(--text)}
a{color:var(--brand500)}body.dark a{color:var(--acc400)}
.topbar{position:sticky;top:0;z-index:40;background:var(--brand800);color:#fff}
.topbar-in{display:flex;align-items:center;gap:.75rem;padding:.625rem 1rem;flex-wrap:wrap;max-width:92rem;margin:auto}
.logo-badge{background:#fff;color:var(--brand800);border-radius:.6rem;width:2.2rem;height:2.2rem;display:grid;place-items:center;font-weight:900}
.brand{font-size:1.125rem;font-weight:900}.inst{color:var(--brand200);font-size:11px}
.layout{display:flex;align-items:flex-start;max-width:92rem;margin:auto}
.sidebar{position:sticky;top:57px;display:none;height:calc(100vh - 57px);width:15rem;flex-shrink:0;flex-direction:column;border-inline-end:1px solid var(--border);background:var(--surface)}
@media(min-width:1024px){.sidebar{display:flex}}
.sidebar nav{flex:1;overflow-y:auto;padding:.75rem}
.side-group{font-size:11px;font-weight:800;color:var(--faint);padding:0 .5rem .375rem;margin-top:.75rem}
.side-item{display:flex;width:100%;align-items:center;gap:.625rem;border-radius:.5rem;padding:.5rem .75rem;font-size:.875rem;font-weight:600;color:var(--text);text-decoration:none}
.side-item:hover{background:var(--hover)}.side-item.active{background:var(--brand700);color:#fff}
.side-item.active::after{content:'';margin-inline-start:auto;width:7px;height:7px;border-radius:99px;background:var(--acc400)}
main{flex:1;min-width:0;padding:1.25rem .75rem;width:100%}
@media(min-width:640px){main{padding:1.25rem}}
.card{background:var(--surface);border:1px solid var(--border);border-radius:1rem;padding:1.25rem;margin-bottom:1rem}
h1,.h1{font-size:1.5rem;font-weight:900;color:var(--heading);margin:.2rem 0}
.sub,.muted{color:var(--muted);font-size:.875rem;line-height:1.7}
.grid{display:grid;grid-template-columns:repeat(2,1fr);gap:1rem}
@media(min-width:768px){.grid{grid-template-columns:repeat(3,1fr)}}
@media(min-width:1024px){.grid.four{grid-template-columns:repeat(4,1fr)}.grid.seven{grid-template-columns:repeat(4,1fr)}}
.stat-card{display:flex;gap:.75rem;align-items:center;background:var(--surface);border:1px solid var(--border);border-radius:1rem;padding:1rem;text-decoration:none;color:var(--text);transition:transform .15s}
.stat-card:hover{transform:translateY(-2px)}
.stat-ic{border-radius:.75rem;padding:.75rem;font-weight:900}
.acc-sky{background:#f0f9ff;color:#0369a1}.acc-amber{background:#fffbeb;color:#b45309}.acc-red{background:#fef2f2;color:#dc2626}
.acc-violet{background:#f5f3ff;color:#6d28d9}.acc-green{background:#ecfdf5;color:#047857}.acc-pink{background:#fdf2f8;color:#be185d}.acc-slate{background:#f1f5f9;color:#475569}
.stat{font-size:1.5rem;font-weight:900;color:var(--heading)}
label{display:block;margin:12px 0 5px;font-weight:600;font-size:.875rem}
input,select,textarea{width:100%;padding:.5rem .75rem;border:1px solid var(--border2);border-radius:.5rem;font:inherit;font-size:.875rem;background:var(--surface);color:var(--text);min-height:2rem}
input:focus,select:focus,textarea:focus{outline:none;border-color:var(--brand500);box-shadow:0 0 0 3px var(--brand100)}
.btn{display:inline-block;background:var(--brand700);color:#fff;border:0;padding:.5rem 1rem;border-radius:.5rem;cursor:pointer;font:inherit;font-size:.875rem;font-weight:700;text-decoration:none}
.btn:hover{background:var(--brand800)}.btn.acc{background:var(--acc500);color:var(--brand950)}.btn.acc:hover{background:var(--acc400)}
.btn.secondary,.btn.ghost{background:transparent;border:1px solid var(--border2);color:var(--muted)}
.btn.danger{background:#dc2626}.btn.green{background:#059669}.btn.violet{background:#7c3aed}.btn.sky{background:#0284c7}.btn.darkred{background:#991b1b}
.btn.small{padding:.375rem .625rem;font-size:.75rem}.btn:disabled{opacity:.5;cursor:not-allowed}
.tbl-wrap{overflow-x:auto}table{width:100%;border-collapse:collapse;white-space:nowrap}
th,td{padding:.625rem .65rem;border-bottom:1px solid var(--border);text-align:right;font-size:.875rem}
th{font-size:.75rem;font-weight:800;color:var(--muted);background:var(--surface2)}
tr:hover td{background:var(--hover)}
.alert{padding:13px 16px;border-radius:.75rem;margin-bottom:16px}.success{background:#ecfdf5;color:#064e3b;border:1px solid #a7f3d0}
.warn{background:#fffbeb;color:#78350f;border:1px solid #fde68a}.errors{background:#fef2f2;color:#b91c1c;border:1px solid #fecaca}
.badge{display:inline-block;padding:2px 9px;border-radius:999px;font-size:12px;font-weight:700;background:#e2e8f0;color:#475569}
.b-green{background:#ecfdf5;color:#047857}.b-sky{background:#f0f9ff;color:#0369a1}.b-violet{background:#f5f3ff;color:#6d28d9}
.b-red{background:#fef2f2;color:#dc2626}.b-amber{background:#fffbeb;color:#b45309}.b-slate{background:#e2e8f0;color:#475569}
.chip{display:inline-block;padding:.375rem .75rem;border-radius:999px;border:1px solid var(--border2);text-decoration:none;color:var(--muted);font-size:.8rem;font-weight:700;margin:2px}
.chip.active{background:var(--brand700);color:#fff;border-color:var(--brand700)}
.note-box{border:1px solid rgba(51,193,255,.45);background:#f0faff;color:#0b4a6f;border-radius:1rem;padding:1rem;margin-bottom:1rem}
body.dark .note-box{background:var(--brand800);color:#cdeffb}
.info-box{background:var(--brand50);color:var(--brand800);border-radius:.75rem;padding:.75rem 1rem;margin-bottom:1rem}
body.dark .info-box{color:#cdeffb}
.cover{width:2rem;height:2.5rem;border-radius:.35rem;background:linear-gradient(var(--brand600),var(--brand800));color:var(--acc400);display:grid;place-items:center;font-weight:900}
.cover-lg{width:3.5rem;height:5rem;font-size:1.2rem}
.mono{font-family:ui-monospace,monospace;font-size:.75rem}
.row{display:flex;gap:10px;flex-wrap:wrap;align-items:end}.row>*{flex:1;min-width:0}
.row>[style*="flex:0"]{flex:0 0 auto !important;display:inline-flex;gap:.5rem;align-items:center;white-space:nowrap;flex-wrap:wrap}
form.row label{margin-top:0}
.grid2{display:grid;gap:1rem}@media(min-width:640px){.grid2{grid-template-columns:1fr 1fr}}
.grid3{display:grid;gap:1rem}@media(min-width:640px){.grid3{grid-template-columns:repeat(3,1fr)}}
.cats-grid{display:grid;gap:1rem}@media(min-width:640px){.cats-grid{grid-template-columns:1fr 1fr}}@media(min-width:1280px){.cats-grid{grid-template-columns:repeat(3,1fr)}}
.progress{height:.6rem;background:var(--surface3);border-radius:99px;overflow:hidden}.progress>div{height:100%;background:var(--brand600)}
.drow{display:flex;justify-content:space-between;gap:1rem;padding:.5rem 0;border-bottom:1px solid var(--border);font-size:.875rem}
footer{text-align:center;color:var(--muted);padding:24px;font-size:14px}
.mobile-nav{display:block}@media(min-width:1024px){.mobile-nav{display:none}}
details.mobile-nav summary{cursor:pointer;padding:.6rem 1rem;background:var(--surface);border-bottom:1px solid var(--border);font-weight:800}
.app-modal-backdrop{position:fixed;inset:0;background:rgba(4,13,32,.45);backdrop-filter:blur(2px);z-index:70;display:none;align-items:center;justify-content:center;padding:1.5rem}
.app-modal-backdrop.open{display:flex}
.app-modal-window{background:var(--bg);border:1px solid var(--border2);border-radius:1rem;width:100%;max-width:54rem;max-height:86vh;display:flex;flex-direction:column;box-shadow:0 24px 64px rgba(4,13,32,.35);overflow:hidden}
.app-modal-bar{display:flex;align-items:center;justify-content:space-between;padding:.65rem 1rem;background:var(--brand800);color:#fff;font-weight:800;font-size:.9rem}
.app-modal-body{padding:1rem;overflow-y:auto;flex:1}
.app-modal-body .card{margin-bottom:.75rem}
.bc-page{margin-top:.5rem}
.bc-grid{display:grid;grid-template-columns:repeat(var(--bc-cols,3),minmax(0,1fr));gap:.65rem}
.bc-sticker{border:1px dashed var(--border2);border-radius:.5rem;padding:.45rem .6rem;min-height:var(--bc-h,32mm);background:#fff;color:#0f172a;text-align:center;break-inside:avoid;page-break-inside:avoid;display:flex;flex-direction:column;justify-content:center}
.bc-sticker-title{font-size:.78rem;font-weight:800;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;margin-bottom:.2rem}
.bc-sticker-meta{display:flex;justify-content:space-between;gap:.4rem;font-size:.7rem;color:#475569;margin-bottom:.3rem}
.bc-sticker-svg{background:#fff;padding:.1rem 0}
.bc-sticker-code{font-size:.82rem;font-weight:800;letter-spacing:.08em;margin-top:.15rem;color:#000}
@media print{
  @page{margin:8mm}
  body{background:#fff !important;color:#000 !important}
  .topbar,.sidebar,.mobile-nav,footer,.no-print,.alert,.app-modal-bar{display:none !important}
  .layout{display:block !important;max-width:100% !important}
  main{padding:0 !important}
  .card{border:0 !important;box-shadow:none !important;padding:0 !important;margin:0 !important;background:#fff !important}
  body.app-modal-open .layout{display:none !important}
  body.app-modal-open .app-modal-backdrop.open{position:static !important;background:none !important;backdrop-filter:none !important;padding:0 !important;display:block !important}
  body.app-modal-open .app-modal-window{max-width:100% !important;max-height:none !important;border:0 !important;box-shadow:none !important;overflow:visible !important}
  body.app-modal-open .app-modal-body{padding:0 !important;overflow:visible !important}
  .bc-page{margin-top:0;break-after:page;page-break-after:always}
  .bc-page:last-child{break-after:auto;page-break-after:auto}
  .bc-grid{grid-template-columns:repeat(var(--bc-cols,3),var(--bc-w,60mm));gap:3mm;justify-content:start}
  .bc-sticker{width:var(--bc-w,60mm);min-height:var(--bc-h,32mm);border:1px solid #94a3b8;box-sizing:border-box}
}
.cam-stage{position:relative;border-radius:.65rem;overflow:hidden;background:#040d20}
.cam-frame{position:absolute;inset:22% 10%;border:2px solid var(--acc400);border-radius:.5rem;box-shadow:0 0 0 9999px rgba(4,13,32,.35);pointer-events:none}
.cam-frame::after{content:'';position:absolute;left:4%;right:4%;top:50%;height:2px;background:rgba(92,203,255,.75)}
</style>
<div id="cameraModal" class="app-modal-backdrop" onclick="if(event.target===this&&window.closeCameraScanner)closeCameraScanner()">
  <div class="app-modal-window" style="max-width:34rem" role="dialog" aria-modal="true">
    <div class="app-modal-bar">
      <span>📷 مسح الباركود بالكاميرا</span>
      <button type="button" class="btn small ghost" style="color:#fff;border-color:rgba(255,255,255,.3)" onclick="if(window.closeCameraScanner)closeCameraScanner()">✕ إغلاق</button>
    </div>
    <div class="app-modal-body">
      <div class="card" style="margin-bottom:0;text-align:center">
        <select id="camSelect" style="display:none;margin-bottom:.6rem" onchange="if(window.FihristakScanner)FihristakScanner.switchCamera(this.value)"></select>
        <div class="cam-stage">
          <video id="camVideo" autoplay playsinline muted style="width:100%;max-height:18rem;display:block;object-fit:cover"></video>
          <div class="cam-frame"></div>
        </div>
        <p id="camStatus" class="sub" style="margin:.75rem 0 0">وجّه الكاميرا نحو ملصق الباركود…</p>
        <div style="display:flex;gap:.5rem;justify-content:center;flex-wrap:wrap;margin-top:.75rem">
          <label class="btn small secondary" style="margin:0;cursor:pointer">🖼️ اختيار صورة باركود
            <input type="file" id="camFileInput" accept="image/*" hidden onchange="if(this.files[0]&&window.FihristakScanner)FihristakScanner.decodeImageFile(this.files[0])">
          </label>
          <button type="button" class="btn small ghost" onclick="if(window.closeCameraScanner)closeCameraScanner()">إلغاء</button>
        </div>
      </div>
    </div>
  </div>
</div>
<script src="{{ asset('js/barcode-scanner.js') }}" defer></script>
<script>if(localStorage.getItem('fihristak-dark')==='1')document.documentElement.classList.add('dark-pending');</script>
</head><body>
<div id="cameraModal" class="app-modal-backdrop" onclick="if(event.target===this&&window.closeCameraScanner)closeCameraScanner()">
  <div class="app-modal-window" style="max-width:34rem" role="dialog" aria-modal="true">
    <div class="app-modal-bar">
      <span>📷 مسح الباركود بالكاميرا</span>
      <button type="button" class="btn small ghost" style="color:#fff;border-color:rgba(255,255,255,.3)" onclick="if(window.closeCameraScanner)closeCameraScanner()">✕ إغلاق</button>
    </div>
    <div class="app-modal-body">
      <div class="card" style="margin-bottom:0;text-align:center">
        <select id="camSelect" style="display:none;margin-bottom:.6rem" onchange="if(window.FihristakScanner)FihristakScanner.switchCamera(this.value)"></select>
        <div class="cam-stage">
          <video id="camVideo" autoplay playsinline muted style="width:100%;max-height:18rem;display:block;object-fit:cover"></video>
          <div class="cam-frame"></div>
        </div>
        <p id="camStatus" class="sub" style="margin:.75rem 0 0">وجّه الكاميرا نحو ملصق الباركود…</p>
        <div style="display:flex;gap:.5rem;justify-content:center;flex-wrap:wrap;margin-top:.75rem">
          <label class="btn small secondary" style="margin:0;cursor:pointer">🖼️ اختيار صورة باركود
            <input type="file" id="camFileInput" accept="image/*" hidden onchange="if(this.files[0]&&window.FihristakScanner)FihristakScanner.decodeImageFile(this.files[0])">
          </label>
          <button type="button" class="btn small ghost" onclick="if(window.closeCameraScanner)closeCameraScanner()">إلغاء</button>
        </div>
      </div>
    </div>
  </div>
</div>
<script src="{{ asset('js/barcode-scanner.js') }}" defer></script>
<script>if(document.documentElement.classList.contains('dark-pending'))document.body.classList.add('dark');</script>
<header class="topbar"><div class="topbar-in">
<span class="logo-badge">ف</span><div><span class="brand">فهرستك</span><div class="inst">{{ \App\Models\Setting::institutionName() }} — المكتبة المركزية</div></div>
@auth
<span style="margin-inline-start:auto"></span>
<button class="btn small ghost" style="color:#fff;border-color:var(--brand400)" onclick="alert('لا توجد إشعارات جديدة')" title="الإشعارات">🔔</button>
<button class="btn small ghost" style="color:#fff;border-color:var(--brand400)" onclick="toggleDark()" title="الوضع الليلي/النهاري">🌙</button>
<span class="badge">{{ auth()->user()->name }} — {{ auth()->user()->typeLabel() }}</span>
<form method="post" action="{{ route('logout') }}">@csrf<button class="btn small danger">تسجيل الخروج</button></form>
@endauth
</div></header>
@auth
<details class="mobile-nav"><summary>القائمة الرئيسية</summary><nav style="padding:.75rem;background:var(--surface)">@include('layouts.nav')</nav></details>
@endauth
<div class="layout">
@auth<aside class="sidebar"><nav>@include('layouts.nav')
<p class="muted" style="font-size:11px;padding:0 .5rem">فهرستك — فريق برمجيشن برو</p></nav></aside>@endauth
<main>
@if(session('sweep_summary'))<div class="alert warn">{{ session('sweep_summary') }}</div>@endif
@auth @if(auth()->user()->isSuspended())<div class="alert errors">عضويتك موقوفة: {{ auth()->user()->suspension_reason }} — يمكنك الدخول والتصفح ورؤية إعاراتك ومستحقاتك، ولا يمكنك الاستعارة أو الطلب أو التجديد.</div>@endif @endauth
@if(session('success'))<div class="alert success">{{ session('success') }}</div>@endif
@if(session('duplicate_warning'))<div class="alert warn">{{ session('duplicate_warning') }}</div>@endif
@if($errors->any())<div class="alert errors"><ul>@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
@yield('content')</main></div>
<footer>فهرستك — فريق برمجيشن برو · للتواصل: <span dir="ltr">+967 771 403 892</span></footer>
<div id="appModal" class="app-modal-backdrop" onclick="if(event.target===this)closeAppModal()">
  <div class="app-modal-window" role="dialog" aria-modal="true">
    <div class="app-modal-bar">
      <span id="appModalTitle">نافذة فرعية</span>
      <button type="button" class="btn small ghost" style="color:#fff;border-color:rgba(255,255,255,.3)" onclick="closeAppModal()">✕ إغلاق</button>
    </div>
    <div id="appModalBody" class="app-modal-body"></div>
  </div>
</div>
<div id="cameraModal" class="app-modal-backdrop" onclick="if(event.target===this&&window.closeCameraScanner)closeCameraScanner()">
  <div class="app-modal-window" style="max-width:34rem" role="dialog" aria-modal="true">
    <div class="app-modal-bar">
      <span>📷 مسح الباركود بالكاميرا</span>
      <button type="button" class="btn small ghost" style="color:#fff;border-color:rgba(255,255,255,.3)" onclick="if(window.closeCameraScanner)closeCameraScanner()">✕ إغلاق</button>
    </div>
    <div class="app-modal-body">
      <div class="card" style="margin-bottom:0;text-align:center">
        <select id="camSelect" style="display:none;margin-bottom:.6rem" onchange="if(window.FihristakScanner)FihristakScanner.switchCamera(this.value)"></select>
        <div class="cam-stage">
          <video id="camVideo" autoplay playsinline muted style="width:100%;max-height:18rem;display:block;object-fit:cover"></video>
          <div class="cam-frame"></div>
        </div>
        <p id="camStatus" class="sub" style="margin:.75rem 0 0">وجّه الكاميرا نحو ملصق الباركود…</p>
        <div style="display:flex;gap:.5rem;justify-content:center;flex-wrap:wrap;margin-top:.75rem">
          <label class="btn small secondary" style="margin:0;cursor:pointer">🖼️ اختيار صورة باركود
            <input type="file" id="camFileInput" accept="image/*" hidden onchange="if(this.files[0]&&window.FihristakScanner)FihristakScanner.decodeImageFile(this.files[0])">
          </label>
          <button type="button" class="btn small ghost" onclick="if(window.closeCameraScanner)closeCameraScanner()">إلغاء</button>
        </div>
      </div>
    </div>
  </div>
</div>
<script src="{{ asset('js/barcode-scanner.js') }}" defer></script>
<script>
function toggleDark(){document.body.classList.toggle('dark');localStorage.setItem('fihristak-dark',document.body.classList.contains('dark')?'1':'0');}
function openInlineModal(id){ const el=document.getElementById(id); if(el) el.classList.add('open'); }
function closeInlineModal(id){ const el=document.getElementById(id); if(el) el.classList.remove('open'); }
function closeAppModal(){document.getElementById('appModal').classList.remove('open');document.body.classList.remove('app-modal-open');document.getElementById('appModalBody').innerHTML='';}
async function openAppModal(url,title){
  const modal=document.getElementById('appModal'), body=document.getElementById('appModalBody'), ttl=document.getElementById('appModalTitle');
  ttl.textContent=title||'جارٍ التحميل…';
  body.innerHTML='<div class="card">جارٍ التحميل…</div>';
  modal.classList.add('open');
  document.body.classList.add('app-modal-open');
  try{
    const res=await fetch(url,{headers:{'X-Requested-With':'XMLHttpRequest'}});
    const html=await res.text();
    const doc=new DOMParser().parseFromString(html,'text/html');
    const main=doc.querySelector('main');
    if(!main){ window.location.href=url; return; }
    const h1=main.querySelector('h1');
    if(h1) ttl.textContent=h1.textContent.trim();
    body.innerHTML=main.innerHTML;
    body.querySelectorAll('a.btn.ghost').forEach(a=>{
      const t=a.textContent.trim();
      if(t.includes('رجوع')||t.includes('إلغاء')){ a.addEventListener('click',e=>{ e.preventDefault(); closeAppModal(); }); }
    });
  }catch(e){ window.location.href=url; }
}
document.addEventListener('click',e=>{
  const a=e.target.closest('a[data-modal]');
  if(!a || e.metaKey || e.ctrlKey || e.shiftKey) return;
  e.preventDefault();
  openAppModal(a.href, a.getAttribute('title')||a.textContent.trim());
});
document.addEventListener('keydown',e=>{
  if(e.key==='Escape'){ closeAppModal(); if(window.closeCameraScanner)closeCameraScanner(); document.querySelectorAll('.app-modal-backdrop.open').forEach(m=>m.classList.remove('open')); return; }
  if(e.key==='Enter'){
    const inp=e.target.closest('input[data-barcode-input]');
    if(inp){
      e.preventDefault();
      const nextId=inp.dataset.barcodeNext;
      const nextEl=nextId ? document.getElementById(nextId) : null;
      if(nextEl) nextEl.focus();
    }
  }
});
document.addEventListener('submit',e=>{
  const form=e.target;
  if(!form || (form.method||'').toLowerCase()!=='post') return;
  if(e.defaultPrevented) return;
  if(form.dataset.submitting==='1'){ e.preventDefault(); return; }
  form.dataset.submitting='1';
  form.querySelectorAll('button[type="submit"],button:not([type])').forEach(b=>b.disabled=true);
});
</script>
</body></html>
