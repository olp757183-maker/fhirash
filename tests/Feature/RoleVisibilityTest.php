<?php
namespace Tests\Feature;
use App\Models\{LoanPolicy,Role,Setting,User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
class RoleVisibilityTest extends TestCase {
 use RefreshDatabase;
 protected function setUp(): void { parent::setUp(); LoanPolicy::ensureDefaults(); Setting::set('timezone','Asia/Aden'); }
 private function user(string $type,array $o=[]): User { return User::factory()->create(array_merge(['user_type'=>$type,'academic_number'=>$type==='student'?'2026001':null],$o)); }
 private array $forbidden=['/dashboard','/books','/members','/accounts','/roles','/settings','/audit-log','/loan-requests','/reports','/categories','/inventory','/damage','/dues','/authorities','/shelf-audit','/admins'];
 public function test_student_direct_urls_and_nav(): void {
  $s=$this->user('student');
  foreach($this->forbidden as $url) $this->actingAs($s)->get($url)->assertForbidden();
  $this->actingAs($s)->get('/policies')->assertNotFound();
  foreach(['/catalogue','/my-loans','/digital-library','/lost-found','/members/'.$s->id] as $url) $this->actingAs($s)->get($url)->assertOk();
  $this->actingAs($s)->get('/catalogue')->assertSee('تصفح الكتب')->assertSee('استعاراتي')
    ->assertDontSee('لوحة التحكم')->assertDontSee('الفهرسة')->assertDontSee('الإعدادات')->assertDontSee('المسؤولون');
  $this->actingAs($s)->get('/')->assertRedirect(route('catalogue.index'));
 }
 public function test_doctor_direct_urls_and_nav(): void {
  $d=$this->user('doctor');
  foreach($this->forbidden as $url) $this->actingAs($d)->get($url)->assertForbidden();
  $this->actingAs($d)->get('/policies')->assertNotFound();
  foreach(['/my-page','/catalogue','/my-loans','/digital-library','/lost-found'] as $url) $this->actingAs($d)->get($url)->assertOk();
  $this->actingAs($d)->get('/my-page')->assertSee('صفحتي / موادي')->assertDontSee('لوحة التحكم');
 }
 public function test_dept_head_scope(): void {
  $h=$this->user('department_head'); $other=$this->user('student',['name'=>'طالب آخر','phone'=>'777000111']);
  foreach(['/dashboard','/roles','/settings','/audit-log','/accounts','/loan-requests'] as $url) $this->actingAs($h)->get($url)->assertForbidden();
  $this->actingAs($h)->get('/policies')->assertNotFound();
  $this->actingAs($h)->get('/books')->assertOk()->assertSee('عرض فقط')->assertDontSee('إضافة عنوان');
  $this->actingAs($h)->get('/members')->assertRedirect(route('members.show',$h));
  $this->actingAs($h)->get('/members/'.$other->id)->assertForbidden();
  $this->actingAs($h)->get('/reports')->assertOk()->assertDontSee('طالب آخر')->assertDontSee('777000111');
 }
 public function test_librarian_all_except_admins_settings(): void {
  $l=$this->user('librarian');
  foreach(['/dashboard','/books','/members','/accounts','/audit-log','/reports','/loan-requests','/inventory'] as $url) $this->actingAs($l)->get($url)->assertOk();
  foreach(['/roles','/settings','/settings?tab=policy','/custom-fields'] as $url) $this->actingAs($l)->get($url)->assertForbidden();
  $this->actingAs($l)->get('/policies')->assertNotFound();
 }
 public function test_super_admin_all_screens(): void {
  $a=$this->user('super_admin');
  foreach(['/dashboard','/books','/members','/accounts','/roles','/settings','/settings?tab=policy','/audit-log','/reports','/shelf-audit'] as $url) $this->actingAs($a)->get($url)->assertOk();
  $this->actingAs($a)->get('/policies')->assertNotFound();
 }
 public function test_zero_module_custom_role(): void {
  $role=Role::create(['name'=>'عضو بلا وحدات','slug'=>'zero','level'=>10,'permissions'=>[]]);
  $u=$this->user('custom',['role_id'=>$role->id]);
  foreach($this->forbidden as $url) $this->actingAs($u)->get($url)->assertForbidden();
  $this->actingAs($u)->get('/policies')->assertNotFound();
  $this->actingAs($u)->get('/catalogue')->assertOk();
  $this->actingAs($u)->get('/my-loans')->assertOk();
 }
 public function test_all_modules_built_no_placeholder(): void {
  $a=$this->user('super_admin');
  foreach(['/books','/digital-library','/categories','/authorities','/inventory','/shelf-audit','/loan-requests','/damage','/dues','/lost-found','/members','/admins','/reports','/audit-log','/settings'] as $url)
    $this->actingAs($a)->get($url)->assertOk()->assertDontSee('لم تُبنَ بعد');
  $this->actingAs($a)->get('/modules/inventory')->assertRedirect(route('inventory.index'));
 }
}
