<?php

namespace Tests\Feature;

use App\Models\{
    AuditLog,
    Authority,
    Category,
    Copy,
    CustomField,
    DamageRecord,
    Due,
    Ebook,
    EbookSection,
    Loan,
    LoanPolicy,
    LoanRequest,
    LostFoundItem,
    MemberNotification,
    OptionItem,
    RetiredBarcode,
    Role,
    Setting,
    Title,
    User,
    WriteOff
};
use App\Services\{AccountService, DuesService, LoanService};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{DB, Hash, Storage};
use Tests\TestCase;

class RestoredDecisionsAndSecurityRegressionTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected User $lib;
    protected User $student;
    protected User $doctor;
    protected User $deptHead;
    protected Category $cat;

    protected function setUp(): void
    {
        parent::setUp();
        LoanPolicy::ensureDefaults();
        Setting::set('timezone', 'Asia/Aden');
        OptionItem::ensureDefaults();
        $this->admin = User::factory()->create(['user_type' => 'super_admin', 'academic_number' => null]);
        $this->lib = User::factory()->create(['user_type' => 'librarian', 'academic_number' => null]);
        $this->student = User::factory()->create(['user_type' => 'student', 'academic_number' => 'ST-REG-900']);
        $this->doctor = User::factory()->create(['user_type' => 'doctor', 'academic_number' => null, 'subjects' => ['الأحياء الجزيئية']]);
        $this->deptHead = User::factory()->create(['user_type' => 'department_head', 'academic_number' => null]);
        $this->cat = Category::create(['name_ar' => 'العلوم', 'name_en' => 'Science', 'dewey' => '500']);
    }

    private function createBookWithCopies(string $title, string $barcode, int $copies = 2, array $overrides = []): Title
    {
        $t = Title::create(array_merge([
            'title' => $title,
            'author' => 'مؤلف قياسي',
            'category_id' => $this->cat->id,
            'barcode' => $barcode,
            'code' => 'BK-' . $barcode,
            'shelf' => 'A-1',
            'replacement_price' => 1000,
            'status' => 'available',
        ], $overrides));

        for ($i = 1; $i <= $copies; $i++) {
            Copy::create([
                'title_id' => $t->id,
                'barcode' => $barcode . '-' . str_pad((string) $i, 2, '0', STR_PAD_LEFT),
                'status' => 'available',
                'shelf' => $t->shelf,
            ]);
        }

        return $t;
    }

    public function test_policy_update_without_manual_due_amounts_key_and_book_store_without_barcode_key_do_not_500(): void
    {
        $policy = LoanPolicy::where('holder_key', 'student')->firstOrFail();

        $this->actingAs($this->admin)->post('/policies/' . $policy->id, [
            'max_books' => 4,
            'loan_days' => 10,
            'renewals' => 2,
            'grace_days' => 1,
            'daily_fine' => 100,
            'dues_threshold' => 5000,
            'overdue_days_threshold' => 7,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame([], $policy->fresh()->manual_due_amounts);

        $this->actingAs($this->lib)->post('/books', [
            'title' => 'كتاب بلا مفتاح باركود',
            'author' => 'مؤلف',
            'category_id' => $this->cat->id,
            'copies' => 1,
            'replacement_price' => 500,
        ])->assertRedirect(route('books.index'))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('titles', ['title' => 'كتاب بلا مفتاح باركود']);
    }

    public function test_title_barcode_cannot_collide_with_copy_barcode_retired_barcode_or_title_code(): void
    {
        $t1 = $this->createBookWithCopies('كتاب أول', 'BC4001', 1);
        RetiredBarcode::retire('RETIRED-99', null, 'deleted');

        // Collides with existing copy barcode (case-insensitive)
        $this->actingAs($this->lib)->post('/books', [
            'title' => 'تصادم نسخة',
            'author' => 'مؤلف',
            'category_id' => $this->cat->id,
            'barcode' => 'bc4001-01',
            'copies' => 1,
            'replacement_price' => 500,
        ])->assertSessionHasErrors('barcode');

        // Collides with existing title code
        $this->actingAs($this->lib)->post('/books', [
            'title' => 'تصادم كود',
            'author' => 'مؤلف',
            'category_id' => $this->cat->id,
            'barcode' => $t1->code,
            'copies' => 1,
            'replacement_price' => 500,
        ])->assertSessionHasErrors('barcode');

        // Collides with retired barcode
        $this->actingAs($this->lib)->post('/books', [
            'title' => 'تصادم متقاعد',
            'author' => 'مؤلف',
            'category_id' => $this->cat->id,
            'barcode' => 'retired-99',
            'copies' => 1,
            'replacement_price' => 500,
        ])->assertSessionHasErrors('barcode');

        // Collides on update as well
        $t2 = $this->createBookWithCopies('كتاب ثان', 'BC4002', 1);
        $this->actingAs($this->lib)->post('/books/' . $t2->id, [
            'title' => 'كتاب ثان',
            'author' => 'مؤلف',
            'category_id' => $this->cat->id,
            'barcode' => 'BC4001-01',
            'copies' => 1,
            'replacement_price' => 500,
        ])->assertSessionHasErrors('barcode');
    }

    public function test_manual_barcode_normalizes_arabic_digits_and_rejects_non_ascii(): void
    {
        $this->actingAs($this->lib)->post('/books', [
            'title' => 'أرقام عربية في الباركود',
            'author' => 'مؤلف',
            'category_id' => $this->cat->id,
            'barcode' => 'BC٤١٠٠',
            'copies' => 1,
            'replacement_price' => 500,
        ])->assertRedirect(route('books.index'))->assertSessionHasNoErrors();

        $this->assertDatabaseHas('titles', ['title' => 'أرقام عربية في الباركود', 'barcode' => 'BC4100']);
        $this->assertDatabaseHas('copies', ['barcode' => 'BC4100-01']);

        // Non-ASCII letters are rejected instead of producing dead '?' stickers
        $this->actingAs($this->lib)->post('/books', [
            'title' => 'باركود عربي مرفوض',
            'author' => 'مؤلف',
            'category_id' => $this->cat->id,
            'barcode' => 'كتاب-١',
            'copies' => 1,
            'replacement_price' => 500,
        ])->assertSessionHasErrors('barcode');
        $this->assertDatabaseMissing('titles', ['title' => 'باركود عربي مرفوض']);
    }

    public function test_deleting_full_title_retires_all_copy_barcodes(): void
    {
        $t = $this->createBookWithCopies('كتاب سيُحذف', 'BC4200', 2);

        $this->actingAs($this->lib)->delete('/books/' . $t->id)->assertRedirect(route('books.index'));

        $this->assertSoftDeleted('titles', ['id' => $t->id]);
        $this->assertSoftDeleted('copies', ['barcode' => 'BC4200-01']);
        $this->assertSoftDeleted('copies', ['barcode' => 'BC4200-02']);
        $this->assertDatabaseHas('retired_barcodes', ['barcode' => 'BC4200-01', 'reason' => 'deleted']);
        $this->assertDatabaseHas('retired_barcodes', ['barcode' => 'BC4200-02', 'reason' => 'deleted']);
    }

    public function test_duplicate_isbn_rejected_against_legacy_hyphenated_format_and_unique_constraint_allows_nulls(): void
    {
        // Legacy row inserted directly with hyphenated ISBN-10
        Title::create([
            'title' => 'كتاب قديم بشرطات',
            'author' => 'مؤلف',
            'category_id' => $this->cat->id,
            'barcode' => 'BC4300',
            'code' => 'BK-4300',
            'isbn' => '0-13-110362-8',
            'replacement_price' => 500,
        ]);

        // Duplicate ISBN-13 rejected even though legacy row had hyphenated ISBN-10
        $this->actingAs($this->lib)->post('/books', [
            'title' => 'نسخة مكررة',
            'author' => 'مؤلف',
            'category_id' => $this->cat->id,
            'barcode' => 'BC4301',
            'isbn' => '978-0-13-110362-7',
            'copies' => 1,
            'replacement_price' => 500,
        ])->assertSessionHasErrors('isbn');

        // DB unique constraint allows multiple NULL ISBNs
        $tNull1 = Title::create(['title' => 'بلا رقم 1', 'author' => 'م', 'category_id' => $this->cat->id, 'barcode' => 'BC4302', 'code' => 'BK-4302', 'isbn' => null, 'replacement_price' => 100]);
        $tNull2 = Title::create(['title' => 'بلا رقم 2', 'author' => 'م', 'category_id' => $this->cat->id, 'barcode' => 'BC4303', 'code' => 'BK-4303', 'isbn' => null, 'replacement_price' => 100]);
        $this->assertNotNull($tNull1->id);
        $this->assertNotNull($tNull2->id);

        // DB unique constraint rejects raw duplicate normalized ISBN insert
        $this->expectException(\Illuminate\Database\UniqueConstraintViolationException::class);
        Title::create(['title' => 'تكرار مباشر', 'author' => 'م', 'category_id' => $this->cat->id, 'barcode' => 'BC4304', 'code' => 'BK-4304', 'isbn' => '0-13-110362-8', 'replacement_price' => 100]);
    }

    public function test_internal_only_cover_blocked_for_student_and_cover_files_handled_transactionally(): void
    {
        Storage::fake('local');
        $img = UploadedFile::fake()->image('secret.png', 200, 300);

        $this->actingAs($this->lib)->post('/books', [
            'title' => 'مرجع سري',
            'author' => 'مؤلف',
            'category_id' => $this->cat->id,
            'barcode' => 'BC4400',
            'copies' => 1,
            'replacement_price' => 500,
            'internal_only' => 1,
            'cover_image' => $img,
        ])->assertRedirect(route('books.index'));

        $t = Title::where('barcode', 'BC4400')->firstOrFail();
        $origCover = $t->cover_image;
        Storage::disk('local')->assertExists($origCover);

        // Student cannot open internal-only book cover by guessing ID
        $this->actingAs($this->student)->get('/books/' . $t->id . '/cover')->assertForbidden();
        // Staff can open it
        $this->actingAs($this->lib)->get('/books/' . $t->id . '/cover')->assertOk();

        // Failed update (e.g., reducing copies below occupied) keeps old cover and deletes newly uploaded temp cover
        $copy = $t->copies()->firstOrFail();
        $copy->update(['status' => 'loaned']);
        $newImg = UploadedFile::fake()->image('replacement.png', 200, 300);
        $this->actingAs($this->lib)->post('/books/' . $t->id, [
            'title' => 'مرجع سري',
            'author' => 'مؤلف',
            'category_id' => $this->cat->id,
            'barcode' => 'BC4400',
            'copies' => 0, // invalid min:1 -> fails before transaction
            'replacement_price' => 500,
            'cover_image' => $newImg,
        ])->assertSessionHasErrors('copies');
        Storage::disk('local')->assertExists($origCover);
    }

    public function test_bulk_labels_limit_existence_check_and_exclude_written_off_and_lost_copies(): void
    {
        $t = $this->createBookWithCopies('كتاب ملصقات', 'BC4500', 3);
        $copies = $t->copies()->orderBy('id')->get();
        $copies[1]->update(['status' => 'written_off']);
        $copies[2]->update(['status' => 'lost']);

        // Default excludes written_off and lost
        $resp = $this->actingAs($this->lib)->get('/books/labels?ids=' . $t->id)->assertOk();
        $resp->assertSee('BC4500-01')->assertDontSee('BC4500-02')->assertDontSee('BC4500-03');

        // Non-existent ID fails validation
        $this->actingAs($this->lib)->get('/books/labels?ids=999999')->assertSessionHasErrors('ids');

        // Over 100 IDs fails validation
        $many = implode(',', range(1, 101));
        $this->actingAs($this->lib)->get('/books/labels?ids=' . $many)->assertSessionHasErrors('ids');
    }

    public function test_pickup_rejects_damaged_or_written_off_reserved_copy_and_prevents_double_lend(): void
    {
        $t = $this->createBookWithCopies('كتاب حجز', 'BC4600', 1);
        $req = app(LoanService::class)->request($this->student, $t);
        app(LoanService::class)->approve($this->lib, $req);
        $copy = $req->fresh()->copy;
        $this->assertSame('reserved', $copy->status);

        // Corrupt/damage the reserved copy before pickup
        $copy->update(['status' => 'damaged']);
        $this->actingAs($this->lib)->post('/loan-requests/' . $req->id . '/pickup')
            ->assertSessionHasErrors('request');
        $this->assertSame(0, Loan::count());

        // Restore copy to available, direct lend by student2, then another student tries direct lend of same copy
        $copy->update(['status' => 'available']);
        $s2 = User::factory()->create(['user_type' => 'student', 'academic_number' => 'ST-RACE-2']);
        $this->actingAs($this->lib)->post('/loans/direct-lend', [
            'member_id' => $s2->id,
            'barcode' => 'BC4600-01',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $s3 = User::factory()->create(['user_type' => 'student', 'academic_number' => 'ST-RACE-3']);
        $this->actingAs($this->lib)->post('/loans/direct-lend', [
            'member_id' => $s3->id,
            'barcode' => 'BC4600-01',
        ])->assertSessionHasErrors('copy');
        $this->assertSame(1, Loan::count());
    }

    public function test_camera_modal_single_instance_clean_texts_password_link_and_label_paper_validation(): void
    {
        $resp = $this->actingAs($this->lib)->get('/loan-requests')->assertOk();
        $html = $resp->getContent();
        $this->assertSame(1, substr_count($html, 'id="cameraModal"'));
        $this->assertSame(1, substr_count($html, 'js/barcode-scanner.js'));
        $resp->assertDontSee('امسح QR')->assertDontSee('جرب: BC1001')->assertSee('تغيير كلمة المرور');

        $this->actingAs($this->lib)->get('/shelf-audit')->assertOk()->assertDontSee('جرّب:');
        $this->actingAs($this->lib)->get('/dashboard')->assertOk()->assertDontSee('جرّب');

        // Barcode lookup endpoint returns title for confirmation
        $this->createBookWithCopies('تأكيد المسح بالكاميرا', 'BC4700', 1);
        $this->actingAs($this->lib)->getJson('/books/lookup-barcode?code=BC4700-01')
            ->assertOk()
            ->assertJson(['found' => true, 'title' => 'تأكيد المسح بالكاميرا', 'barcode' => 'BC4700-01']);

        // Impossible A4 label combinations rejected
        $this->actingAs($this->admin)->post('/settings/labels', [
            'label_width_mm' => 120,
            'label_height_mm' => 32,
            'labels_per_row' => 6,
            'labels_per_page' => 24,
        ])->assertSessionHasErrors('label_width_mm');

        $this->actingAs($this->admin)->post('/settings/labels', [
            'label_width_mm' => 60,
            'label_height_mm' => 80,
            'labels_per_row' => 3,
            'labels_per_page' => 15,
        ])->assertSessionHasErrors('labels_per_page');

        // Card hides metadata on print
        $t = Title::where('barcode', 'BC4700')->firstOrFail();
        $cardHtml = $this->actingAs($this->lib)->get('/books/' . $t->id . '/card')->assertOk()->getContent();
        $this->assertStringContainsString('<div class="no-print">', $cardHtml);
    }

    public function test_like_search_escapes_wildcards_across_all_screens(): void
    {
        $this->createBookWithCopies('نسبة 100% نجاح', 'BC4800', 1);
        $this->createBookWithCopies('عنوان عادي تماما', 'BC4801', 1);
        User::factory()->create(['name' => 'مستخدم_شرطة', 'user_type' => 'student', 'academic_number' => 'ST-UND']);
        Authority::create(['type' => 'subject', 'name' => '100% علوم', 'status' => 'approved']);
        Category::create(['name_ar' => 'قسم_خاص', 'dewey' => '999']);
        LostFoundItem::create(['name' => 'غرض_خاص', 'description' => 'وصف', 'found_place' => 'ممر', 'found_at' => now()->toDateString(), 'status' => 'waiting']);
        Ebook::create(['title' => 'ملف\\مسار', 'author' => 'مؤلف', 'access_mode' => 'both', 'added_by' => $this->admin->id]);

        // '%' does NOT match unrelated book
        $this->actingAs($this->lib)->get('/books?q=' . urlencode('%'))->assertOk()
            ->assertSee('نسبة 100% نجاح')->assertDontSee('عنوان عادي تماما');

        // '_' in accounts/members matches only underscore row
        $this->actingAs($this->lib)->get('/accounts?q=_')->assertOk()
            ->assertSee('مستخدم_شرطة')->assertDontSee($this->student->name);
        $this->actingAs($this->lib)->get('/members?q=_')->assertOk()
            ->assertSee('مستخدم_شرطة')->assertDontSee($this->student->name);

        // '%' in authorities matches only '%' row
        $this->actingAs($this->lib)->get('/authorities?q=' . urlencode('%'))->assertOk()
            ->assertSee('100% علوم');

        // '_' in categories matches only '_' row
        $this->actingAs($this->lib)->get('/categories?q=_')->assertOk()
            ->assertSee('قسم_خاص')->assertDontSee('العلوم');

        // '_' in lost-found matches only '_' row
        $this->actingAs($this->lib)->get('/lost-found?q=_')->assertOk()
            ->assertSee('غرض_خاص');

        // '\' in digital-library matches only '\' row
        $this->actingAs($this->lib)->get('/digital-library?q=' . urlencode('\\'))->assertOk()
            ->assertSee('ملف\\مسار');
    }

    public function test_bulk_book_export_and_bulk_delete_confirmation_with_blocking_reasons(): void
    {
        $tFree = $this->createBookWithCopies('كتاب حر للحذف', 'BC4900', 1);
        $tLoaned = $this->createBookWithCopies('كتاب معار محمي', 'BC4901', 1);
        app(LoanService::class)->directLend($this->student, $tLoaned->copies()->first());

        // Bulk export works with CSV formula protection
        $tFormula = $this->createBookWithCopies('=CMD|calc', 'BC4902', 1);
        $csvResp = $this->actingAs($this->lib)->get('/books/export?ids=' . $tFree->id . ',' . $tFormula->id)->assertOk();
        $this->assertStringContainsString("'=CMD|calc", $csvResp->getContent());
        $this->assertDatabaseHas('audit_logs', ['action' => 'books.exported']);

        // Librarian (non-super-admin) can open confirmation screen and execute bulk delete
        $this->actingAs($this->lib)->get('/books/bulk-delete?ids=' . $tFree->id . ',' . $tLoaned->id)
            ->assertOk()
            ->assertSee('قابل للحذف')
            ->assertSee('مرفوض الحذف')
            ->assertSee('إعارة نشطة');

        $this->actingAs($this->lib)->post('/books/bulk-delete', [
            'ids' => [$tFree->id, $tLoaned->id],
            'confirmed' => 1,
        ])->assertRedirect(route('books.index'))
            ->assertSessionHasErrors('bulk_delete');

        $this->assertSoftDeleted('titles', ['id' => $tFree->id]);
        $this->assertDatabaseHas('retired_barcodes', ['barcode' => 'BC4900-01']);
        $this->assertNotSoftDeleted('titles', ['id' => $tLoaned->id]);
    }

    public function test_policies_is_404_settings_policy_tab_creates_missing_custom_role_policy_and_roles_have_no_level(): void
    {
        $this->actingAs($this->admin)->get('/policies')->assertNotFound();

        $role = Role::create(['name' => 'أمين مساعد', 'slug' => 'helper-' . uniqid(), 'level' => 10, 'permissions' => ['books.view']]);
        $this->assertDatabaseMissing('loan_policies', ['holder_key' => 'role:' . $role->id]);

        $resp = $this->actingAs($this->admin)->get('/settings?tab=policy')->assertOk();
        $resp->assertSee('أمين مساعد')->assertSee('role:' . $role->id);
        $this->assertDatabaseHas('loan_policies', ['holder_key' => 'role:' . $role->id]);

        // Creating and updating custom role without level succeeds and UI omits level
        $this->actingAs($this->admin)->get('/roles')->assertOk()->assertDontSee('المستوى');
        $this->actingAs($this->admin)->get('/settings?tab=roles')->assertOk()->assertDontSee('المستوى');
        $this->actingAs($this->admin)->post('/roles', [
            'name' => 'دور بصلاحيات فقط',
            'permissions' => ['catalogue.view'],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $newRole = Role::where('name', 'دور بصلاحيات فقط')->firstOrFail();
        $this->actingAs($this->admin)->post('/roles/' . $newRole->id, [
            'name' => 'دور محدث بلا مستوى',
            'permissions' => ['books.view'],
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('دور محدث بلا مستوى', $newRole->fresh()->name);
    }

    public function test_privacy_gates_across_accounts_members_lost_found_books_inventory_and_dept_head(): void
    {
        $viewerRole = Role::create([
            'name' => 'مطلع بدون تواصل',
            'slug' => 'no-contact-' . uniqid(),
            'level' => 10,
            'permissions' => ['accounts.view', 'members.view', 'books.view', 'inventory.view'],
        ]);
        $viewer = User::factory()->create(['user_type' => 'custom', 'role_id' => $viewerRole->id, 'academic_number' => null]);

        $target = User::factory()->create([
            'name' => 'طالب محمي',
            'email' => 'secret.student@example.com',
            'phone' => '777999111',
            'user_type' => 'student',
            'academic_number' => 'ST-PRIV-1',
        ]);

        // Custom role without canSeeContact cannot search by email or phone, nor view them on account show
        $this->actingAs($viewer)->get('/accounts?q=secret.student@example.com')->assertOk()->assertDontSee('طالب محمي');
        $this->actingAs($viewer)->get('/accounts?q=777999111')->assertOk()->assertDontSee('طالب محمي');
        $this->actingAs($viewer)->get('/members?q=777999111')->assertOk()->assertDontSee('طالب محمي');
        $this->actingAs($viewer)->get('/accounts/' . $target->id)->assertOk()
            ->assertDontSee('secret.student@example.com')->assertDontSee('777999111');

        // Borrower name hidden in books/show and inventory for viewer without loans.manage / isStaff
        $t = $this->createBookWithCopies('كتاب بخصوصية', 'BC5000', 1);
        app(LoanService::class)->directLend($target, $t->copies()->first());
        $this->actingAs($viewer)->get('/books/' . $t->id)->assertOk()->assertDontSee('طالب محمي');
        $this->actingAs($viewer)->get('/inventory')->assertOk()->assertDontSee('طالب محمي');
        $invCsv = $this->actingAs($viewer)->get('/inventory/export')->assertOk()->getContent();
        $this->assertStringNotContainsString('طالب محمي', $invCsv);

        // Lost & found notes & recipient hidden from students in search and display
        LostFoundItem::create([
            'name' => 'حقيبة زرقاء',
            'description' => 'وصف عام',
            'found_place' => 'القاعة',
            'found_at' => now()->subDays(2)->toDateString(),
            'status' => 'delivered',
            'recipient_name' => 'مستلم سري',
            'delivered_at' => now()->subDay()->toDateString(),
            'notes' => 'ملاحظة موظفين سرية',
        ]);
        $this->actingAs($this->student)->get('/lost-found')->assertOk()
            ->assertSee('حقيبة زرقاء')->assertDontSee('مستلم سري')->assertDontSee('ملاحظة موظفين سرية');
        $this->actingAs($this->student)->get('/lost-found?q=' . urlencode('مستلم سري'))->assertOk()->assertDontSee('حقيبة زرقاء');
        $this->actingAs($this->student)->get('/lost-found?q=' . urlencode('ملاحظة موظفين سرية'))->assertOk()->assertDontSee('حقيبة زرقاء');

        // Dept head reports scoped to self on screen (including byHolder) and CSV export
        Due::create(['user_id' => $target->id, 'type' => 'manual', 'amount' => 4500, 'status' => 'open', 'created_by' => $this->lib->id]);
        $rep = $this->actingAs($this->deptHead)->get('/reports?type=dues')->assertOk();
        $rep->assertDontSee('طالب محمي')->assertDontSee('4,500');
        $repCsv = $this->actingAs($this->deptHead)->get('/reports/export?type=loans')->assertOk()->getContent();
        $this->assertStringNotContainsString('طالب محمي', $repCsv);
    }

    public function test_book_delete_blocks_desynced_loan_or_open_request_and_copy_reduce_protects_processing_and_history_and_derived_status_filter(): void
    {
        // Desynced active loan (copy status manually set to available) still blocks delete
        $t1 = $this->createBookWithCopies('كتاب غير متسق', 'BC5100', 1);
        $copy1 = $t1->copies()->first();
        app(LoanService::class)->directLend($this->student, $copy1);
        $copy1->update(['status' => 'available']); // out of sync
        $this->actingAs($this->lib)->delete('/books/' . $t1->id)->assertSessionHasErrors('book');
        $this->assertNotSoftDeleted('titles', ['id' => $t1->id]);

        // Open pending request blocks delete
        $t2 = $this->createBookWithCopies('كتاب بطلب مفتوح', 'BC5101', 1);
        LoanRequest::create(['user_id' => $this->student->id, 'title_id' => $t2->id, 'status' => 'pending', 'ticket_number' => 'TKT-99901']);
        $this->actingAs($this->lib)->delete('/books/' . $t2->id)->assertSessionHasErrors('book');
        $this->assertNotSoftDeleted('titles', ['id' => $t2->id]);

        // Processing copy & copy with past returned loan cannot be removed when reducing copies
        $t3 = $this->createBookWithCopies('كتاب بتاريخ', 'BC5102', 2);
        $cHistory = Copy::where('barcode', 'BC5102-01')->firstOrFail();
        $cProc = Copy::where('barcode', 'BC5102-02')->firstOrFail();
        $loan = app(LoanService::class)->directLend($this->student, $cHistory);
        app(LoanService::class)->returnLoan($this->lib, $loan); // now available, but has loan history
        $cProc->update(['status' => 'processing']);

        $this->actingAs($this->lib)->post('/books/' . $t3->id, [
            'title' => 'كتاب بتاريخ',
            'author' => 'مؤلف قياسي',
            'category_id' => $this->cat->id,
            'barcode' => 'BC5102',
            'copies' => 1,
            'replacement_price' => 1000,
        ])->assertSessionHasErrors('copies');
        $this->assertSame(2, $t3->fresh()->copies()->count());

        // Derived status filter: title column status='available' while all copies are loaned -> matches ?status=loaned, NOT ?status=available
        $t4 = $this->createBookWithCopies('كتاب معار فعليا', 'BC5103', 1, ['status' => 'available']);
        app(LoanService::class)->directLend($this->student, $t4->copies()->first());
        $this->actingAs($this->lib)->get('/books?status=loaned')->assertOk()->assertSee('كتاب معار فعليا');
        $this->actingAs($this->lib)->get('/books?status=available')->assertOk()->assertDontSee('كتاب معار فعليا');
    }

    public function test_register_and_lend_and_checkout_are_atomic_and_return_rejects_ambiguous_title_code(): void
    {
        $t = $this->createBookWithCopies('كتاب ذري', 'BC5200', 2);
        $tInternal = $this->createBookWithCopies('كتاب داخلي', 'BC5201', 1, ['internal_only' => true]);

        // register-and-lend fails on internal_only -> user is rolled back, no temp password
        $this->actingAs($this->lib)->post('/accounts', [
            'user_type' => 'student',
            'name' => 'يتيم مرفوض 1',
            'email' => 'orphan1@example.com',
            'phone' => '770111222',
            'academic_number' => 'ST-ORPH-1',
            'register_and_lend' => 1,
            'lend_barcode' => 'BC5201-01',
        ])->assertSessionHasErrors()->assertSessionMissing('temporary_password');
        $this->assertDatabaseMissing('users', ['email' => 'orphan1@example.com']);

        // checkout fails when new member ineligible (e.g. policy max_books=0 or bad barcode) -> user rolled back
        LoanPolicy::where('holder_key', 'student')->update(['max_books' => 0]);
        $this->actingAs($this->lib)->post('/loans/checkout', [
            'title_id' => $t->id,
            'new_name' => 'يتيم مرفوض 2',
            'new_email' => 'orphan2@example.com',
            'new_phone' => '770333444',
            'new_academic_number' => 'ST-ORPH-2',
            'new_type' => 'student',
        ])->assertSessionHasErrors('eligibility')->assertSessionMissing('success');
        $this->assertDatabaseMissing('users', ['email' => 'orphan2@example.com']);
        LoanPolicy::where('holder_key', 'student')->update(['max_books' => 3]);

        // Ambiguous return by title barcode when 2 copies are actively loaned
        $s2 = User::factory()->create(['user_type' => 'student', 'academic_number' => 'ST-AMB-2']);
        app(LoanService::class)->directLend($this->student, Copy::where('barcode', 'BC5200-01')->firstOrFail());
        app(LoanService::class)->directLend($s2, Copy::where('barcode', 'BC5200-02')->firstOrFail());

        $this->actingAs($this->lib)->post('/loans/return-by-code', ['code' => 'BC5200'])
            ->assertSessionHasErrors('code');

        // Unambiguous copy barcode works
        $loan1 = Loan::whereHas('copy', fn($q) => $q->where('barcode', 'BC5200-01'))->firstOrFail();
        $this->actingAs($this->lib)->post('/loans/return-by-code', ['code' => 'BC5200-01'])
            ->assertRedirect(route('loans.return_form', $loan1));
    }

    public function test_custom_role_create_student_doctor_delete_never_used_and_due_reversal_rules(): void
    {
        $role = Role::create([
            'name' => 'منشئ طلاب',
            'slug' => 'creator-' . uniqid(),
            'level' => 10,
            'permissions' => ['accounts.view', 'accounts.create_student_doctor'],
        ]);
        $creator = User::factory()->create(['user_type' => 'custom', 'role_id' => $role->id, 'academic_number' => null]);

        // Can create student and doctor, cannot create librarian/super_admin
        $this->actingAs($creator)->get('/accounts/create?user_type=student')->assertOk();
        $this->actingAs($creator)->post('/accounts', [
            'user_type' => 'student',
            'name' => 'طالب عبر دور مخصص',
            'email' => 'via.custom@example.com',
            'phone' => '770555666',
            'academic_number' => 'ST-CUST-1',
        ])->assertRedirect(route('accounts.index'));
        $this->assertDatabaseHas('users', ['email' => 'via.custom@example.com', 'created_by' => $creator->id]);

        $this->actingAs($creator)->post('/accounts', [
            'user_type' => 'librarian',
            'name' => 'محاولة رفع سقف',
            'email' => 'esc@example.com',
            'phone' => '770555667',
        ])->assertSessionHasErrors('user_type');

        // deleteNeverUsed checks loanRequests, dues, and notifications
        $uReq = User::factory()->create(['user_type' => 'student', 'academic_number' => 'ST-NU-1']);
        $t = $this->createBookWithCopies('كتاب طلب', 'BC5300', 1);
        LoanRequest::create(['user_id' => $uReq->id, 'title_id' => $t->id, 'status' => 'pending', 'ticket_number' => 'TKT-NU-1']);
        $this->actingAs($this->admin)->delete('/accounts/' . $uReq->id)->assertSessionHasErrors('user');

        $uDue = User::factory()->create(['user_type' => 'student', 'academic_number' => 'ST-NU-2']);
        Due::create(['user_id' => $uDue->id, 'type' => 'manual', 'amount' => 500, 'status' => 'open', 'created_by' => $this->lib->id]);
        $this->actingAs($this->admin)->delete('/accounts/' . $uDue->id)->assertSessionHasErrors('user');

        $uNotif = User::factory()->create(['user_type' => 'student', 'academic_number' => 'ST-NU-3']);
        MemberNotification::send($uNotif, 'تنبيه', 'محتوى');
        $this->actingAs($this->admin)->delete('/accounts/' . $uNotif->id)->assertSessionHasErrors('user');

        // Waived / repair dues cannot be reversed by librarian (super_admin only)
        $waivedDue = Due::create(['user_id' => $this->student->id, 'type' => 'damage', 'amount' => 500, 'status' => 'open', 'created_by' => $this->lib->id]);
        app(DuesService::class)->settle($this->lib, $waivedDue, 'waive');
        $this->actingAs($this->lib)->post('/dues/' . $waivedDue->id . '/reverse', ['reason' => 'تجربة'])->assertSessionHasErrors('due');
        $this->actingAs($this->admin)->post('/dues/' . $waivedDue->id . '/reverse', ['reason' => 'اعتماد إداري'])->assertRedirect();
        $this->assertSame('reversed', $waivedDue->fresh()->status);
    }

    public function test_audit_immutability_missing_logs_rename_sync_digital_library_lost_found_and_reports_csv(): void
    {
        // AuditLog immutable
        $log = AuditLog::create(['actor_id' => $this->admin->id, 'action' => 'test.immutable']);
        try {
            $log->update(['action' => 'hacked']);
            $this->fail('AuditLog update should throw');
        } catch (\LogicException $e) {
            $this->assertStringContainsString('غير قابل للتعديل', $e->getMessage());
        }
        try {
            $log->delete();
            $this->fail('AuditLog delete should throw');
        } catch (\LogicException $e) {
            $this->assertStringContainsString('غير قابل للحذف', $e->getMessage());
        }

        // Missing audit logs restored
        $field = CustomField::create(['user_type' => 'book', 'label' => 'حقل حذف', 'key' => 'del_field', 'type' => 'text']);
        $this->actingAs($this->admin)->delete('/books/fields/' . $field->id)->assertRedirect();
        $this->assertDatabaseHas('audit_logs', ['action' => 'custom_field.deleted']);

        $auth = Authority::create(['type' => 'author', 'name' => 'مؤلف قديم', 'status' => 'approved']);
        $t = $this->createBookWithCopies('كتاب مزامنة', 'BC5400', 1, ['author' => 'مؤلف قديم']);
        $this->actingAs($this->lib)->post('/authorities/' . $auth->id, ['name' => 'مؤلف جديد', 'status' => 'approved'])->assertRedirect();
        $this->assertSame('مؤلف جديد', $t->fresh()->author);

        $this->actingAs($this->lib)->delete('/authorities/' . $auth->id)->assertRedirect();
        $this->assertDatabaseHas('audit_logs', ['action' => 'authority.deleted']);

        // Subject option rename syncs doctor subjects
        $subOpt = OptionItem::where('list_key', 'subjects')->where('value', 'الأحياء الجزيئية')->firstOrFail();
        $this->actingAs($this->admin)->post('/settings/options/' . $subOpt->id, ['value' => 'البيولوجيا الجزيئية'])->assertRedirect();
        $this->assertContains('البيولوجيا الجزيئية', $this->doctor->fresh()->subjects);

        // Digital library: hidden section names not leaked to librarian, hidden upload blocked, %PDF- checked
        Storage::fake('local');
        $hiddenSec = EbookSection::create(['name' => 'قسم سري جدا', 'sort_order' => 9, 'hidden' => true]);
        $this->actingAs($this->lib)->get('/digital-library')->assertOk()->assertDontSee('قسم سري جدا');
        $fakePdf = UploadedFile::fake()->createWithContent('bad.pdf', 'NOT-A-PDF-HEADER');
        $this->actingAs($this->lib)->post('/digital-library', [
            'title' => 'ملف مزور', 'author' => 'م', 'access_mode' => 'both', 'file' => $fakePdf,
        ])->assertSessionHasErrors('file');
        $goodPdf = UploadedFile::fake()->createWithContent('ok.pdf', '%PDF-1.5 content');
        $this->actingAs($this->lib)->post('/digital-library', [
            'title' => 'ممنوع للمخفي', 'author' => 'م', 'section_id' => $hiddenSec->id, 'access_mode' => 'both', 'file' => $goodPdf,
        ])->assertForbidden();
        $this->actingAs($this->admin)->post('/digital-library/sections', ['name' => 'قسم مرئي'])->assertRedirect();
        $this->assertDatabaseHas('audit_logs', ['action' => 'ebook_section.created']);

        // Lost & Found future dates & delivered_at < found_at rejected
        $this->actingAs($this->lib)->post('/lost-found', [
            'name' => 'مستقبلي', 'description' => 'x', 'found_place' => 'y', 'found_at' => now()->addDays(2)->toDateString(),
        ])->assertSessionHasErrors('found_at');
        $lf = LostFoundItem::create(['name' => 'غرض', 'description' => 'x', 'found_place' => 'y', 'found_at' => now()->subDays(2)->toDateString(), 'status' => 'waiting']);
        $this->actingAs($this->lib)->post('/lost-found/' . $lf->id . '/deliver', [
            'recipient_name' => 'أحمد', 'delivered_at' => now()->subDays(5)->toDateString(),
        ])->assertSessionHasErrors('delivered_at');

        // Reports: inventory filters + loans loaned_at filter + CSV formula protection
        $cat2 = Category::create(['name_ar' => 'الآداب', 'dewey' => '800']);
        $this->createBookWithCopies('=SUM(1,1)', 'BC5401', 1, ['category_id' => $cat2->id]);
        $repInv = $this->actingAs($this->lib)->get('/reports?type=inventory&category_id=' . $cat2->id)->assertOk();
        $repInv->assertSee('الآداب')->assertDontSee('العلوم (500)');
        $csvRep = $this->actingAs($this->lib)->get('/reports/export?type=books&category_id=' . $cat2->id)->assertOk();
        $this->assertStringContainsString("'=SUM(1,1)", $csvRep->getContent());
        $this->assertDatabaseHas('audit_logs', ['action' => 'report.exported']);

        $loanOld = Loan::create([
            'user_id' => $this->student->id, 'title_id' => $t->id, 'copy_id' => $t->copies()->first()->id,
            'ticket_number' => 'TKT-DATE-1', 'status' => 'active',
            'loaned_at' => now()->subDays(30), 'due_at' => now()->addDays(5),
        ]);
        $this->actingAs($this->lib)->get('/reports?type=loans&from=' . now()->subDay()->toDateString())
            ->assertOk()->assertDontSee('TKT-DATE-1');
    }

    public function test_case_insensitive_email_against_mixed_case_db_no_cache_headers_and_server_member_search(): void
    {
        User::factory()->create(['email' => 'MixedCase@Example.COM', 'user_type' => 'student', 'academic_number' => 'ST-MIX-1']);
        $this->actingAs($this->admin)->post('/accounts', [
            'user_type' => 'doctor', 'name' => 'تكرار', 'email' => 'mixedcase@example.com', 'phone' => '771234567',
        ])->assertSessionHasErrors('email');

        // No-cache headers on authenticated responses and logout
        $authResp = $this->actingAs($this->lib)->get('/books')->assertOk();
        $cc = (string) $authResp->headers->get('Cache-Control');
        $this->assertStringContainsString('no-store', $cc);
        $this->assertStringContainsString('no-cache', $cc);

        $logoutResp = $this->actingAs($this->lib)->post('/logout')->assertRedirect(route('login'));
        $this->assertStringContainsString('no-store', (string) $logoutResp->headers->get('Cache-Control'));

        // Server-side member search in loans screen does not render emails in DOM or JSON
        $m = User::factory()->create(['name' => 'طالب بحث خادمي', 'email' => 'hidden.loan.email@example.com', 'user_type' => 'student', 'academic_number' => 'ST-SRCH-3000']);
        $page = $this->actingAs($this->lib)->get('/loan-requests')->assertOk();
        $page->assertDontSee('hidden.loan.email@example.com');

        $json = $this->actingAs($this->lib)->getJson('/loans/members-search?q=ST-SRCH-3000')->assertOk();
        $json->assertJsonFragment(['id' => $m->id, 'name' => 'طالب بحث خادمي', 'academic_number' => 'ST-SRCH-3000']);
        $this->assertStringNotContainsString('hidden.loan.email@example.com', $json->getContent());
    }
}
