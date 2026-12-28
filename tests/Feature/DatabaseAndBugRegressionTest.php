<?php
namespace Tests\Feature;

use App\Models\{Authority,Category,Copy,CustomField,CustomFieldValue,Due,Ebook,Loan,LoanPolicy,LoanRequest,OptionItem,Role,Setting,Title,User};
use App\Services\{DuesService,LoanService};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DatabaseAndBugRegressionTest extends TestCase {
 use RefreshDatabase;

 protected User $admin,$lib,$student;
 protected Category $cat;

 protected function setUp(): void {
  parent::setUp();
  LoanPolicy::ensureDefaults();
  Setting::set('timezone','Asia/Aden');
  OptionItem::ensureDefaults();
  $this->admin=User::factory()->create(['user_type'=>'super_admin','academic_number'=>null]);
  $this->lib=User::factory()->create(['user_type'=>'librarian','academic_number'=>null]);
  $this->student=User::factory()->create(['user_type'=>'student','academic_number'=>'ST-REG-1']);
  $this->cat=Category::create(['name_ar'=>'العلوم','dewey'=>'500']);
 }

 public function test_loan_return_notes_are_persisted(): void {
  $t=Title::create(['title'=>'كتاب ملاحظات','author'=>'مؤلف','category_id'=>$this->cat->id,'barcode'=>'BC9100','code'=>'BK-9100','replacement_price'=>1000]);
  $c=Copy::create(['title_id'=>$t->id,'barcode'=>'BC9100-01','status'=>'available']);
  $loan=app(LoanService::class)->directLend($this->student,$c);
  $this->actingAs($this->lib)->post('/loans/'.$loan->id.'/return',['condition'=>'normal','notes'=>'تم الفحص سليم'])
    ->assertRedirect(route('loans.requests'));
  $this->assertSame('تم الفحص سليم',$loan->fresh()->return_notes);
 }

 public function test_books_custom_barcodes_authorities_and_copy_resize_no_unique_collision(): void {
  $this->actingAs($this->lib)->post('/books',[
   'title'=>'كتاب 1','author'=>'مؤلف متكرر','category_id'=>$this->cat->id,'barcode'=>'CUSTOM-101','copies'=>1,'replacement_price'=>500,
  ])->assertRedirect(route('books.index'));
  // Second book with custom barcode on same day must generate a distinct code.
  $this->actingAs($this->lib)->post('/books',[
   'title'=>'كتاب 2','author'=>'مؤلف ثان','category_id'=>$this->cat->id,'barcode'=>'CUSTOM-102','copies'=>1,'replacement_price'=>500,
  ])->assertRedirect(route('books.index'));
  $this->assertSame(2,Title::count());

  // Soft-deleting an authority and creating a book with the same author restores without UNIQUE error.
  $auth=Authority::where('type','author')->where('name','مؤلف متكرر')->firstOrFail();
  $auth->delete();
  $this->actingAs($this->lib)->post('/books',[
   'title'=>'كتاب 3','author'=>'مؤلف متكرر','category_id'=>$this->cat->id,'barcode'=>'BC9200','copies'=>3,'replacement_price'=>500,
  ])->assertRedirect(route('books.index'));
  $this->assertNotSoftDeleted('authorities',['id'=>$auth->id]);

  // Reducing copies (soft-deleting) then increasing copies must not collide on copy barcode.
  $t3=Title::where('barcode','BC9200')->firstOrFail();
  $this->actingAs($this->lib)->post('/books/'.$t3->id,[
   'title'=>'كتاب 3','author'=>'مؤلف متكرر','category_id'=>$this->cat->id,'barcode'=>'BC9200','copies'=>1,'replacement_price'=>500,
  ])->assertRedirect(route('books.index'));
  $this->actingAs($this->lib)->post('/books/'.$t3->id,[
   'title'=>'كتاب 3','author'=>'مؤلف متكرر','category_id'=>$this->cat->id,'barcode'=>'BC9200','copies'=>3,'replacement_price'=>500,
  ])->assertRedirect(route('books.index'));
  $this->assertSame(3,$t3->fresh()->copies()->count());
 }

 public function test_authorities_store_after_soft_delete_and_duplicate_update_validation(): void {
  $a=Authority::create(['type'=>'subject','name'=>'موضوع مكرر','status'=>'approved']);
  $a->delete();
  $this->actingAs($this->lib)->post('/authorities',['type'=>'subject','name'=>'موضوع مكرر'])->assertRedirect();
  $this->assertNotSoftDeleted('authorities',['id'=>$a->id]);

  $a2=Authority::create(['type'=>'subject','name'=>'موضوع آخر','status'=>'approved']);
  $this->actingAs($this->lib)->post('/authorities/'.$a2->id,['name'=>'موضوع مكرر','status'=>'approved'])
    ->assertSessionHasErrors('name');
 }

 public function test_custom_fields_delete_recreate_duplicate_and_soft_deleted_view(): void {
  $this->actingAs($this->admin)->post('/books/fields',['label'=>'الطبعة','type'=>'text'])->assertRedirect();
  $f=CustomField::where('user_type','book')->where('label','الطبعة')->firstOrFail();
  $this->actingAs($this->admin)->delete('/books/fields/'.$f->id)->assertRedirect();
  $this->actingAs($this->admin)->post('/books/fields',['label'=>'الطبعة','type'=>'text'])->assertRedirect()->assertSessionHasNoErrors();

  // Admin custom-fields without options key + duplicate key validation
  $this->actingAs($this->admin)->post('/custom-fields',['user_type'=>'student','label'=>'حقل1','key'=>'field_one','type'=>'text'])
    ->assertRedirect()->assertSessionHasNoErrors();
  $this->actingAs($this->admin)->post('/custom-fields',['user_type'=>'student','label'=>'حقل2','key'=>'field_one','type'=>'text'])
    ->assertSessionHasErrors('key');

  // Viewing account when a custom field was soft-deleted
  $uf=CustomField::where('user_type','student')->where('key','field_one')->firstOrFail();
  CustomFieldValue::create(['user_id'=>$this->student->id,'custom_field_id'=>$uf->id,'value'=>'قيمة']);
  $uf->delete();
  $this->actingAs($this->admin)->get('/accounts/'.$this->student->id)->assertOk();
 }

 public function test_case_insensitive_email_uniqueness_across_account_creation(): void {
  $upper=strtoupper($this->admin->email);
  $this->actingAs($this->admin)->post('/accounts',[
   'user_type'=>'doctor','name'=>'دكتور','email'=>$upper,'phone'=>'771122334',
  ])->assertSessionHasErrors('email');

  $this->actingAs($this->admin)->post('/admins',[
   'name'=>'مسؤول','email'=>$upper,'phone'=>'771122335','admin_role_label'=>'أمين مكتبة',
  ])->assertSessionHasErrors('email');
 }

 public function test_ebook_without_section_visible_to_students(): void {
  Ebook::create(['title'=>'كتاب عام بدون قسم','author'=>'مؤلف','section_id'=>null,'access_mode'=>'both','added_by'=>$this->admin->id]);
  $this->actingAs($this->student)->get('/digital-library')->assertOk()->assertSee('كتاب عام بدون قسم');
 }

 public function test_open_requests_count_toward_max_books_limit(): void {
  for($i=1;$i<=4;$i++){
   $t=Title::create(['title'=>"كتاب $i",'author'=>'مؤلف','category_id'=>$this->cat->id,'barcode'=>"BCR-$i",'code'=>"BKR-$i",'replacement_price'=>100]);
   Copy::create(['title_id'=>$t->id,'barcode'=>"BCR-$i-01",'status'=>'available']);
   $resp=$this->actingAs($this->student)->post('/catalogue/'.$t->id.'/request');
   if($i<=3) $resp->assertRedirect()->assertSessionHasNoErrors();
   else $resp->assertSessionHasErrors('eligibility');
  }
  $this->assertSame(3,LoanRequest::where('user_id',$this->student->id)->open()->count());
 }

 public function test_manual_due_from_dues_screen_preserves_title_and_reports_handle_soft_deleted_user(): void {
  $t=Title::create(['title'=>'كتاب مستحق','author'=>'مؤلف','category_id'=>$this->cat->id,'barcode'=>'BCD-1','code'=>'BKD-1','replacement_price'=>100]);
  $this->actingAs($this->lib)->post('/dues',[
   'user_id'=>$this->student->id,'title_id'=>$t->id,'type'=>'manual','amount'=>500,'reason'=>'تغليف',
  ])->assertRedirect()->assertSessionHasNoErrors();
  $due=Due::firstOrFail();
  $this->assertSame($t->id,$due->title_id);

  $this->student->delete();
  app(DuesService::class)->settle($this->lib,$due,'collect');
  $this->assertSame('settled',$due->fresh()->status);

  $other=User::factory()->create(['user_type'=>'student','academic_number'=>'ST-DEL2']);
  Due::create(['user_id'=>$other->id,'type'=>'manual','amount'=>500,'status'=>'open','created_by'=>$this->lib->id]);
  $other->delete();
  $this->actingAs($this->lib)->get('/reports')->assertOk();
 }

 public function test_option_rename_duplicate_returns_validation_error_not_500(): void {
  $items=OptionItem::where('list_key','acq_sources')->orderBy('id')->take(2)->get();
  $this->actingAs($this->admin)->post('/settings/options/'.$items[1]->id,['value'=>$items[0]->value])
    ->assertSessionHasErrors('value');
 }

 public function test_custom_role_with_members_view_only_does_not_see_action_forms(): void {
  $role=Role::create(['name'=>'مراقب','slug'=>'observer-test','level'=>30,'permissions'=>['members.view']]);
  $obs=User::factory()->create(['user_type'=>'custom','role_id'=>$role->id,'academic_number'=>null]);
  $this->actingAs($obs)->get('/members/'.$this->student->id)->assertOk()
    ->assertDontSee('إيقاف العضوية')->assertDontSee('تسجيل مستحق يدوي');
 }

 public function test_book_with_text_and_select_custom_fields_does_not_throw_unhandled_match(): void {
  $this->actingAs($this->admin)->post('/books/fields',['label'=>'اللغة','type'=>'text'])->assertRedirect();
  $this->actingAs($this->admin)->post('/books/fields',['label'=>'النسخة','type'=>'select','options'=>'أصلية,مصورة'])->assertRedirect();
  $fText=CustomField::where('user_type','book')->where('label','اللغة')->firstOrFail();
  $fSel=CustomField::where('user_type','book')->where('label','النسخة')->firstOrFail();

  $this->actingAs($this->lib)->post('/books',[
   'title'=>'كتاب بحقول مخصصة','author'=>'مؤلف','category_id'=>$this->cat->id,
   'barcode'=>'BC9300','copies'=>1,'replacement_price'=>500,
   'custom'=>[$fText->key=>'العربية',$fSel->key=>'أصلية'],
  ])->assertRedirect(route('books.index'))->assertSessionHasNoErrors();
 }

 public function test_repaired_damage_record_can_open_writeoff_form_and_write_off(): void {
  $t=Title::create(['title'=>'كتاب تالف','author'=>'مؤلف','category_id'=>$this->cat->id,'barcode'=>'BC9400','code'=>'BK-9400','replacement_price'=>500]);
  $c=Copy::create(['title_id'=>$t->id,'barcode'=>'BC9400-01','status'=>'damaged']);
  $dmg=\App\Models\DamageRecord::create(['user_id'=>$this->student->id,'title_id'=>$t->id,'copy_id'=>$c->id,'kind'=>'damaged','status'=>'repaired','recorded_by'=>$this->lib->id]);

  $this->actingAs($this->lib)->get('/damage/'.$dmg->id.'/write-off')->assertOk();
  $this->actingAs($this->lib)->post('/damage/'.$dmg->id.'/write-off',['reason'=>'تلف غير قابل للإصلاح'])->assertRedirect();
  $this->assertSame('written_off',$dmg->fresh()->status);
 }

 public function test_ebook_download_sanitizes_slashes_in_filename(): void {
  \Illuminate\Support\Facades\Storage::fake('local');
  \Illuminate\Support\Facades\Storage::disk('local')->put('ebooks/test.pdf','%PDF-1.4');
  $e=Ebook::create(['title'=>'مادة 1/2','author'=>'مؤلف','access_mode'=>'both','file_path'=>'ebooks/test.pdf','original_name'=>'dir/sub\\book.pdf','added_by'=>$this->admin->id]);

  $this->actingAs($this->student)->get('/digital-library/'.$e->id.'/download')->assertOk();
 }

 public function test_checkout_internal_only_does_not_create_new_member(): void {
  $t=Title::create(['title'=>'مرجع داخلي','author'=>'مؤلف','category_id'=>$this->cat->id,'barcode'=>'BC9500','code'=>'BK-9500','replacement_price'=>500,'internal_only'=>true]);
  Copy::create(['title_id'=>$t->id,'barcode'=>'BC9500-01','status'=>'available']);

  $this->actingAs($this->lib)->post('/loans/checkout',[
   'title_id'=>$t->id,'new_name'=>'طالب لن يُنشأ','new_email'=>'orphan@example.com','new_phone'=>'770009999','new_type'=>'student',
  ])->assertSessionHasErrors('title_id');
  $this->assertDatabaseMissing('users',['email'=>'orphan@example.com']);
 }

 public function test_admin_select_custom_field_requires_options(): void {
  $this->actingAs($this->admin)->post('/custom-fields',[
   'user_type'=>'student','label'=>'خيار فارغ','key'=>'empty_sel','type'=>'select',
  ])->assertSessionHasErrors('options');
 }

 public function test_optional_book_cover_upload_display_and_removal(): void {
  \Illuminate\Support\Facades\Storage::fake('local');
  $img=\Illuminate\Http\UploadedFile::fake()->image('cover.png',200,300);

  $this->actingAs($this->lib)->post('/books',[
   'title'=>'كتاب بغلاف','author'=>'مؤلف','category_id'=>$this->cat->id,
   'barcode'=>'BC9600','copies'=>1,'replacement_price'=>500,'cover_image'=>$img,
  ])->assertRedirect(route('books.index'))->assertSessionHasNoErrors();

  $title=Title::where('barcode','BC9600')->firstOrFail();
  $this->assertNotNull($title->cover_image);
  \Illuminate\Support\Facades\Storage::disk('local')->assertExists($title->cover_image);
  $this->actingAs($this->student)->get('/books/'.$title->id.'/cover')->assertOk();

  // Updating with remove_cover deletes the stored cover
  $oldPath=$title->cover_image;
  $this->actingAs($this->lib)->post('/books/'.$title->id,[
   'title'=>'كتاب بغلاف','author'=>'مؤلف','category_id'=>$this->cat->id,
   'barcode'=>'BC9600','copies'=>1,'replacement_price'=>500,'remove_cover'=>1,
  ])->assertRedirect(route('books.index'));
  $this->assertNull($title->fresh()->cover_image);
  \Illuminate\Support\Facades\Storage::disk('local')->assertMissing($oldPath);
  $this->actingAs($this->student)->get('/books/'.$title->id.'/cover')->assertNotFound();
 }

 public function test_catalogue_and_books_search_matches_any_book_field_and_custom_fields(): void {
  $this->actingAs($this->admin)->post('/books/fields',['label'=>'الكلمات المفتاحية','type'=>'text'])->assertRedirect();
  $kwField=CustomField::where('user_type','book')->where('label','الكلمات المفتاحية')->firstOrFail();

  $this->actingAs($this->lib)->post('/books',[
   'title'=>'مقدمة في البرمجة','author'=>'مؤلف تقني','category_id'=>$this->cat->id,
   'barcode'=>'BC9700','copies'=>1,'replacement_price'=>500,
   'publisher'=>'دار التقنية الحديثة','isbn'=>'978-0-13-110362-7','dewey_code'=>'005.1',
   'custom'=>[$kwField->key=>'خوارزميات، ذكاء اصطناعي'],
  ])->assertRedirect(route('books.index'));

  // Search in /catalogue by custom field keyword, publisher, and ISBN
  $this->actingAs($this->student)->get('/catalogue?q=خوارزميات')->assertOk()->assertSee('مقدمة في البرمجة');
  $this->actingAs($this->student)->get('/catalogue?q=دار التقنية الحديثة')->assertOk()->assertSee('مقدمة في البرمجة');
  $this->actingAs($this->student)->get('/catalogue?q=978-0-13-110362-7')->assertOk()->assertSee('مقدمة في البرمجة');
  // Search in /books and unified digital-library search by custom field
  $this->actingAs($this->lib)->get('/books?q=ذكاء اصطناعي')->assertOk()->assertSee('مقدمة في البرمجة');
  $this->actingAs($this->student)->get('/digital-library?tab=all&q=خوارزميات')->assertOk()->assertSee('مقدمة في البرمجة');
 }
}
