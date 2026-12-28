@extends('layouts.app')@section('title','الإعدادات')@section('content')
<h1>الإعدادات</h1>
<div>@foreach(['institution'=>'بيانات المؤسسة','policy'=>'سياسة الاستعارة','customize'=>'تخصيص المؤسسة','roles'=>'منشئ الأدوار','backup'=>'النسخ الاحتياطي'] as $k=>$v)
<a class="chip {{ $tab===$k?'active':'' }}" href="{{ route('settings.index',['tab'=>$k]) }}">{{ $v }}</a>@endforeach</div>
@if($tab==='institution')
<div class="card"><h2>بيانات المؤسسة</h2>
<form method="post" action="{{ route('settings.update') }}">@csrf<div class="grid2">
<div><label>اسم المؤسسة</label><input name="institution_name" required value="{{ $institution['name'] }}" placeholder="جامعة المستقبل">
<p class="muted">الافتراضي «جامعة المستقبل»؛ ينعكس الاسم في الشريط العلوي والدخول واللوحة.</p></div>
<div><label>بريد المكتبة</label><input name="institution_email" type="email" dir="ltr" value="{{ $institution['email'] }}"></div>
<div><label>هاتف التواصل</label><input name="institution_phone" dir="ltr" value="{{ $institution['phone'] }}"></div>
<div><label>العنوان</label><input name="institution_address" value="{{ $institution['address'] }}" placeholder="المدينة — الحي — الشارع"></div>
<div><label>الموقع الإلكتروني</label><input name="institution_website" dir="ltr" value="{{ $institution['website'] }}" placeholder="https://…"></div>
<div><label>المنطقة الزمنية للمؤسسة</label><input name="timezone" dir="ltr" value="{{ $institution['timezone'] }}"></div>
<div><label>العملة</label><input name="currency" value="{{ $institution['currency'] }}"></div>
</div><p><button class="btn">حفظ البيانات</button></p></form>
<p class="muted">الوضع الليلي: زر القمر في الشريط العلوي (كما في النموذج) ويُحفظ في متصفحك.</p></div>
@elseif($tab==='policy')
<div class="card" style="max-width:48rem"><h2>سياسة الاستعارة — كل حاملي السياسة</h2>
<p class="sub">تطبق على الإعارات الجديدة فقط؛ الإعارات القائمة تحتفظ بشروطها المنسوخة. إطفاء مفتاح إيقاف لا يرفع إيقافًا قائمًا؛ الرفع قرار بشري موثق.</p>
<p class="muted">الموقوفون الآن: {{ $breakdown['total'] }} فريدًا (مستحقات فقط {{ $breakdown['dues'] }}، تأخير فقط {{ $breakdown['overdue'] }}، كلاهما {{ $breakdown['both'] }}، يدوي {{ $breakdown['manual'] }})</p>
@foreach($policies as $p)<form method="post" action="{{ route('policies.update',$p) }}">@csrf
<h3>{{ $p->label }} <span class="muted mono" dir="ltr">({{ $p->holder_key }})</span></h3><div class="grid3">
<div><label>مدة الاستعارة (يوم) *</label><input type="number" name="loan_days" min="1" required value="{{ $p->loan_days }}"></div>
<div><label>الحد الأقصى للكتب لكل عضو *</label><input type="number" name="max_books" min="0" required value="{{ $p->max_books }}"></div>
<div><label>غرامة التأخير اليومية *</label><input type="number" name="daily_fine" min="0" required value="{{ $p->daily_fine }}"></div>
<div><label>التجديدات</label><input type="number" name="renewals" min="0" required value="{{ $p->renewals }}"></div>
<div><label>أيام السماح</label><input type="number" name="grace_days" min="0" required value="{{ $p->grace_days }}"></div>
<div><label>عتبة مستحقات الإيقاف التلقائي</label><input type="number" name="dues_threshold" min="0" value="{{ $p->dues_threshold }}"></div>
<div><label>عتبة أيام تأخير الإيقاف</label><input type="number" name="overdue_days_threshold" min="0" value="{{ $p->overdue_days_threshold }}"></div>
<div><label>مبالغ المستحق اليدوي</label><input name="manual_due_amounts" dir="ltr" value="{{ implode(',', $p->manual_due_amounts??[]) }}"></div>
<div><label style="font-weight:400"><input type="checkbox" name="auto_suspend_dues" value="1" style="width:auto" @checked($p->auto_suspend_dues)> إيقاف تلقائي بالمستحقات</label>
<label style="font-weight:400"><input type="checkbox" name="auto_suspend_overdue" value="1" style="width:auto" @checked($p->auto_suspend_overdue)> إيقاف تلقائي بالتأخير</label></div>
</div><p><button class="btn small">حفظ سياسة {{ $p->label }}</button></p></form><hr>@endforeach</div>
@elseif($tab==='customize')
<div class="grid2">
<div class="card"><h2>قوائم الخيارات المرنة</h2>
@foreach($optionLists as $key=>$list)<h3>{{ $list['label'] }} <span class="muted">— تُستخدم في: {{ $list['used_in'] }}</span></h3>
@foreach($list['items'] as $item)<div class="drow"><span class="badge b-sky">{{ $item->value }}</span>
<span><details style="display:inline"><summary class="btn small ghost">إعادة تسمية</summary>
<form method="post" action="{{ route('settings.options.rename',$item) }}" class="row">@csrf
<div><input name="value" required value="{{ $item->value }}"></div><div style="flex:0"><button class="btn small">حفظ</button></div></form></details>
<form method="post" action="{{ route('settings.options.destroy',$item) }}" style="display:inline"
onsubmit="return confirm('حذف «{{ $item->value }}» من القائمة؟')">@csrf @method('DELETE')
<button class="btn small danger">حذف</button></form></span></div>@endforeach
<form method="post" action="{{ route('settings.options.store') }}" class="row">@csrf
<input type="hidden" name="list_key" value="{{ $key }}">
<div><input name="value" required placeholder="عنصر جديد في «{{ $list['label'] }}»…"></div>
<div style="flex:0"><button class="btn small">إضافة</button></div></form><hr>@endforeach
<p class="muted">قائمة «الفصول الدراسية» في النموذج كانت مرتبطة بوحدة السنة الدراسية المحذوفة بقرار المالك، فلم تُبنَ.</p></div>
<div class="card"><h2>الحقول المخصصة</h2>
<p><a class="btn" href="{{ route('books.fields') }}">الحقول المخصصة للكتب ({{ $bookFields->count() }})</a></p>
<p><a class="btn secondary" href="{{ route('custom_fields.index') }}">الحقول المخصصة للمستخدمين</a></p>
<p class="muted">الحقول تظهر فورًا في النماذج والجداول والتفاصيل بحسب نوعها.</p></div>
<div class="card" style="grid-column:1/-1"><h2>إعدادات ملصقات الباركود والطباعة</h2>
<p class="sub">مقاس الملصق وعدد الملصقات في الصفحة لضمان طباعة صفحة كاملة بلا قص.</p>
<form method="post" action="{{ route('settings.labels.update') }}">@csrf
<div class="grid four">
<div><label>عرض الملصق (مم)</label><input type="number" name="label_width_mm" min="30" max="120" required value="{{ $labelCfg['width'] }}"></div>
<div><label>ارتفاع الملصق (مم)</label><input type="number" name="label_height_mm" min="20" max="80" required value="{{ $labelCfg['height'] }}"></div>
<div><label>عدد الملصقات في الصف</label><input type="number" name="labels_per_row" min="1" max="6" required value="{{ $labelCfg['per_row'] }}"></div>
<div><label>عدد الملصقات في الصفحة</label><input type="number" name="labels_per_page" min="1" max="60" required value="{{ $labelCfg['per_page'] }}"></div>
</div>
<p style="margin-bottom:0"><button class="btn small">حفظ إعدادات الملصقات</button></p></form></div>
</div>
@elseif($tab==='roles')
<div class="card"><h2>منشئ الأدوار</h2>
<p class="sub">الأدوار المخصصة لا تصل أبدًا إلى وحدتي المسؤولين والإعدادات، وتعتمد على الصلاحيات الممنوحة فقط،
وسياسة إعارتها قالب يُنسخ ويُحرَّر عند الإنشاء ثم يستقل (الهجين).</p>
<div class="cats-grid">
@foreach(['Super Admin'=>'صلاحية كاملة على المؤسسة كلها','أمين مكتبة'=>'الكتب والاستعارات والمستخدمون في المكتبة المركزية',
'دكتور'=>'يستعير ويرجع مثل الطالب تمامًا، وله بوابة خاصة بمواده واستعاراته','طالب'=>'تصفح وطلب استعارة ومتابعة كتبه'] as $n=>$d)
<div class="card"><strong>{{ $n }}</strong> <span class="badge">دور نظامي — للعرض فقط</span><p class="muted">{{ $d }}</p></div>@endforeach
@foreach($roles as $r)<div class="card"><strong>{{ $r->name }}</strong>
<span class="badge" style="background:#fef9c3;color:#854d0e">دور مخصص</span>
<p class="muted">{{ $r->users_count }} حساب — {{ count($r->permissions??[]) }} صلاحية</p>
<p>{{ collect($r->permissions??[])->map(fn($p)=>\App\Models\Role::PERMISSIONS[$p]??$p)->implode('، ') }}</p>
<details><summary class="btn small secondary">تحرير</summary>
<form method="post" action="{{ route('roles.update',$r) }}">@csrf
<label>اسم الدور *</label><input name="name" required value="{{ $r->name }}">
<label>الصلاحيات — الوحدات المرئية لهذا الدور</label>
@foreach(\App\Models\Role::PERMISSIONS as $k=>$v)<label style="font-weight:400">
<input type="checkbox" name="permissions[]" value="{{ $k }}" style="width:auto" @checked(in_array($k,$r->permissions??[]))> {{ $v }}</label>@endforeach
<button class="btn small">حفظ التعديلات</button></form></details>
<form method="post" action="{{ route('roles.destroy',$r) }}" onsubmit="return confirm('حذف الدور «{{ $r->name }}»؟')">@csrf @method('DELETE')
<button class="btn small danger">حذف</button></form></div>@endforeach
</div>
<p><a class="btn" href="{{ route('roles.index') }}">إنشاء دور مخصص جديد</a></p></div>
@else
<div class="card" style="max-width:42rem"><h2>النسخ الاحتياطي</h2>
<p class="sub">نسخة حقيقية: تصدير JSON لكل جداول النظام (بلا كلمات مرور) يُحفظ على الخادم ويمكن تنزيله.
الاستعادة لا تُنفَّذ من الواجهة حمايةً للبيانات — تتم يدويًا من ملف التصدير عند الحاجة.</p>
<form method="post" action="{{ route('settings.backups.store') }}">@csrf
<button class="btn">إنشاء نسخة احتياطية</button></form>
@foreach($backups as $b)<div class="drow"><span><span class="mono" dir="ltr">{{ $b->created_at->format('Y-m-d H:i') }}</span>
<br><span class="muted">الحجم {{ round($b->size_bytes/1024,1) }}KB • بواسطة {{ $b->creator?->name }}</span></span>
<a class="btn small secondary" href="{{ route('settings.backups.download',$b) }}">تنزيل</a></div>@endforeach
@if($backups->isEmpty())<p class="muted">لا نسخ احتياطية بعد.</p>@endif</div>
@endif
@endsection
