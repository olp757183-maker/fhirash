<?php
namespace Database\Seeders;
use App\Models\{AuditLog,Authority,Backup,Category,Copy,DamageRecord,Due,Ebook,EbookSection,Loan,LoanPolicy,
 LoanRequest,MemberNotification,OptionItem,Role,Setting,Title,User,WriteOff,LostFoundItem};
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\{Hash,Storage};
/**
 * DEMO DATA ONLY — prototype seed rows (observed in prototype file via inventory)
 * merged with agreed membership scenarios. Merges/deviations documented in README:
 * 14 members (+1 disabled lost-found admin account), Fatima loan due -11d (not -4)
 * and Noura -16d (not -9) so agreed auto-suspension scenarios hold; approved
 * request reserves a real copy (reserved 3 / processing 2 instead of 2/3);
 * no academic-year/levels (owner deletion), no graduates.
 * Reset: php artisan migrate:fresh --seed --seeder=DemoSeeder
 */
class DemoSeeder extends Seeder {
 public function run(): void {
  if(app()->environment('production') && !env('FIHRISTAK_DEMO_SEED'))
    throw new \RuntimeException('بذرة العرض مرفوضة في الإنتاج. عيّن FIHRISTAK_DEMO_SEED=1 فقط في بيئة عرض معلنة.');
  LoanPolicy::ensureDefaults(); OptionItem::ensureDefaults();
  Setting::set('institution_name','جامعة المستقبل (عرض تجريبي)');
  Setting::set('institution_email','library@future.edu.ye');
  Setting::set('institution_phone','+967 771 403 892');
  Setting::set('timezone','Asia/Aden'); Setting::set('currency','ريال');

  // Custom role from prototype: مشرف قسم (view)
  $deptRole=Role::firstOrCreate(['slug'=>'dept-supervisor'],['name'=>'مشرف قسم','level'=>40,
    'permissions'=>['dashboard','books.view','categories.view','members.view','reports.view','lost_found.view','catalogue.view']]);
  LoanPolicy::firstOrCreate(['holder_key'=>'role:'.$deptRole->id],
    ['role_id'=>$deptRole->id,'label'=>'مشرف قسم']+collect(LoanPolicy::defaults()['staff'])->except('label')->all()
    +['auto_suspend_dues'=>true,'auto_suspend_overdue'=>true,'manual_due_amounts'=>[500,1000,2000,5000]]);

  // 14 members: prototype people + dept head; login emails/passwords kept from earlier demo.
  // [name,email,password,type,academic,phone,dept,specialization,subjects,added,status,admin_label]
  $people=[
   ['محمد الأنسي','admin@demo.fihristak','Admin1234','super_admin',null,'771000000','إدارة المكتبة',null,null,'2026-08-01','active','Super Admin'],
   ['سارة العتيبي','librarian@demo.fihristak','Lib12345','librarian',null,'771000009','المكتبة المركزية','إدارة المكتبات',null,'2026-08-15','active','أمين مكتبة'],
   ['رئيس قسم (عرض)','dept@demo.fihristak','Dept1234','department_head',null,'771000012','علوم الحاسوب',null,null,'2026-08-18','active',null],
   ['د. سامي الحداد','doctor@demo.fihristak','Doc12345','doctor',null,'771000006','العلوم','الأحياء الجزيئية',['الأحياء الجزيئية','علم الوراثة'],'2026-08-20','active',null],
   ['د. مريم الشيباني','doctor2@demo.fihristak','Demo1234','doctor',null,'771000007','العلوم','الرياضيات التطبيقية',['التفاضل والتكامل','الجبر الخطي','الإحصاء'],'2026-08-22','active',null],
   ['أ. ليلى المنصوري','doctor3@demo.fihristak','Demo1234','doctor',null,'771000008','الآداب','التاريخ الحديث',['تاريخ الحضارة الإسلامية'],'2026-08-25','active',null],
   ['أحمد محمد الحداد','student@demo.fihristak','Stu12345','student','ST-1001','771000001','العلوم',null,null,'2026-09-01','active',null],
   ['فاطمة علي الشيباني','fatima@demo.fihristak','Demo1234','student','ST-1002','771000002','الطب',null,null,'2026-09-01','active',null],
   ['يوسف الحداد','yusuf@demo.fihristak','Demo1234','student','ST-1006','771000010','علوم الحاسوب',null,null,'2026-09-10','active',null],
   ['نورة خالد القاضي','noura@demo.fihristak','Demo1234','student','ST-1004','771000004','الهندسة',null,null,'2026-09-05','active',null],
   ['محمد سالم العمري','student5@demo.fihristak','Demo1234','student','ST-1003','771000003','العلوم',null,null,'2026-09-03','active',null],
   ['عمر فاروق النعمي','student6@demo.fihristak','Demo1234','student','ST-1005','771000005','الهندسة',null,null,'2026-09-06','disabled',null],
   ['هند عبدالله السقاف','student7@demo.fihristak','Demo1234','student','ST-1007','771000011','الآداب',null,null,'2026-09-12','active',null],
   ['مشرف قسم (عرض)','supervisor@demo.fihristak','Demo1234','custom',null,'771000013','العلوم',null,null,'2026-09-15','active',null],
  ];
  $u=[];
  foreach($people as [$name,$email,$pw,$type,$acad,$phone,$dept,$spec,$subjects,$added,$status,$label]){
    $user=User::updateOrCreate(['email'=>$email],['name'=>$name,'password'=>Hash::make($pw),'user_type'=>$type,
      'role_id'=>$type==='custom'?$deptRole->id:null,'phone'=>$phone,'academic_number'=>$acad,'department'=>$dept,
      'specialization'=>$spec,'subjects'=>$subjects,'status'=>$status,'must_change_password'=>false,'admin_role_label'=>$label]);
    $user->forceFill(['created_at'=>$added.' 09:00:00','updated_at'=>$added.' 09:00:00'])->saveQuietly();
    $u[$email]=$user;
  }
  // +1 disabled admin account from prototype admins list (beyond the 14 members)
  $lost=User::updateOrCreate(['email'=>'lostfound@future.edu.ye'],['name'=>'حساب المفقودات',
    'password'=>Hash::make('Demo1234'),'user_type'=>'librarian','phone'=>'771000014','department'=>'المكتبة المركزية',
    'status'=>'disabled','must_change_password'=>false,'admin_role_label'=>'حساب المفقودات']);
  $lost->forceFill(['created_at'=>'2026-08-20 09:00:00'])->saveQuietly();
  $admin=$u['admin@demo.fihristak']; $sara=$u['librarian@demo.fihristak'];

  // 10 Dewey categories
  $cats=[['000','المعارف العامة','General Knowledge','🌐',6,'الموسوعات والمعارف العامة وعلوم الحاسوب'],
   ['100','الفلسفة وعلم النفس','Philosophy & Psychology','🧠',9,'الفلسفة وعلم النفس والمنطق'],
   ['200','الديانات','Religion','🕌',12,'الدين الإسلامي والديانات المقارنة'],
   ['300','العلوم الاجتماعية','Social Sciences','👥',15,'علم الاجتماع والاقتصاد والقانون والتربية'],
   ['400','اللغات','Languages','🔤',18,'اللغة العربية واللغات الأجنبية'],
   ['500','العلوم','Science','🔬',21,'الرياضيات والفيزياء والكيمياء والأحياء'],
   ['600','العلوم التطبيقية','Applied Sciences','⚙️',24,'الطب والهندسة والتقنية والزراعة'],
   ['700','الفنون والترفيه','Arts & Recreation','🎨',27,'الفنون والموسيقى والرياضة'],
   ['800','الآداب','Literature','📖',30,'الأدب العربي والعالمي والشعر والرواية'],
   ['900','التاريخ والجغرافيا','History & Geography','🗺️',33,'التاريخ والجغرافيا والسير والتراجم']];
  $catByDewey=[];
  foreach($cats as [$dewey,$ar,$en,$icon,$base,$desc])
    $catByDewey[$dewey]=Category::updateOrCreate(['dewey'=>$dewey],
      ['name_ar'=>$ar,'name_en'=>$en,'icon'=>$icon,'base_count'=>$base,'description'=>$desc]);

  // 14 titles / 57 copies with prototype statuses.
  // [title,title_en,author,author_en,code,barcode,isbn,dewey_cat,shelf,dewey,total,avail,status,year,publisher,purchase,replacement,added,acq,acq_from,internal]
  $books=[
   ['مقدمة في علم الأحياء الجزيئي','Introduction to Molecular Biology','د. سامي الحداد','Sami Alhaddad','BK-20261110-10101-2','BC1001','9789770001011','500','A-3','572',4,3,'available',2022,'دار الفكر الجامعي',8500,12000,'2026-11-10','شراء',null,false],
   ['التفاضل والتكامل','Calculus','د. مريم الشيباني','Maryam Alshaibani','BK-20261108-10202-5','BC1002','9789770001028','500','A-1','515',6,0,'loaned',2021,'دار المعرفة',7000,9500,'2026-11-08','شراء',null,false],
   ['أساسيات التشريح البشري','Basics of Human Anatomy','د. خالد العمري','Khaled Alomari','BK-20261105-10303-1','BC1003','9789770001035','600','B-2','611',3,2,'available',2023,'الدار الطبية',15000,20000,'2026-11-05','شراء',null,false],
   ['علم الأدوية السريري','Clinical Pharmacology','د. رنا الحداد','Rana Alhaddad','BK-20261102-10404-8','BC1004','9789770001042','600','D-1','615',2,0,'reserved',2020,'الدار الطبية',18000,24000,'2026-11-02','شراء',null,true],
   ['ميكانيكا الهندسة: الاستاتيكا','Engineering Mechanics: Statics','د. عمر فاروق','Omar Farouk','BK-20261028-10505-3','BC1005','9789770001059','600','C-4','620',5,4,'available',2019,'دار الهندسة',11000,14000,'2026-10-28','شراء',null,false],
   ['تاريخ الحضارة الإسلامية','History of Islamic Civilization','أ. ليلى المنصوري','Laila Almansouri','BK-20261025-10606-9','BC1006','9789770001066','900','F-2','909',3,3,'available',2018,'دار التراث',6000,8000,'2026-10-25','إهداء','د. أحمد الشريف',false],
   ['رواية ظل الياسمين','Shadow of Jasmine','سارة العتيبي','Sara Alotaibi','BK-20261020-10707-4','BC1007','9789770001073','800','E-1','813',2,0,'damaged',2024,'دار الرواية',4500,6000,'2026-10-20','شراء',null,false],
   ['مدخل إلى علم النفس التربوي','Educational Psychology','د. هدى القاضي','Huda Alqadi','BK-20261018-10808-6','BC1008','9789770001080','100','B-5','150',4,1,'loaned',2021,'دار التربية',7200,9800,'2026-10-18','شراء',null,false],
   ['قواعد اللغة العربية المصورة','Illustrated Arabic Grammar','أ. محمد السقاف','Mohammed Alsaggaf','BK-20261015-10909-0','BC1009','9789770001097','400','D-3','415',8,8,'available',2022,'دار اللغة',3800,5000,'2026-10-15','تبرع','جمعية أصدقاء المكتبة',false],
   ['الفيزياء العامة للجامعات','General Physics for Universities','د. سامي الحداد','Sami Alhaddad','BK-20261012-11010-7','BC1010','9789770001103','500','A-2','530',5,0,'lost',2020,'دار الفكر الجامعي',9800,13000,'2026-10-12','شراء',null,false],
   ['الاقتصاد والمجتمع','Economy and Society','د. ناصر الحداد','Nasser Alhaddad','BK-20261010-11111-3','BC1011','9789770001110','300','C-1','330',3,2,'available',2017,'دار المعرفة',5500,7500,'2026-10-10','شراء',null,false],
   ['السيرة النبوية: دراسة تحليلية','Prophetic Biography','د. عبدالله النعمي','Abdullah Alnaami','BK-20261006-11212-9','BC1012','9789770001127','200','B-1','297',4,4,'available',2019,'دار التراث',8000,10500,'2026-10-06','إيداع','د. خالد العمري',false],
   ['الذكاء الاصطناعي وتطبيقاته','Artificial Intelligence and Its Applications','د. مريم الشيباني','Maryam Alshaibani','BK-20261003-11313-5','BC1013','9789770001134','000','A-5','006',6,5,'available',2025,'دار التقنية',12500,16000,'2026-10-03','شراء',null,false],
   ['فن الخط العربي','The Art of Arabic Calligraphy','أ. يوسف الحداد','Yousef Alhaddad','BK-20260929-11414-1','BC1014','9789770001141','700','E-3','745',2,1,'loaned',2016,'دار الفنون',9000,11500,'2026-09-29','تبادل','مكتبة جامعة صنعاء',false],
  ];
  $titles=[];
  foreach($books as $b){
    [$t,$ten,$a,$aen,$code,$bc,$isbn,$cat,$shelf,$dewey,$total,$avail,$status,$year,$pub,$pur,$rep,$added,$acq,$from,$internal]=$b;
    $title=Title::updateOrCreate(['barcode'=>$bc],['title'=>$t,'title_en'=>$ten,'author'=>$a,'author_en'=>$aen,
      'code'=>$code,'isbn'=>$isbn,'category_id'=>$catByDewey[$cat]->id,'shelf'=>$shelf,'dewey_code'=>$dewey,
      'publish_year'=>$year,'publisher'=>$pub,'purchase_price'=>$pur,'replacement_price'=>$rep,'status'=>$status,
      'internal_only'=>$internal,'acq_source'=>$acq,'acq_from'=>$from]);
    $title->forceFill(['created_at'=>$added.' 09:00:00','updated_at'=>$added.' 09:00:00'])->saveQuietly();
    $titles[$bc]=$title;
    Authority::firstOrCreate(['type'=>'author','name'=>$a],['name_en'=>$aen,'status'=>'approved']);
    Authority::firstOrCreate(['type'=>'publisher','name'=>$pub],['status'=>'approved']);
    // copies with prototype status distribution (active-loan copy first where loaned)
    $seq=['BC1001'=>['loaned','available','available','available'],
      'BC1008'=>['loaned','available','loaned','loaned'],
      'BC1011'=>['loaned','available','available'],'BC1014'=>['loaned','available']][$bc]??null;
    for($i=1;$i<=$total;$i++){
      $st=$seq[$i-1]??($i<=$avail?'available':match($status){'loaned'=>'loaned','reserved'=>'reserved','damaged'=>'damaged',
        'lost'=>'lost',default=>'processing'});
      Copy::updateOrCreate(['barcode'=>$bc.'-'.str_pad((string)$i,2,'0',STR_PAD_LEFT)],
        ['title_id'=>$title->id,'status'=>$st,'shelf'=>$shelf]);
    }
  }
  $copy=fn(string $bc)=>Copy::where('barcode',$bc)->first();

  // Loans (prototype 10 records incl. requests; Fatima/Noura due dates merged, see header)
  $loan=function(User $user,string $bc,string $copyBc,string $ticket,int $loanedAgo,int $dueIn,string $holder,int $days,int $renewals,string $status='active',?int $returnedAgo=null) use($titles,$copy){
    if(Loan::where('ticket_number',$ticket)->exists()) return Loan::where('ticket_number',$ticket)->first();
    $c=$copy($copyBc);
    if($status==='active') $c->update(['status'=>'loaned']);
    return Loan::create(['user_id'=>$user->id,'title_id'=>$titles[$bc]->id,'copy_id'=>$c->id,'ticket_number'=>$ticket,
      'status'=>$status,'loaned_at'=>now()->subDays($loanedAgo),'due_at'=>now()->addDays($dueIn)->endOfDay(),
      'returned_at'=>$returnedAgo===null?null:now()->subDays($returnedAgo),
      'policy_holder'=>$holder,'policy_loan_days'=>$days,'policy_renewals'=>$renewals,
      'policy_grace_days'=>0,'policy_daily_fine'=>100,'source'=>'عرض تجريبي']);
  };
  $ahmed=$u['student@demo.fihristak']; $fatima=$u['fatima@demo.fihristak']; $yusuf=$u['yusuf@demo.fihristak'];
  $noura=$u['noura@demo.fihristak']; $sami=$u['doctor@demo.fihristak'];
  $loan($ahmed,'BC1002','BC1002-01','TKT-00017',3,11,'student',7,1);
  $loan($ahmed,'BC1008','BC1008-01','TKT-00018',7,7,'student',7,1);
  $loan($fatima,'BC1001','BC1001-01','TKT-00013',18,-11,'student',7,1); // merged: overdue 11d
  $loan($noura,'BC1014','BC1014-01','TKT-00011',23,-16,'student',7,1); // merged: overdue 16d
  $loan($u['student7@demo.fihristak'],'BC1006','BC1006-01','TKT-00009',16,-2,'student',7,1,'returned',2);
  $loan($sami,'BC1011','BC1011-01','TKT-00016',5,9,'doctor',14,2);
  $loan($sami,'BC1012','BC1012-01','TKT-00007',25,-11,'doctor',14,2,'returned',12);
  // Requests: Yusuf pending (sweep cancels), Mohammed approved+reserved, Omar rejected
  if(!LoanRequest::where('ticket_number','TKT-00019')->exists())
    LoanRequest::create(['user_id'=>$yusuf->id,'title_id'=>$titles['BC1003']->id,'status'=>'pending','ticket_number'=>'TKT-00019']);
  if(!LoanRequest::where('ticket_number','TKT-00020')->exists()){
    $reserved=$copy('BC1013-06'); $reserved->update(['status'=>'reserved']);
    LoanRequest::create(['user_id'=>$u['student5@demo.fihristak']->id,'title_id'=>$titles['BC1013']->id,
      'copy_id'=>$reserved->id,'status'=>'approved','approved_by'=>$sara->id,'approved_at'=>now()->subDay(),'ticket_number'=>'TKT-00020']);
  }
  if(!LoanRequest::where('ticket_number','TKT-00015')->exists())
    LoanRequest::create(['user_id'=>$u['student6@demo.fihristak']->id,'title_id'=>$titles['BC1009']->id,
      'status'=>'rejected','cancelled_reason'=>'الحساب محظور لوجود مستحقات سابقة','ticket_number'=>'TKT-00015']);

  // Dues + damage (prototype: open 19000, settled 300, waived 200)
  $due=function(User $user,string $bc,string $type,int $amount,string $status,int $daysAgo,?int $settledAgo=null) use($titles,$sara,$admin){
    $existing=Due::where('user_id',$user->id)->where('title_id',$titles[$bc]->id)->where('type',$type)->where('amount',$amount)->first();
    if($existing) return $existing;
    $d=Due::create(['user_id'=>$user->id,'title_id'=>$titles[$bc]->id,'type'=>$type,'amount'=>$amount,'status'=>$status,
      'reason'=>['damage'=>'تلف كتاب (عرض تجريبي)','lost'=>'فقد كتاب (عرض تجريبي)','late'=>'غرامة تأخير (عرض تجريبي)'][$type]??'عرض',
      'created_by'=>$sara->id,'settlement_mode'=>$status==='settled'?'collect':($status==='waived'?'waive':null),
      'settled_by'=>$status==='open'?null:($status==='waived'?$admin->id:$sara->id),
      'settled_at'=>$settledAgo===null?null:now()->subDays($settledAgo)]);
    $d->forceFill(['created_at'=>now()->subDays($daysAgo)])->saveQuietly();
    return $d;
  };
  $due1=$due($fatima,'BC1007','damage',6000,'open',6);
  $due2=$due($yusuf,'BC1010','lost',13000,'open',10);
  $due($noura,'BC1014','late',300,'settled',12,1);
  $due($u['student5@demo.fihristak'],'BC1011','late',200,'waived',20,19);
  if(!DamageRecord::where('user_id',$fatima->id)->exists())
    DamageRecord::create(['user_id'=>$fatima->id,'title_id'=>$titles['BC1007']->id,'copy_id'=>$copy('BC1007-01')->id,
      'due_id'=>$due1->id,'kind'=>'damaged','status'=>'processing','recorded_by'=>$sara->id]);
  if(!DamageRecord::where('user_id',$yusuf->id)->exists())
    DamageRecord::create(['user_id'=>$yusuf->id,'title_id'=>$titles['BC1010']->id,'copy_id'=>$copy('BC1010-01')->id,
      'due_id'=>$due2->id,'kind'=>'lost','status'=>'processing','recorded_by'=>$sara->id]);
  // Fatima auto-suspended (both thresholds); Yusuf/Noura left for first-login sweep.
  if(!$fatima->isSuspended()){
    $fatima->forceFill(['suspended_at'=>now()->subDays(4),
      'suspension_reason'=>'إيقاف تلقائي: تجاوز عتبة المستحقات (5000) وتجاوز عتبة التأخير (7 أيام)',
      'suspension_cause'=>'both'])->save();
    MemberNotification::send($fatima,'إيقاف عضوية','أُوقفت عضويتك تلقائيًا لتجاوز عتبتي المستحقات والتأخير. راجع مستحقاتك في صفحتك.');
  }
  // Historical write-offs (no copy link, as prototype)
  foreach([['موسوعة المعارف العامة — طبعة 2005',2,'تقادم الطبعة ووجود طبعة أحدث','تقادم الطبعة وتلف الأغلفة',30],
           ['أطلس التشريح المصور — نسخ متضررة بالماء',1,'تلف كامل — حريق أو تسرب مياه','تلف كامل بسبب تسرب مياه في المخزن',45]] as [$label,$n,$reason,$detail,$ago]){
    if(!WriteOff::where('title_label',$label)->exists()){
      $wo=WriteOff::create(['title_label'=>$label,'copies_count'=>$n,'previous_status'=>'تالفة',
        'reason'=>$reason,'detail'=>$detail,'decided_by'=>$sara->id]);
      $wo->forceFill(['created_at'=>now()->subDays($ago)])->saveQuietly();
    }
  }
  // Lost & found 7
  $lf=[['محفظة جلدية بنية','بداخلها بطاقة جامعية ونقود — وصف محجوب جزئيًا','قاعة المطالعة الرئيسية — طاولة 12',2,'waiting',null,null,'تُحفظ في خزنة الاستقبال؛ التحقق بوصف المحتويات.'],
   ['نظارة طبية بإطار أسود','في علبة رمادية','مكتب الاستعارات — شباك الإرجاع',4,'waiting',null,null,''],
   ['ذاكرة USB سوداء 32GB','ذاكرة تخزين سوداء','معمل الحاسوب — جهاز رقم 7',1,'waiting',null,null,'لم تُفتح ملفاتها حفاظًا على الخصوصية.'],
   ['دفتر ملاحظات أزرق','ملاحظات مادة الأحياء الجزيئية','قاعة الدراسة الجماعية — الدور الثاني',9,'delivered','أحمد محمد الحداد',7,'سُلّم بعد التحقق من الاسم داخل الدفتر.'],
   ['سماعات أذن لاسلكية بيضاء','خدش بسيط على العلبة','بهو المكتبة — مقاعد الانتظار',12,'delivered','فاطمة علي الشيباني',10,''],
   ['مظلة سوداء قابلة للطي','مظلة سوداء صغيرة','مدخل المكتبة الرئيسي',45,'archived',null,null,'أُرشفت بعد 30 يومًا دون مطالبة.'],
   ['بطاقة جامعية','الاسم محجوب','قسم المراجع — رف 300',38,'archived',null,null,'أُرشفت؛ تُسلَّم لشؤون الطلاب عند الطلب.']];
  foreach($lf as [$name,$desc,$place,$ago,$status,$recipient,$delAgo,$notes]){
    if(!LostFoundItem::where('name',$name)->exists())
      LostFoundItem::create(['name'=>$name,'description'=>$desc,'found_place'=>$place,
        'found_at'=>now()->subDays($ago)->toDateString(),'status'=>$status,'recipient_name'=>$recipient,
        'delivered_at'=>$delAgo?now()->subDays($delAgo)->toDateString():null,'notes'=>$notes,'recorded_by'=>$sara->id]);
  }
  // Digital library: 5 sections (1 hidden), 7 ebooks (demo rows, no PDF files)
  $sections=[];
  foreach([['العلوم والتقنية',false],['الآداب والرواية',false],['الدين والتراث',false],
           ['لغة عربية وآداب',false],['أرشيف داخلي — مسودات',true]] as $i=>[$name,$hidden])
    $sections[$i]=EbookSection::updateOrCreate(['name'=>$name],['sort_order'=>$i,'hidden'=>$hidden]);
  $ebooks=[['الذكاء الاصطناعي: مدخل حديث','د. مريم الشيباني',0,320,'both',$sara],
   ['أساسيات علم الأحياء الجزيئي (PDF)','د. سامي الحداد',0,210,'read',$sara],
   ['ظل الياسمين — رواية','سارة العتيبي',1,180,'download',$admin],
   ['مختارات من الشعر العربي','أ. ليلى المنصوري',1,140,'both',$sara],
   ['السيرة النبوية — دراسة مختصرة','د. عبدالله النعمي',2,260,'both',$admin],
   ['قواعد اللغة العربية المصورة','أ. محمد السقاف',3,64,'read',$sara],
   ['مسودة فهرس المخطوطات (داخلي)','إدارة المكتبة',4,40,'read',$admin]];
  foreach($ebooks as [$t,$a,$sec,$pages,$access,$by]){
    $e=Ebook::updateOrCreate(['title'=>$t],['author'=>$a,'section_id'=>$sections[$sec]->id,'pages'=>$pages,
      'access_mode'=>$access,'added_by'=>$by->id]);
    $e->forceFill(['created_at'=>'2026-11-01 09:00:00'])->saveQuietly();
  }
  // Activity log seed (8, prototype)
  if(AuditLog::count()===0){
    $acts=[[$sara,'due.settled',['member'=>'fatima@demo.fihristak','note'=>'تسوية مستحق تلف فاطمة (عرض)'],0],
     [$admin,'auth.login',[],0],[$sara,'loan.returned',['member'=>'student@demo.fihristak','title'=>'مقدمة في علم الأحياء'],1],
     [$sara,'loan.created',['member'=>'doctor@demo.fihristak','title'=>'الاقتصاد والمجتمع'],1],
     [$admin,'book.created',['title'=>'رواية ظل الياسمين'],1],
     [$sara,'account.created',['member'=>'student7@demo.fihristak'],2],
     [$admin,'backup.created',[],2],[$admin,'settings.updated',['note'=>'سياسة الاستعارة'],4]];
    foreach($acts as [$actor,$action,$details,$ago]){
      $log=AuditLog::create(['actor_id'=>$actor->id,'action'=>$action,'details'=>$details]);
      $log->forceFill(['created_at'=>now()->subDays($ago)])->saveQuietly();
    }
  }
  // Two labelled demo backup exports (real files)
  if(Backup::count()===0){
    foreach([[2,'يدوية'],[9,'تلقائية (مجدولة)']] as [$ago,$kind]){
      $name='fihristak-backup-demo-'.$ago.'d.json';
      $json=json_encode(['demo'=>true,'kind'=>$kind,'exported_at'=>now()->subDays($ago)->toIso8601String(),
        'note'=>'نسخة عرض تجريبية؛ النسخ الحقيقية تُنشأ من الإعدادات'],JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT);
      Storage::disk('local')->put('backups/'.$name,$json);
      $b=Backup::create(['name'=>$name,'path'=>'backups/'.$name,'size_bytes'=>strlen($json),'created_by'=>$admin->id]);
      $b->forceFill(['created_at'=>now()->subDays($ago)])->saveQuietly();
    }
  }
 }
}
