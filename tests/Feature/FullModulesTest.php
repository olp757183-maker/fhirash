<?php
namespace Tests\Feature;
use App\Models\{AuditLog,Backup,Category,Copy,DamageRecord,Due,Ebook,EbookSection,Loan,LoanPolicy,
 LoanRequest,LostFoundItem,OptionItem,Role,Setting,ShelfAuditSession,Title,User,WriteOff};
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
class FullModulesTest extends TestCase {
 use RefreshDatabase;
 protected User $admin,$lib,$student,$doctor;
 protected function setUp(): void { parent::setUp();
  LoanPolicy::ensureDefaults(); Setting::set('timezone','Asia/Aden'); OptionItem::ensureDefaults();
  $this->admin=User::factory()->create(['user_type'=>'super_admin','academic_number'=>null]);
  $this->lib=User::factory()->create(['user_type'=>'librarian','academic_number'=>null]);
  $this->student=User::factory()->create(['user_type'=>'student','academic_number'=>'ST-1']);
  $this->doctor=User::factory()->create(['user_type'=>'doctor','academic_number'=>null,'subjects'=>['الأحياء الجزيئية']]);
 }
 private function category(): Category { return Category::create(['name_ar'=>'اللغات','name_en'=>'Languages','dewey'=>'400','icon'=>'🔤','description'=>'x']); }
 private function book(array $o=[]): Title {
  $t=Title::create(array_merge(['title'=>'قواعد اللغة','author'=>'مؤلف','code'=>'BK-1','barcode'=>'BC1009',
   'category_id'=>$this->category()->id,'shelf'=>'D-3','replacement_price'=>5000,'purchase_price'=>3800,'status'=>'available'],$o));
  for($i=1;$i<=3;$i++) Copy::create(['title_id'=>$t->id,'barcode'=>'BC1009-0'.$i,'status'=>'available','shelf'=>'D-3']);
  return $t;
 }
 public function test_books_cataloguing_crud_copies_custom_field_and_authority(): void {
  $cat=$this->category();
  $this->actingAs($this->student)->get('/books')->assertForbidden();
  $this->actingAs($this->lib)->post('/books',['title'=>'كتاب جديد','author'=>'كاتب','category_id'=>$cat->id,
   'barcode'=>'BC2000','copies'=>2,'shelf'=>'A-1','replacement_price'=>9000,'acq_source'=>'شراء'])
   ->assertRedirect(route('books.index'));
  $t=Title::where('barcode','BC2000')->firstOrFail();
  $this->assertSame(2,$t->copies()->count());
  $this->assertDatabaseHas('copies',['barcode'=>'BC2000-02','status'=>'available']);
  $this->assertDatabaseHas('authorities',['type'=>'author','name'=>'كاتب','status'=>'pending']);
  $this->actingAs($this->lib)->get('/books')->assertOk()->assertDontSee('حقول مخصصة');
  $this->actingAs($this->lib)->get('/books/fields')->assertForbidden();
  $this->actingAs($this->admin)->post('/books/fields',['label'=>'عدد المجلدات','type'=>'number'])->assertRedirect();
  $this->actingAs($this->lib)->get('/books/create')->assertOk()->assertSee('عدد المجلدات');
  $this->actingAs($this->lib)->post('/books/'.$t->id,['title'=>'كتاب جديد','author'=>'كاتب','category_id'=>$cat->id,
   'barcode'=>'BC2000','copies'=>3,'shelf'=>'A-2','replacement_price'=>9000])->assertRedirect(route('books.index'));
  $this->assertSame(3,$t->fresh()->copies()->count());
  $this->actingAs($this->lib)->get('/books/'.$t->id)->assertOk()->assertSee('BC2000-03');
  $this->actingAs($this->lib)->get('/books?q=جديد')->assertOk()->assertSee('كتاب جديد');
  $this->actingAs($this->lib)->delete('/books/'.$t->id)->assertRedirect(route('books.index'));
  $this->assertSoftDeleted('titles',['id'=>$t->id]);
 }
 public function test_categories_and_authorities_crud_and_permissions(): void {
  $this->actingAs($this->student)->get('/categories')->assertForbidden();
  $this->actingAs($this->lib)->post('/categories',['name_ar'=>'العلوم','dewey'=>'500','icon'=>'🔬'])->assertRedirect();
  $c=Category::where('dewey','500')->firstOrFail();
  $this->actingAs($this->lib)->get('/categories?q=500')->assertOk()->assertSee('العلوم');
  $this->actingAs($this->lib)->post('/categories/'.$c->id,['name_ar'=>'العلوم الطبيعية','dewey'=>'500'])->assertRedirect();
  $this->assertSame('العلوم الطبيعية',$c->fresh()->name_ar);
  $this->actingAs($this->lib)->post('/authorities',['type'=>'subject','name'=>'علم الوراثة'])->assertRedirect();
  $this->actingAs($this->lib)->get('/authorities?type=subject')->assertOk()->assertSee('علم الوراثة')->assertSee('إضافة صغيرة');
  $this->actingAs($this->student)->post('/categories',['name_ar'=>'x'])->assertForbidden();
 }
 public function test_inventory_stats_and_csv(): void {
  $this->book();
  $this->actingAs($this->lib)->get('/inventory')->assertOk()->assertSee('إجمالي النسخ')->assertSee('BC1009-01');
  $r=$this->actingAs($this->lib)->get('/inventory/export')->assertOk();
  $this->assertStringContainsString('BC1009-01',$r->getContent());
  $this->actingAs($this->student)->get('/inventory')->assertForbidden();
 }
 public function test_shelf_audit_session_scan_errors_and_finish(): void {
  $this->book();
  $this->actingAs($this->lib)->post('/shelf-audit',['shelf'=>'D-3'])->assertRedirect();
  $s=ShelfAuditSession::firstOrFail();
  $this->actingAs($this->lib)->post('/shelf-audit/'.$s->id.'/scan',['barcode'=>'BC1009'])
    ->assertSessionHasErrors('barcode'); // title barcode, not copy
  $this->actingAs($this->lib)->post('/shelf-audit/'.$s->id.'/scan',['barcode'=>'BC1009-01'])->assertRedirect();
  $this->actingAs($this->lib)->post('/shelf-audit/'.$s->id.'/scan',['barcode'=>'BC1009-01'])
    ->assertSessionHasErrors('barcode'); // duplicate
  $this->actingAs($this->lib)->post('/shelf-audit/'.$s->id.'/scan',['barcode'=>'XXXX'])
    ->assertSessionHasErrors('barcode'); // unknown
  $this->actingAs($this->lib)->post('/shelf-audit/'.$s->id.'/finish')->assertRedirect();
  $s->refresh(); $this->assertSame('finished',$s->status);
  $this->assertSame(3,$s->summary['expected']); $this->assertSame(1,$s->summary['found']);
  $this->assertSame(2,$s->summary['missing']);
  $this->actingAs($this->student)->get('/shelf-audit')->assertForbidden();
 }
 public function test_circulation_request_approve_pickup_return_damage_writeoff(): void {
  $t=$this->book();
  $this->actingAs($this->student)->post('/catalogue/'.$t->id.'/request')->assertRedirect();
  $req=LoanRequest::firstOrFail(); $this->assertNotNull($req->ticket_number);
  $this->actingAs($this->lib)->post('/loan-requests/'.$req->id.'/approve')->assertRedirect();
  $this->assertSame('reserved',$req->fresh()->copy->status);
  $this->actingAs($this->lib)->post('/loan-requests/'.$req->id.'/pickup')->assertRedirect();
  $loan=Loan::firstOrFail(); $this->assertSame('loaned',$loan->copy->status);
  // return damaged -> damage record + replacement due
  $this->actingAs($this->lib)->post('/loans/'.$loan->id.'/return',['condition'=>'damaged'])->assertRedirect();
  $dmg=DamageRecord::firstOrFail();
  $this->assertSame('damaged',$dmg->copy->status);
  $this->assertSame(5000,$dmg->due->amount); $this->assertSame('open',$dmg->due->status);
  // write-off with dues fate waive
  $this->actingAs($this->lib)->post('/damage/'.$dmg->id.'/write-off',
   ['reason'=>'تلف غير قابل للإصلاح','dues_fate'=>'waive'])->assertRedirect();
  $this->assertSame('written_off',$dmg->fresh()->copy->status);
  $this->assertSame('waived',$dmg->due->fresh()->status);
  $this->assertSame(1,WriteOff::count());
  $this->actingAs($this->lib)->get('/damage?tab=writeoff')->assertOk()->assertSee('تلف غير قابل للإصلاح');
 }
 public function test_reject_and_register_and_lend_and_checkout_new_member(): void {
  $t=$this->book();
  $req=LoanRequest::create(['user_id'=>$this->student->id,'title_id'=>$t->id,'status'=>'pending']);
  $this->actingAs($this->lib)->post('/loan-requests/'.$req->id.'/reject',['reason'=>'غير متاح'])->assertRedirect();
  $this->assertSame('rejected',$req->fresh()->status);
  // checkout with new member (register-and-lend in one step)
  $this->actingAs($this->lib)->post('/loans/checkout',['title_id'=>$t->id,'new_name'=>'عضو جديد',
   'new_email'=>'newmember@example.com','new_phone'=>'771111111','new_academic_number'=>'ST-99','new_type'=>'student'])
   ->assertRedirect()->assertSessionHas('success');
  $this->assertDatabaseHas('users',['email'=>'newmember@example.com']);
  $this->assertSame(1,Loan::count());
  // account register-and-lend with barcode
  $this->actingAs($this->lib)->post('/accounts',['user_type'=>'student','name'=>'طالب آخر','email'=>'other@example.com',
   'phone'=>'772222222','academic_number'=>'ST-100','register_and_lend'=>1,'lend_barcode'=>'BC1009-02'])
   ->assertRedirect(route('accounts.index'));
  $this->assertSame(2,Loan::count());
 }
 public function test_dues_screen_modes_and_manual(): void {
  $t=$this->book();
  $due=Due::create(['user_id'=>$this->student->id,'title_id'=>$t->id,'type'=>'damage','amount'=>1000,'status'=>'open','created_by'=>$this->lib->id]);
  $this->actingAs($this->student)->get('/dues')->assertForbidden();
  $this->actingAs($this->lib)->get('/dues')->assertOk()->assertSee('المعلّق');
  $this->actingAs($this->lib)->post('/dues/'.$due->id.'/settle-mode',['mode'=>'repair'])->assertRedirect();
  $this->assertSame('repair',$due->fresh()->status);
  $this->actingAs($this->lib)->post('/dues',['user_id'=>$this->student->id,'title_id'=>$t->id,
   'type'=>'late','amount'=>300])->assertRedirect();
  $this->assertDatabaseHas('dues',['type'=>'late','amount'=>300,'status'=>'open']);
 }
 public function test_lost_found_lifecycle_and_student_view_only(): void {
  $this->actingAs($this->lib)->post('/lost-found',['name'=>'محفظة','description'=>'جلدية',
   'found_place'=>'القاعة','found_at'=>now()->toDateString()])->assertRedirect();
  $item=LostFoundItem::firstOrFail();
  $this->actingAs($this->student)->get('/lost-found')->assertOk()->assertSee('محفظة')
    ->assertSee('وضع الاطلاع');
  $this->actingAs($this->student)->post('/lost-found/'.$item->id.'/archive')->assertForbidden();
  $this->actingAs($this->lib)->post('/lost-found/'.$item->id.'/deliver',
   ['recipient_name'=>'أحمد','delivered_at'=>now()->toDateString()])->assertRedirect();
  $this->assertSame('delivered',$item->fresh()->status);
 }
 public function test_digital_library_upload_access_hidden_and_unified_search(): void {
  Storage::fake('local');
  $sec=EbookSection::create(['name'=>'علوم','sort_order'=>0]);
  $hidden=EbookSection::create(['name'=>'أرشيف داخلي','sort_order'=>1,'hidden'=>true]);
  $pdf=UploadedFile::fake()->createWithContent('book.pdf',"%PDF-1.4 fake");
  $this->actingAs($this->lib)->post('/digital-library',['title'=>'كتاب إلكتروني','author'=>'مؤلف',
   'section_id'=>$sec->id,'access_mode'=>'read','pages'=>10,'file'=>$pdf])->assertRedirect();
  $e=Ebook::firstOrFail();
  $this->actingAs($this->student)->get('/digital-library')->assertOk()->assertSee('كتاب إلكتروني');
  $this->actingAs($this->student)->get('/digital-library/'.$e->id.'/download')->assertForbidden(); // read only
  $this->actingAs($this->student)->get('/digital-library/'.$e->id.'/read')->assertOk();
  $secret=Ebook::create(['title'=>'مسودة سرية','author'=>'x','section_id'=>$hidden->id,'access_mode'=>'both']);
  $this->actingAs($this->student)->get('/digital-library')->assertDontSee('مسودة سرية');
  $this->actingAs($this->admin)->get('/digital-library')->assertSee('مسودة سرية');
  $this->actingAs($this->lib)->get('/digital-library/customize')->assertForbidden(); // super only
  $this->book();
  $this->actingAs($this->student)->get('/digital-library?tab=all&q=قواعد')->assertOk()
    ->assertSee('من الفهرس الورقي')->assertSee('قواعد اللغة');
 }
 public function test_reports_types_csv_and_activity_filters(): void {
  $this->book();
  foreach(['books','loans','members','dues','inventory'] as $type)
    $this->actingAs($this->lib)->get('/reports?type='.$type)->assertOk();
  $r=$this->actingAs($this->lib)->get('/reports/export?type=books')->assertOk();
  $this->assertStringContainsString('قواعد اللغة',$r->getContent());
  $this->actingAs($this->student)->get('/reports')->assertForbidden();
  AuditLog::record('book.created',null,['title'=>'x']);
  $this->actingAs($this->lib)->get('/audit-log?action=book.created')->assertOk()->assertSee('book.created');
  $this->actingAs($this->student)->get('/audit-log')->assertForbidden();
 }
 public function test_settings_five_tabs_options_backup_and_admins(): void {
  foreach(['institution','policy','customize','roles','backup'] as $tab)
    $this->actingAs($this->admin)->get('/settings?tab='.$tab)->assertOk();
  $this->actingAs($this->lib)->get('/settings')->assertForbidden();
  $this->actingAs($this->admin)->post('/settings/options',['list_key'=>'acq_sources','value'=>'وقف'])->assertRedirect();
  $this->assertContains('وقف',OptionItem::values('acq_sources'));
  Storage::fake('local');
  $this->actingAs($this->admin)->post('/settings/backups')->assertRedirect();
  $b=Backup::firstOrFail(); $this->assertGreaterThan(0,$b->size_bytes);
  $this->actingAs($this->admin)->get('/settings/backups/'.$b->id.'/download')->assertOk();
  $this->actingAs($this->lib)->get('/admins')->assertForbidden();
  $this->actingAs($this->admin)->post('/admins',['name'=>'مسؤول جديد','email'=>'adm2@example.com',
   'phone'=>'773333333','admin_role_label'=>'أمين مكتبة'])->assertRedirect();
  $this->assertDatabaseHas('users',['email'=>'adm2@example.com','user_type'=>'librarian']);
  // role edit/delete
  $role=Role::create(['name'=>'دور مؤقت','slug'=>'tmp-role','level'=>10,'permissions'=>[]]);
  $this->actingAs($this->admin)->post('/roles/'.$role->id,['name'=>'دور محرر','level'=>20,'permissions'=>['dashboard']])->assertRedirect();
  $this->assertSame('دور محرر',$role->fresh()->name);
  $this->actingAs($this->admin)->delete('/roles/'.$role->id)->assertRedirect();
  $this->assertSoftDeleted('roles',['id'=>$role->id]);
 }
 public function test_dashboard_cards_and_portals(): void {
  $this->book();
  $this->actingAs($this->lib)->get('/dashboard')->assertOk()->assertSee('كتب المكتبة')->assertSee('اختصارات سريعة');
  $this->actingAs($this->student)->get('/catalogue')->assertOk()->assertSee('طلب استعارة');
  $this->actingAs($this->student)->get('/my-loans')->assertOk();
  $this->actingAs($this->doctor)->get('/my-page')->assertOk()->assertSee('الأحياء الجزيئية')->assertSee('تصفح الفهرس الورقي');
  $this->actingAs($this->student)->get('/my-page')->assertForbidden();
 }
 public function test_demo_seed_prototype_counts_and_scenarios(): void {
  $this->seed(DemoSeeder::class);
  $this->assertSame(10,Category::count());
  $this->assertSame(14,Title::count());
  $this->assertSame(57,Copy::count());
  $this->assertSame(33,Copy::where('status','available')->count());
  $this->assertSame(12,Copy::where('status','loaned')->count());
  $this->assertSame(5,Copy::where('status','lost')->count());
  $this->assertSame(2,Copy::where('status','damaged')->count());
  $this->assertSame(7,LostFoundItem::count());
  $this->assertSame(5,EbookSection::count());
  $this->assertSame(7,Ebook::count());
  $this->assertSame(19000,(int)Due::where('status','open')->sum('amount'));
  $fatima=User::where('email','fatima@demo.fihristak')->firstOrFail();
  $this->assertTrue($fatima->isSuspended());
  $yusuf=User::where('email','yusuf@demo.fihristak')->firstOrFail();
  $this->assertFalse($yusuf->isSuspended());
  $this->assertSame('pending',$yusuf->loanRequests()->first()->status);
  // first manager login sweep suspends Yusuf + Noura and cancels Yusuf request
  $this->post('/login',['email'=>'librarian@demo.fihristak','password'=>'Lib12345'])->assertRedirect(route('dashboard'));
  $this->assertTrue($yusuf->fresh()->isSuspended());
  $this->assertSame('cancelled',$yusuf->loanRequests()->first()->status);
  $this->assertTrue(User::where('email','noura@demo.fihristak')->first()->isSuspended());
 }
}
