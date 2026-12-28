<?php
namespace Tests\Feature;
use App\Models\{CustomField,Loan,Role,User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;
class Slice1AccountsTest extends TestCase {
 use RefreshDatabase;
 private function admin(): User { return User::factory()->create(['user_type'=>'super_admin','academic_number'=>null]); }
 private function librarian(): User { return User::factory()->create(['user_type'=>'librarian','academic_number'=>null]); }
 private function payload(array $over=[]): array { return array_merge([
   'user_type'=>'student','name'=>'طالب جديد','email'=>'new@demo.fihristak','phone'=>'+967711111111','academic_number'=>'20269999',
 ],$over); }

 public function test_no_self_registration_route(): void {
   $this->get('/register')->assertNotFound();
 }
 public function test_librarian_can_create_student_and_doctor(): void {
   $lib=$this->librarian();
   $this->actingAs($lib)->post('/accounts',$this->payload())->assertRedirect(route('accounts.index'))->assertSessionHas('temporary_password');
   $this->assertDatabaseHas('users',['email'=>'new@demo.fihristak','user_type'=>'student','must_change_password'=>1,'created_by'=>$lib->id]);
   $this->actingAs($lib)->post('/accounts',$this->payload(['user_type'=>'doctor','email'=>'doc2@demo.fihristak','phone'=>'+967722222222','academic_number'=>null]))->assertRedirect(route('accounts.index'));
   $this->assertDatabaseHas('users',['email'=>'doc2@demo.fihristak','user_type'=>'doctor']);
 }
 public function test_librarian_cannot_create_department_head_librarian_or_custom_role(): void {
   $lib=$this->librarian();
   $role=Role::create(['name'=>'مساعد','slug'=>'assistant','level'=>20,'permissions'=>['dashboard']]);
   foreach(['department_head','librarian','super_admin'] as $i=>$type){
     $this->actingAs($lib)->post('/accounts',$this->payload(['user_type'=>$type,'email'=>"x$i@demo.fihristak",'phone'=>'+96773333333'.$i,'academic_number'=>null]))
       ->assertSessionHasErrors('user_type');
     $this->assertDatabaseMissing('users',['email'=>"x$i@demo.fihristak"]);
   }
   $this->actingAs($lib)->post('/accounts',$this->payload(['user_type'=>'custom','role_id'=>$role->id,'email'=>'c@demo.fihristak','phone'=>'+967744444444','academic_number'=>null]))
     ->assertSessionHasErrors('user_type');
   $this->assertDatabaseMissing('users',['email'=>'c@demo.fihristak']);
 }
 public function test_unique_email_and_academic_number(): void {
   $admin=$this->admin();
   User::factory()->create(['email'=>'dup@demo.fihristak','academic_number'=>'20260001']);
   $this->actingAs($admin)->post('/accounts',$this->payload(['email'=>'dup@demo.fihristak','academic_number'=>'20260002']))->assertSessionHasErrors('email');
   $this->actingAs($admin)->post('/accounts',$this->payload(['email'=>'other@demo.fihristak','academic_number'=>'20260001']))->assertSessionHasErrors('academic_number');
 }
 public function test_temporary_password_forces_change_at_first_login(): void {
   $admin=$this->admin();
   $r=$this->actingAs($admin)->post('/accounts',$this->payload());
   $temp=session('temporary_password'); $this->assertNotEmpty($temp);
   auth()->logout();
   $this->post('/login',['email'=>'new@demo.fihristak','password'=>$temp])->assertRedirect(route('password.change'));
   $this->get('/dashboard')->assertRedirect(route('password.change'));
   $this->post('/password/change',['current_password'=>$temp,'password'=>'NewPassword123','password_confirmation'=>'NewPassword123'])
     ->assertRedirect(route('catalogue.index'));
   $this->assertFalse(User::where('email','new@demo.fihristak')->first()->must_change_password);
 }
 public function test_disabled_user_cannot_login(): void {
   User::factory()->create(['email'=>'off@demo.fihristak','password'=>Hash::make('Password1234'),'status'=>'disabled']);
   $this->post('/login',['email'=>'off@demo.fihristak','password'=>'Password1234'])->assertSessionHasErrors('email');
   $this->assertGuest();
 }
 public function test_required_custom_field_is_enforced_and_saved(): void {
   $admin=$this->admin();
   CustomField::create(['user_type'=>'student','label'=>'رقم البطاقة','key'=>'card_no','type'=>'text','required'=>true]);
   $this->actingAs($admin)->post('/accounts',$this->payload())->assertSessionHasErrors('custom.card_no');
   $this->actingAs($admin)->post('/accounts',$this->payload(['custom'=>['card_no'=>'CARD-1']]))->assertRedirect(route('accounts.index'));
   $this->assertDatabaseHas('custom_field_values',['value'=>'CARD-1']);
 }
 public function test_duplicate_name_and_phone_warns_before_creation(): void {
   $admin=$this->admin();
   User::factory()->create(['name'=>'أحمد محمد','phone'=>'+967755555555']);
   $this->actingAs($admin)->post('/accounts',$this->payload(['name'=>'أحمد محمد','phone'=>'+967755555555']))
     ->assertSessionHas('duplicate_warning');
   $this->assertDatabaseMissing('users',['email'=>'new@demo.fihristak']);
   $this->actingAs($admin)->post('/accounts',$this->payload(['name'=>'أحمد محمد','phone'=>'+967755555555','duplicate_confirmed'=>1]))
     ->assertRedirect(route('accounts.index'));
   $this->assertDatabaseHas('users',['email'=>'new@demo.fihristak']);
 }
 public function test_last_super_admin_is_protected(): void {
   $admin=$this->admin(); $other=$this->admin();
   // other disables admin -> allowed (one remains); then last one cannot be disabled by librarian policy anyway,
   // so verify service-level guard directly:
   $this->actingAs($other)->post("/accounts/{$admin->id}/disable")->assertRedirect();
   $this->assertSame('disabled',$admin->fresh()->status);
   $this->expectException(\Illuminate\Validation\ValidationException::class);
   app(\App\Services\AccountService::class)->disable($other,$other->fresh());
 }
 public function test_disable_blocked_by_active_loan_naming_ticket(): void {
   $admin=$this->admin(); $student=User::factory()->create();
   Loan::create(['user_id'=>$student->id,'ticket_number'=>'TKT-00017','status'=>'active','due_at'=>now()->subDay()]);
   $this->actingAs($admin)->post("/accounts/{$student->id}/disable")->assertSessionHasErrors('user');
   $this->assertSame('active',$student->fresh()->status);
   $student->loans()->update(['status'=>'returned','returned_at'=>now()]);
   $this->actingAs($admin)->post("/accounts/{$student->id}/disable")->assertRedirect();
   $this->assertSame('disabled',$student->fresh()->status);
 }
 public function test_custom_role_never_above_creator_and_no_admin_modules(): void {
   $admin=$this->admin();
   $this->actingAs($admin)->post('/roles',['name'=>'دور عالٍ','level'=>99,'permissions'=>['dashboard','roles.manage','settings.manage']])
     ->assertSessionHasErrors('permissions.1');
   $this->actingAs($admin)->post('/roles',['name'=>'مساعد مكتبة','level'=>99,'permissions'=>['dashboard']])->assertRedirect();
   $role=Role::where('name','مساعد مكتبة')->first();
   $this->assertLessThan(100,$role->level);
   $custom=User::factory()->create(['user_type'=>'custom','role_id'=>$role->id,'academic_number'=>null]);
   $this->actingAs($custom)->get('/roles')->assertForbidden();
   $this->actingAs($custom)->get('/settings')->assertForbidden();
 }
 public function test_delete_only_never_used_account(): void {
   $admin=$this->admin();
   $used=User::factory()->create(['last_login_at'=>now()]);
   $this->actingAs($admin)->delete("/accounts/{$used->id}")->assertSessionHasErrors('user');
   $this->assertNotSoftDeleted($used);
   $fresh=User::factory()->create(['last_login_at'=>null]);
   $this->actingAs($admin)->delete("/accounts/{$fresh->id}")->assertRedirect(route('accounts.index'));
   $this->assertSoftDeleted($fresh);
 }
 public function test_reset_password_issues_temporary_and_forces_change(): void {
   $admin=$this->admin(); $student=User::factory()->create();
   $this->actingAs($admin)->post("/accounts/{$student->id}/reset-password")->assertSessionHas('temporary_password');
   $this->assertTrue($student->fresh()->must_change_password);
 }
 public function test_institution_name_reflected_and_audit_logged(): void {
   $admin=$this->admin();
   $this->actingAs($admin)->post('/settings',['institution_name'=>'مكتبة جامعة إب'])->assertRedirect();
   auth()->logout();
   $this->get('/login')->assertOk()->assertSee('مكتبة جامعة إب');
   $this->assertDatabaseHas('audit_logs',['action'=>'settings.updated','actor_id'=>$admin->id]);
 }
 public function test_must_change_password_blocks_all_authenticated_routes(): void {
   $user=User::factory()->create(['user_type'=>'super_admin','academic_number'=>null,'must_change_password'=>true]);
   $target=User::factory()->create();
   $gets=['/dashboard','/accounts','/accounts/create','/accounts/register-and-lend',"/accounts/{$target->id}",'/roles','/custom-fields','/settings','/audit-log'];
   foreach($gets as $url){ $this->actingAs($user)->get($url)->assertRedirect(route('password.change')); }
   $posts=[['/accounts',$this->payload()],['/accounts/'.$target->id.'/disable',[]],['/accounts/'.$target->id.'/enable',[]],
     ['/accounts/'.$target->id.'/reset-password',[]],['/roles',['name'=>'دور','level'=>10]],
     ['/custom-fields',['user_type'=>'student','label'=>'حقل','key'=>'field1','type'=>'text']],
     ['/settings',['institution_name'=>'اسم جديد']]];
   foreach($posts as [$url,$data]){ $this->actingAs($user)->post($url,$data)->assertRedirect(route('password.change')); }
   $this->actingAs($user)->delete("/accounts/{$target->id}")->assertRedirect(route('password.change'));
   // No side effects leaked through the block.
   $this->assertDatabaseMissing('users',['email'=>'new@demo.fihristak']);
   $this->assertSame('active',$target->fresh()->status);
   $this->assertDatabaseMissing('roles',['name'=>'دور']);
   // Only password change (and logout) remain reachable.
   $this->actingAs($user)->get('/password/change')->assertOk();
   $this->actingAs($user)->post('/logout')->assertRedirect(route('login'));
   $this->assertGuest();
 }
 public function test_demo_seeder_accounts_can_login(): void {
   $this->seed(\Database\Seeders\DemoSeeder::class);
   $this->post('/login',['email'=>'admin@demo.fihristak','password'=>'Admin1234'])->assertRedirect(route('dashboard'));
 }
}
