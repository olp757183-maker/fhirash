<?php
namespace Tests\Feature;
use App\Models\{AuditLog,Copy,Due,Loan,LoanPolicy,LoanRequest,MemberNotification,Role,Setting,Title,User};
use App\Services\{DuesService,EligibilityService,LoanService,SuspensionService,SweepService};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;
class Slice2MembersTest extends TestCase {
 use RefreshDatabase;
 protected function setUp(): void { parent::setUp(); LoanPolicy::ensureDefaults(); Setting::set('timezone','Asia/Aden'); }
 private function admin(): User { return User::factory()->create(['user_type'=>'super_admin','academic_number'=>null]); }
 private function librarian(): User { return User::factory()->create(['user_type'=>'librarian','academic_number'=>null]); }
 private function student(array $o=[]): User { return User::factory()->create(array_merge(['user_type'=>'student'],$o)); }
 private function titleWithCopies(int $n=2,string $prefix='BC'): Title {
   $t=Title::create(['title'=>'كتاب '.$prefix,'author'=>'مؤلف']);
   for($i=1;$i<=$n;$i++) Copy::create(['title_id'=>$t->id,'barcode'=>$prefix.'-0'.$i,'status'=>'available']);
   return $t;
 }
 private function loan(User $u,Title $t,int $dueDaysFromNow=7,array $o=[]): Loan {
   $copy=$t->availableCopies()->first() ?? $t->copies()->first();
   $copy->update(['status'=>'loaned']);
   return Loan::create(array_merge(['user_id'=>$u->id,'title_id'=>$t->id,'copy_id'=>$copy->id,
     'ticket_number'=>'TKT-'.uniqid(),'status'=>'active','loaned_at'=>now()->subDays(7),
     'due_at'=>now()->addDays($dueDaysFromNow)->endOfDay(),'policy_holder'=>LoanPolicy::holderKeyFor($u),
     'policy_loan_days'=>7,'policy_renewals'=>1,'policy_grace_days'=>0,'policy_daily_fine'=>100],$o));
 }

 public function test_policy_defaults_per_type(): void {
   $this->assertSame(3,$this->student()->policy()->max_books);
   $this->assertSame(7,$this->student()->policy()->loan_days);
   $doctor=User::factory()->create(['user_type'=>'doctor','academic_number'=>null]);
   $this->assertSame([5,14,2],[$doctor->policy()->max_books,$doctor->policy()->loan_days,$doctor->policy()->renewals]);
   $this->assertSame(0,$doctor->policy()->grace_days);
 }
 public function test_suspended_logs_in_sees_reason_cannot_request_or_renew(): void {
   $lib=$this->librarian(); $s=$this->student(['password'=>Hash::make('Password1234')]);
   $t=$this->titleWithCopies(); $loan=$this->loan($s,$t);
   app(SuspensionService::class)->suspend($s,'سبب مكتوب','manual',$lib);
   $this->post('/login',['email'=>$s->email,'password'=>'Password1234'])->assertRedirect(route('catalogue.index'));
   $this->get('/catalogue')->assertOk()->assertSee('عضويتك موقوفة');
   $this->get('/dashboard')->assertForbidden();
   $this->get('/members/'.$s->id)->assertOk()->assertSee('سبب مكتوب');
   $t2=$this->titleWithCopies(1,'BD');
   $this->post('/catalogue/'.$t2->id.'/request')->assertSessionHasErrors('eligibility');
   $this->post('/loans/'.$loan->id.'/renew')->assertSessionHasErrors('renewal');
   $this->assertDatabaseHas('audit_logs',['action'=>'loan.renewal_blocked']);
 }
 public function test_friend_rule_suspend_cancels_pending_and_approved_frees_copy_notifies(): void {
   $lib=$this->librarian(); $s=$this->student();
   $t1=$this->titleWithCopies(2,'BA'); $t2=$this->titleWithCopies(1,'BB');
   $pending=LoanRequest::create(['user_id'=>$s->id,'title_id'=>$t1->id,'status'=>'pending']);
   $approved=app(LoanService::class)->request($s,$t2);
   app(LoanService::class)->approve($lib,$approved);
   $reservedCopy=$approved->fresh()->copy; $this->assertSame('reserved',$reservedCopy->status);
   $active=$this->loan($s,$t1);
   Due::create(['user_id'=>$s->id,'type'=>'manual','amount'=>500,'status'=>'open','created_by'=>$lib->id]);
   $this->actingAs($lib)->post('/members/'.$s->id.'/suspend',['reason'=>'تأخير متكرر'])->assertRedirect();
   $this->assertSame('cancelled',$pending->fresh()->status);
   $this->assertSame('cancelled',$approved->fresh()->status);
   $this->assertSame('available',$reservedCopy->fresh()->status);
   $this->assertSame('active',$active->fresh()->status);
   $this->assertSame('open',Due::first()->status);
   $note=MemberNotification::where('user_id',$s->id)->latest('id')->first();
   $this->assertStringContainsString('تأخير متكرر',$note->body);
   $this->assertStringContainsString($t2->title,$note->body);
   // after lift, re-request from scratch works, old stays cancelled
   app(SuspensionService::class)->lift($s->fresh());
   $this->actingAs($s)->post('/catalogue/'.$t2->id.'/request')->assertRedirect();
   $this->assertSame('cancelled',$approved->fresh()->status);
 }
 public function test_disable_also_cancels_requests(): void {
   $admin=$this->admin(); $s=$this->student(); $t=$this->titleWithCopies();
   $req=LoanRequest::create(['user_id'=>$s->id,'title_id'=>$t->id,'status'=>'pending']);
   $this->actingAs($admin)->post('/accounts/'.$s->id.'/disable')->assertRedirect();
   $this->assertSame('cancelled',$req->fresh()->status);
 }
 public function test_custom_role_hybrid_template_copied_then_independent_max_zero(): void {
   $admin=$this->admin();
   $this->actingAs($admin)->post('/roles',['name'=>'أمين مخزن','level'=>20,'permissions'=>[],
     'policy_template'=>'doctor','max_books'=>2,'loan_days'=>32])->assertRedirect();
   $role=Role::where('name','أمين مخزن')->first();
   $policy=LoanPolicy::where('holder_key','role:'.$role->id)->first();
   $this->assertSame([2,32,2],[$policy->max_books,$policy->loan_days,$policy->renewals]);
   // editing doctor policy does not touch role policy, and vice versa
   LoanPolicy::where('holder_key','doctor')->update(['max_books'=>9]);
   $this->assertSame(2,$policy->fresh()->max_books);
   $member=User::factory()->create(['user_type'=>'custom','role_id'=>$role->id,'academic_number'=>null]);
   $this->assertSame(2,$member->policy()->max_books);
   // zero-module role: catalogue + own profile only
   $this->actingAs($member)->get('/catalogue')->assertOk();
   $this->actingAs($member)->get('/members/'.$member->id)->assertOk();
   $this->actingAs($member)->get('/members')->assertForbidden();
   // max 0 = no borrowing, clear message
   $policy->update(['max_books'=>0]);
   $t=$this->titleWithCopies();
   $r=app(EligibilityService::class)->check($member->fresh(),'borrow',$t);
   $this->assertFalse($r['allowed']);
   $this->assertStringContainsString('بلا صلاحية إعارة',implode(' ',$r['reasons']));
   // role creation audit includes permission list
   $log=AuditLog::where('action','role.created')->latest()->first();
   $this->assertArrayHasKey('permissions',$log->details);
 }
 public function test_policy_edit_non_retroactive_and_audited(): void {
   $admin=$this->admin(); $s=$this->student(); $t=$this->titleWithCopies();
   $loan=app(LoanService::class)->directLend($s,$t->availableCopies()->first());
   $this->assertSame(7,$loan->policy_loan_days);
   $policy=LoanPolicy::where('holder_key','student')->first();
   $this->actingAs($admin)->post('/policies/'.$policy->id,['max_books'=>3,'loan_days'=>21,'renewals'=>3,
     'grace_days'=>2,'daily_fine'=>50,'auto_suspend_dues'=>1,'dues_threshold'=>5000,
     'auto_suspend_overdue'=>1,'overdue_days_threshold'=>7,'manual_due_amounts'=>'500,1000'])->assertRedirect();
   $this->assertSame(7,$loan->fresh()->policy_loan_days);
   $log=AuditLog::where('action','policy.updated')->latest()->first();
   $this->assertSame($admin->id,$log->actor_id);
   $this->assertSame(7,$log->details['before']['loan_days']);
   $this->assertSame(21,$log->details['after']['loan_days']);
 }
 public function test_auto_suspension_dues_and_overdue_and_summary_and_idempotent(): void {
   $lib=$this->librarian();
   $yusuf=$this->student(['name'=>'يوسف الحداد']);
   Due::create(['user_id'=>$yusuf->id,'type'=>'manual','amount'=>13000,'status'=>'open','created_by'=>$lib->id]);
   $t=$this->titleWithCopies(); LoanRequest::create(['user_id'=>$yusuf->id,'title_id'=>$t->id,'status'=>'pending']);
   $noura=$this->student(['name'=>'نورة خالد القاضي']);
   $this->loan($noura,$this->titleWithCopies(1,'BN'),-16);
   $summary=app(SweepService::class)->sweepAll();
   $this->assertCount(2,$summary['suspended']);
   $this->assertSame(1,$summary['cancelled']);
   $this->assertTrue($yusuf->fresh()->isSuspended());
   $this->assertStringContainsString('13000',$yusuf->fresh()->suspension_reason);
   $this->assertTrue($noura->fresh()->isSuspended());
   $this->assertSame([],app(SweepService::class)->sweepAll()['suspended']); // idempotent
   $text=SweepService::summaryText($summary);
   $this->assertStringContainsString('أوقف 2 عضوًا وألغي 1 طلبًا',$text);
   $this->assertStringContainsString('يوسف الحداد',$text);
 }
 public function test_yesterday_due_overdue_immediate_block(): void {
   $s=$this->student(); $t=$this->titleWithCopies();
   $loan=$this->loan($s,$t,-1);
   $this->assertTrue($loan->isOverdue());
   $this->assertSame(100,$loan->accruedFine());
   // overdue threshold 7 not crossed, but renewal blocked and fine visible
   $this->actingAs($s)->post('/loans/'.$loan->id.'/renew')->assertSessionHasErrors('renewal');
   $this->assertDatabaseHas('audit_logs',['action'=>'loan.renewal_blocked']);
 }
 public function test_grace_days_precede_fine_and_suspension(): void {
   $s=$this->student(); $t=$this->titleWithCopies();
   $loan=$this->loan($s,$t,-3,['policy_grace_days'=>3]);
   $this->assertSame(0,$loan->effectiveOverdueDays());
   $this->assertSame(0,$loan->accruedFine());
   $loan2=$this->loan($this->student(),$this->titleWithCopies(1,'BG'),-4,['policy_grace_days'=>3]);
   $this->assertSame(1,$loan2->effectiveOverdueDays());
   $this->assertSame(100,$loan2->accruedFine());
 }
 public function test_overdue_renewal_blocked_fine_preserved_early_renewal_works(): void {
   $s=$this->student(); $t=$this->titleWithCopies(2);
   $overdue=$this->loan($s,$t,-16);
   $this->actingAs($s)->post('/loans/'.$overdue->id.'/renew')
     ->assertSessionHasErrors(['renewal'=>'أرجع الكتاب وسوّ غرامته ثم استعر من جديد']);
   $this->assertSame(1600,$overdue->fresh()->accruedFine());
   $s2=$this->student(); $early=$this->loan($s2,$this->titleWithCopies(1,'BE'),2);
   $dueBefore=$early->due_at->copy();
   $this->actingAs($s2)->post('/loans/'.$early->id.'/renew')->assertRedirect();
   $this->assertTrue($early->fresh()->due_at->gt($dueBefore));
   $this->assertSame(1,$early->fresh()->renewals_used);
 }
 public function test_fines_accrue_during_suspension_and_auto_lift_only_full_settlement(): void {
   $lib=$this->librarian(); $s=$this->student();
   $due=Due::create(['user_id'=>$s->id,'type'=>'manual','amount'=>6000,'status'=>'open','created_by'=>$lib->id]);
   $loan=$this->loan($s,$this->titleWithCopies(1,'BF'),-11);
   app(SweepService::class)->sweepUser($s);
   $this->assertTrue($s->fresh()->isSuspended());
   $this->assertSame(1100,$loan->fresh()->accruedFine());
   // settle manual due only: accrued fine remains but below threshold & overdue 11>=7 still bad -> stays
   app(DuesService::class)->settle($lib,$due);
   $this->assertTrue($s->fresh()->isSuspended());
   // return book: late fine becomes due 1100, overdue gone, total below threshold -> auto-lift
   app(LoanService::class)->returnLoan($lib,$loan->fresh());
   $this->assertFalse($s->fresh()->isSuspended());
   $this->assertDatabaseHas('dues',['type'=>'late','amount'=>1100,'status'=>'open']);
 }
 public function test_toggle_off_does_not_lift_and_unique_breakdown(): void {
   $lib=$this->librarian();
   $a=$this->student(); Due::create(['user_id'=>$a->id,'type'=>'manual','amount'=>9000,'status'=>'open','created_by'=>$lib->id]);
   $b=$this->student(); $this->loan($b,$this->titleWithCopies(1,'B1'),-10);
   $c=$this->student(); Due::create(['user_id'=>$c->id,'type'=>'manual','amount'=>9000,'status'=>'open','created_by'=>$lib->id]);
   $this->loan($c,$this->titleWithCopies(1,'B2'),-10);
   app(SweepService::class)->sweepAll();
   $bd=SweepService::suspendedBreakdown();
   $this->assertSame(['dues'=>1,'overdue'=>1,'both'=>1,'manual'=>0,'total'=>3],$bd);
   LoanPolicy::where('holder_key','student')->update(['auto_suspend_dues'=>false,'auto_suspend_overdue'=>false]);
   app(SweepService::class)->sweepAll();
   $this->assertSame(3,SweepService::suspendedBreakdown()['total']);
   $this->assertTrue($a->fresh()->isSuspended());
 }
 public function test_manual_due_librarian_amounts_fractions_reversal_rules(): void {
   $lib=$this->librarian(); $admin=$this->admin(); $s=$this->student();
   $this->actingAs($lib)->post('/members/'.$s->id.'/dues',['amount'=>2000,'reason'=>'رسوم'])->assertRedirect();
   $due=Due::first(); $this->assertSame(2000,$due->amount);
   $this->actingAs($lib)->post('/members/'.$s->id.'/dues',['amount'=>750,'reason'=>'خارج المبالغ'])->assertSessionHasErrors('amount');
   $this->actingAs($lib)->post('/members/'.$s->id.'/dues',['amount'=>'0.5','reason'=>'كسر'])->assertSessionHasErrors('amount');
   $this->actingAs($lib)->post('/members/'.$s->id.'/dues',['amount'=>0,'reason'=>'صفر'])->assertSessionHasErrors('amount');
   $this->actingAs($lib)->post('/members/'.$s->id.'/dues',['amount'=>-500,'reason'=>'سالب'])->assertSessionHasErrors('amount');
   // non-creator librarian cannot reverse unsettled; creator can with reason
   $lib2=$this->librarian();
   $this->actingAs($lib2)->post('/dues/'.$due->id.'/reverse',['reason'=>'خطأ'])->assertSessionHasErrors('due');
   $this->actingAs($lib)->post('/dues/'.$due->id.'/reverse',['reason'=>'سُجّل بالخطأ'])->assertRedirect();
   $this->assertSame('reversed',$due->fresh()->status);
   $this->assertDatabaseHas('dues',['type'=>'reversal','amount'=>-2000,'reversal_of_id'=>$due->id]);
   $this->assertSame(0,$s->fresh()->openDuesTotal());
   // settled: librarian cannot reverse, admin can
   $due2=app(DuesService::class)->recordManual($lib,$s,1000,'ثانٍ');
   app(DuesService::class)->settle($lib,$due2);
   $this->actingAs($lib)->post('/dues/'.$due2->id.'/reverse',['reason'=>'خطأ'])->assertSessionHasErrors('due');
   $this->actingAs($admin)->post('/dues/'.$due2->id.'/reverse',['reason'=>'تصحيح إداري'])->assertRedirect();
   $this->assertSame('reversed',$due2->fresh()->status);
 }
 public function test_late_fine_separate_from_damage_due(): void {
   $lib=$this->librarian(); $s=$this->student();
   $loan=$this->loan($s,$this->titleWithCopies(1,'BD2'),-16);
   app(LoanService::class)->returnLoan($lib,$loan,'damaged',11500);
   $this->assertDatabaseHas('dues',['type'=>'late','amount'=>1600,'status'=>'open']);
   $this->assertDatabaseHas('dues',['type'=>'damage','amount'=>11500,'status'=>'open']);
   $this->assertSame('damaged',$loan->fresh()->copy->status);
 }
 public function test_central_eligibility_limit_duplicate_and_paths(): void {
   $lib=$this->librarian(); $s=$this->student();
   $titles=collect(range(1,4))->map(fn($i)=>$this->titleWithCopies(1,'BL'.$i));
   foreach($titles->take(3) as $t) app(LoanService::class)->directLend($s,$t->availableCopies()->first());
   $r=app(EligibilityService::class)->check($s->fresh(),'borrow',$titles[3]);
   $this->assertFalse($r['allowed']);
   $this->actingAs($s)->post('/catalogue/'.$titles[3]->id.'/request')->assertSessionHasErrors('eligibility');
   $s2=$this->student(); $t=$this->titleWithCopies(2,'BX');
   app(LoanService::class)->request($s2,$t);
   $r2=app(EligibilityService::class)->check($s2->fresh(),'borrow',$t);
   $this->assertFalse($r2['allowed']); // duplicate same title across paths
 }
 public function test_contact_visibility_and_reports_filter(): void {
   $lib=$this->librarian(); $dept=User::factory()->create(['user_type'=>'department_head','academic_number'=>null]);
   $s=$this->student(['phone'=>'+967799988877']);
   $this->actingAs($lib)->get('/members?q=99988877')->assertOk()->assertSee('+967799988877');
   $this->actingAs($dept)->get('/members')->assertRedirect(route('members.show',$dept));
   $this->actingAs($dept)->get('/reports')->assertOk()->assertDontSee('+967799988877');
   $doctor=User::factory()->create(['user_type'=>'doctor','academic_number'=>null,'name'=>'دكتور ظاهر']);
   $this->actingAs($lib)->get('/reports?type=members&holder=student')->assertOk()->assertDontSee('دكتور ظاهر');
   $this->actingAs($lib)->get('/reports?type=members&holder=doctor')->assertOk()->assertSee('دكتور ظاهر');
 }
 public function test_institution_timezone_day_cutoff(): void {
   Setting::set('timezone','Asia/Aden');
   $this->assertSame('Asia/Aden',\App\Services\InstitutionClock::timezone());
   // 22:30Z = next day in Aden (UTC+3), same day in New York
   $this->travelTo(\Carbon\CarbonImmutable::parse('2026-12-20T22:30:00Z'));
   $this->assertSame('2026-12-21',\App\Services\InstitutionClock::today()->toDateString());
   Setting::set('timezone','America/New_York');
   $this->assertSame('2026-12-20',\App\Services\InstitutionClock::today()->toDateString());
 }
 public function test_slice1_gates_failed_login_audit_and_guards(): void {
   $s=$this->student(['password'=>Hash::make('Password1234')]);
   $this->post('/login',['email'=>$s->email,'password'=>'wrong-password'])->assertSessionHasErrors('email');
   $this->assertDatabaseHas('audit_logs',['action'=>'auth.login_failed','subject_id'=>$s->id]);
   // demo seeder refuses production
   app()->detectEnvironment(fn()=>'production');
   try { (new \Database\Seeders\DemoSeeder)->run(); $this->fail('demo seeder ran in production'); }
   catch(\RuntimeException $e) { $this->assertStringContainsString('الإنتاج',$e->getMessage()); }
   app()->detectEnvironment(fn()=>'testing');
   // create-admin refuses second admin without --force
   $this->admin();
   $this->artisan('fihristak:create-admin',['--name'=>'ثانٍ','--email'=>'second@demo.fihristak','--password'=>'Password12345'])
     ->assertFailed();
   $this->artisan('fihristak:create-admin',['--name'=>'ثانٍ','--email'=>'second@demo.fihristak','--password'=>'Password12345','--force'=>true])
     ->assertSuccessful();
 }
 public function test_demo_seed_members_data_and_login_sweep_summary_manager_only(): void {
   $this->seed(\Database\Seeders\DemoSeeder::class);
   $this->assertDatabaseHas('titles',['title'=>'أساسيات التشريح البشري']);
   $this->post('/login',['email'=>'librarian@demo.fihristak','password'=>'Lib12345'])->assertRedirect(route('dashboard'));
   $this->get('/members')->assertOk()->assertSee('المستخدمون');
   $this->get('/policies')->assertNotFound(); // standalone /policies removed
   $this->get('/settings?tab=policy')->assertForbidden(); // librarian cannot edit policies
   auth()->logout();
   $this->post('/login',['email'=>'admin@demo.fihristak','password'=>'Admin1234'])->assertRedirect(route('dashboard'));
   $this->get('/policies')->assertNotFound();
   $this->get('/settings?tab=policy')->assertOk()->assertSee('سياسة الاستعارة');
 }
}
