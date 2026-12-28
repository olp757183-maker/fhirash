<?php

namespace Tests\Feature;

use App\Models\{Category, Copy, DamageRecord, Loan, LoanPolicy, OptionItem, Setting, ShelfAuditSession, Title, User};
use App\Support\Code128;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BarcodeLabelsTest extends TestCase
{
    use RefreshDatabase;

    protected User $lib;
    protected User $student;
    protected Category $cat;

    protected function setUp(): void
    {
        parent::setUp();
        LoanPolicy::ensureDefaults();
        Setting::set('timezone', 'Asia/Aden');
        OptionItem::ensureDefaults();
        $this->lib = User::factory()->create(['user_type' => 'librarian', 'academic_number' => null]);
        $this->student = User::factory()->create(['user_type' => 'student', 'academic_number' => 'ST-BC1']);
        $this->cat = Category::create(['name_ar' => 'العلوم', 'dewey' => '500']);
    }

    public function test_code128_patterns_are_valid_iso15417_and_svg_is_generated_offline(): void
    {
        $ref = new \ReflectionClass(Code128::class);
        $patterns = $ref->getConstant('PATTERNS');
        $this->assertCount(107, $patterns);
        foreach ($patterns as $i => $pat) {
            $sum = array_sum(array_map('intval', str_split($pat)));
            $this->assertSame($i === 106 ? 13 : 11, $sum, "Invalid module sum at Code128 index {$i}");
        }

        $svg = Code128::svg('BC1001-01');
        $this->assertStringContainsString('<svg', $svg);
        $this->assertStringContainsString('<rect', $svg);
        $this->assertStringContainsString('BC1001-01', $svg);
    }

    public function test_single_book_card_shows_scannable_svg_barcode_text_code_and_dewey(): void
    {
        $this->actingAs($this->lib)->post('/books', [
            'title' => 'مقدمة الفيزياء', 'author' => 'د. أحمد', 'category_id' => $this->cat->id,
            'barcode' => 'BC5001', 'copies' => 2, 'dewey_code' => '530', 'shelf' => 'A-1', 'replacement_price' => 500,
        ])->assertRedirect(route('books.index'));

        $title = Title::where('barcode', 'BC5001')->firstOrFail();

        $resp = $this->actingAs($this->lib)->get('/books/' . $title->id . '/card')->assertOk();
        $resp->assertSee('<svg', false)
            ->assertSee('BC5001-01')
            ->assertSee('BC5001-02')
            ->assertSee($title->code)
            ->assertSee('530')
            ->assertSee('@media print', false);
    }

    public function test_bulk_labels_print_one_sticker_per_copy_for_selected_books(): void
    {
        $this->actingAs($this->lib)->post('/books', [
            'title' => 'الكتاب الأول', 'author' => 'م1', 'category_id' => $this->cat->id,
            'barcode' => 'BC6001', 'copies' => 2, 'dewey_code' => '510', 'replacement_price' => 400,
        ])->assertRedirect();
        $this->actingAs($this->lib)->post('/books', [
            'title' => 'الكتاب الثاني', 'author' => 'م2', 'category_id' => $this->cat->id,
            'barcode' => 'BC6002', 'copies' => 3, 'dewey_code' => '520', 'replacement_price' => 400,
        ])->assertRedirect();

        $t1 = Title::where('barcode', 'BC6001')->firstOrFail();
        $t2 = Title::where('barcode', 'BC6002')->firstOrFail();

        $resp = $this->actingAs($this->lib)
            ->get('/books/labels?ids=' . $t1->id . ',' . $t2->id)
            ->assertOk();

        $resp->assertSee('5 ملصقًا')
            ->assertSee('BC6001-01')->assertSee('BC6001-02')
            ->assertSee('BC6002-01')->assertSee('BC6002-02')->assertSee('BC6002-03')
            ->assertSee($t1->code)->assertSee($t2->code)
            ->assertSee('510')->assertSee('520');
    }

    public function test_lend_return_and_shelf_audit_accept_both_scanner_and_manual_input_in_same_field(): void
    {
        $this->actingAs($this->lib)->post('/books', [
            'title' => 'كتاب الإعارة', 'author' => 'مؤلف', 'category_id' => $this->cat->id,
            'barcode' => 'BC7001', 'copies' => 2, 'shelf' => 'R-1', 'replacement_price' => 500,
        ])->assertRedirect();

        // 1. Lend copy 1 via scanner exact barcode
        $this->actingAs($this->lib)->post('/loans/direct-lend', [
            'member_id' => $this->student->id, 'barcode' => 'BC7001-01',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $loan1 = Loan::whereHas('copy', fn($q) => $q->where('barcode', 'BC7001-01'))->firstOrFail();
        $this->assertSame('loaned', $loan1->copy->status);

        // 2. Lend copy 2 via manual lowercase typing with whitespace in the same field (to a second student)
        $student2 = User::factory()->create(['user_type' => 'student', 'academic_number' => 'ST-BC2']);
        $this->actingAs($this->lib)->post('/loans/direct-lend', [
            'member_id' => $student2->id, 'barcode' => ' bc7001-02 ',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $loan2 = Loan::whereHas('copy', fn($q) => $q->where('barcode', 'BC7001-02'))->firstOrFail();
        $this->assertSame('loaned', $loan2->copy->status);

        // 3. Return by scanner (exact) and manual lowercase in the same code field
        $this->actingAs($this->lib)->post('/loans/return-by-code', ['code' => 'BC7001-01'])
            ->assertRedirect(route('loans.return_form', $loan1));
        $this->actingAs($this->lib)->post('/loans/return-by-code', ['code' => ' bc7001-02 '])
            ->assertRedirect(route('loans.return_form', $loan2));

        // Return both loans so copies are available for shelf audit
        $this->actingAs($this->lib)->post('/loans/' . $loan1->id . '/return', ['condition' => 'normal'])->assertRedirect();
        $this->actingAs($this->lib)->post('/loans/' . $loan2->id . '/return', ['condition' => 'normal'])->assertRedirect();

        // 4. Shelf audit accepts both exact scanner input and manual lowercase input in the same field
        $this->actingAs($this->lib)->post('/shelf-audit', ['shelf' => 'R-1'])->assertRedirect();
        $session = ShelfAuditSession::firstOrFail();

        $this->actingAs($this->lib)->post('/shelf-audit/' . $session->id . '/scan', ['barcode' => 'BC7001-01'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->actingAs($this->lib)->post('/shelf-audit/' . $session->id . '/scan', ['barcode' => ' bc7001-02 '])
            ->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame(2, $session->scans()->count());
    }

    public function test_deleted_or_written_off_copy_barcode_is_never_reused(): void
    {
        $this->actingAs($this->lib)->post('/books', [
            'title' => 'كتاب عدم التكرار', 'author' => 'مؤلف', 'category_id' => $this->cat->id,
            'barcode' => 'BC8001', 'copies' => 2, 'replacement_price' => 500,
        ])->assertRedirect();

        $title = Title::where('barcode', 'BC8001')->firstOrFail();
        $copy1 = Copy::where('barcode', 'BC8001-01')->firstOrFail();

        // Write off copy 1 (BC8001-01) and soft-delete copy 2 (BC8001-02) via reducing copies to 1
        $copy1->update(['status' => 'damaged']);
        $dmg = DamageRecord::create([
            'user_id' => $this->student->id, 'title_id' => $title->id, 'copy_id' => $copy1->id,
            'kind' => 'damaged', 'status' => 'processing', 'recorded_by' => $this->lib->id,
        ]);
        $this->actingAs($this->lib)->post('/damage/' . $dmg->id . '/write-off', [
            'reason' => 'تلف غير قابل للإصلاح',
        ])->assertRedirect();
        $this->assertSame('written_off', $copy1->fresh()->status);

        // Soft-delete copy 2 by reducing total copies from 2 to 1 (written_off counts as occupied=1)
        $this->actingAs($this->lib)->post('/books/' . $title->id, [
            'title' => 'كتاب عدم التكرار', 'author' => 'مؤلف', 'category_id' => $this->cat->id,
            'barcode' => 'BC8001', 'copies' => 1, 'replacement_price' => 500,
        ])->assertRedirect();
        $this->assertSoftDeleted('copies', ['barcode' => 'BC8001-02']);

        // Now add a new copy (copies=2) -> must generate BC8001-03, NEVER BC8001-01 or BC8001-02
        $this->actingAs($this->lib)->post('/books/' . $title->id, [
            'title' => 'كتاب عدم التكرار', 'author' => 'مؤلف', 'category_id' => $this->cat->id,
            'barcode' => 'BC8001', 'copies' => 2, 'replacement_price' => 500,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertDatabaseHas('copies', ['title_id' => $title->id, 'barcode' => 'BC8001-03', 'status' => 'available']);
        $this->assertSame(1, Copy::withTrashed()->where('barcode', 'BC8001-01')->count());
        $this->assertSame(1, Copy::withTrashed()->where('barcode', 'BC8001-02')->count());
        $this->assertDatabaseHas('retired_barcodes', ['barcode' => 'BC8001-01', 'reason' => 'written_off']);
        $this->assertDatabaseHas('retired_barcodes', ['barcode' => 'BC8001-02', 'reason' => 'deleted']);

        // Even if force-deleted, retired_barcodes prevents reuse
        Copy::withTrashed()->where('barcode', 'BC8001-02')->firstOrFail()->forceDelete();
        $this->actingAs($this->lib)->post('/books/' . $title->id, [
            'title' => 'كتاب عدم التكرار', 'author' => 'مؤلف', 'category_id' => $this->cat->id,
            'barcode' => 'BC8001', 'copies' => 3, 'replacement_price' => 500,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('copies', ['title_id' => $title->id, 'barcode' => 'BC8001-04']);
    }

    public function test_editing_book_never_changes_existing_copy_barcodes_and_reprint_keeps_same_barcode(): void
    {
        $this->actingAs($this->lib)->post('/books', [
            'title' => 'العنوان الأصلي', 'author' => 'مؤلف', 'category_id' => $this->cat->id,
            'barcode' => 'BC8100', 'copies' => 2, 'shelf' => 'S-1', 'replacement_price' => 500,
        ])->assertRedirect();

        $title = Title::where('barcode', 'BC8100')->firstOrFail();
        $origBarcodes = $title->copies()->orderBy('id')->pluck('barcode')->all();
        $this->assertSame(['BC8100-01', 'BC8100-02'], $origBarcodes);

        // Edit title, shelf, even title barcode, and add a 3rd copy
        $this->actingAs($this->lib)->post('/books/' . $title->id, [
            'title' => 'العنوان المعدل', 'author' => 'مؤلف', 'category_id' => $this->cat->id,
            'barcode' => 'BC8199', 'copies' => 3, 'shelf' => 'S-9', 'replacement_price' => 700,
        ])->assertRedirect();

        $copies = $title->fresh()->copies()->orderBy('id')->pluck('barcode')->all();
        $this->assertSame('BC8100-01', $copies[0]);
        $this->assertSame('BC8100-02', $copies[1]);

        // Reprinting card still prints exact same original barcodes
        $this->actingAs($this->lib)->get('/books/' . $title->id . '/card')
            ->assertOk()->assertSee('BC8100-01')->assertSee('BC8100-02');
    }

    public function test_eastern_arabic_digits_and_missing_or_written_off_barcodes_behave_cleanly(): void
    {
        $this->actingAs($this->lib)->post('/books', [
            'title' => 'كتاب الأرقام العربية', 'author' => 'مؤلف', 'category_id' => $this->cat->id,
            'barcode' => 'BC8200', 'copies' => 2, 'shelf' => 'R-9', 'replacement_price' => 500,
        ])->assertRedirect();

        $title = Title::where('barcode', 'BC8200')->firstOrFail();
        $copy2 = Copy::where('barcode', 'BC8200-02')->firstOrFail();
        $copy2->update(['status' => 'written_off']);

        // 1. Eastern Arabic digits in lend, return, and shelf audit succeed
        $this->actingAs($this->lib)->post('/loans/direct-lend', [
            'member_id' => $this->student->id, 'barcode' => 'BC٨٢٠٠-٠١',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $loan = Loan::whereHas('copy', fn($q) => $q->where('barcode', 'BC8200-01'))->firstOrFail();

        $this->actingAs($this->lib)->post('/loans/return-by-code', ['code' => 'bc٨٢٠٠-٠١'])
            ->assertRedirect(route('loans.return_form', $loan));
        $this->actingAs($this->lib)->post('/loans/' . $loan->id . '/return', ['condition' => 'normal'])->assertRedirect();

        $this->actingAs($this->lib)->post('/shelf-audit', ['shelf' => 'R-9'])->assertRedirect();
        $session = ShelfAuditSession::firstOrFail();
        $this->actingAs($this->lib)->post('/shelf-audit/' . $session->id . '/scan', ['barcode' => 'BC٨٢٠٠-٠١'])
            ->assertRedirect()->assertSessionHasNoErrors();

        // 2. Non-existent barcode gives clear validation errors (no 500)
        $this->actingAs($this->lib)->post('/loans/direct-lend', [
            'member_id' => $this->student->id, 'barcode' => 'NO-SUCH-CODE',
        ])->assertSessionHasErrors('barcode');
        $this->actingAs($this->lib)->post('/loans/return-by-code', ['code' => 'NO-SUCH-CODE'])
            ->assertSessionHasErrors('code');
        $this->actingAs($this->lib)->post('/shelf-audit/' . $session->id . '/scan', ['barcode' => 'NO-SUCH-CODE'])
            ->assertSessionHasErrors('barcode');

        // 3. Written-off barcode gives clear validation errors (no 500)
        $this->actingAs($this->lib)->post('/loans/direct-lend', [
            'member_id' => $this->student->id, 'barcode' => 'BC8200-02',
        ])->assertSessionHasErrors('copy');
        $this->actingAs($this->lib)->post('/loans/return-by-code', ['code' => 'BC8200-02'])
            ->assertSessionHasErrors('code');
        $this->actingAs($this->lib)->post('/shelf-audit/' . $session->id . '/scan', ['barcode' => 'BC8200-02'])
            ->assertSessionHasErrors('barcode');
    }

    public function test_super_admin_can_configure_label_dimensions_and_per_page_chunking(): void
    {
        $admin = User::factory()->create(['user_type' => 'super_admin', 'academic_number' => null]);

        // Librarian cannot edit label settings
        $this->actingAs($this->lib)->post('/settings/labels', [
            'label_width_mm' => 50, 'label_height_mm' => 25, 'labels_per_row' => 2, 'labels_per_page' => 4,
        ])->assertForbidden();

        // Super Admin updates label size & per-page
        $this->actingAs($admin)->post('/settings/labels', [
            'label_width_mm' => 50, 'label_height_mm' => 25, 'labels_per_row' => 2, 'labels_per_page' => 4,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->actingAs($this->lib)->post('/books', [
            'title' => 'كتاب متعدد النسخ', 'author' => 'مؤلف', 'category_id' => $this->cat->id,
            'barcode' => 'BC8300', 'copies' => 5, 'replacement_price' => 500,
        ])->assertRedirect();
        $title = Title::where('barcode', 'BC8300')->firstOrFail();

        // 5 copies with labels_per_page=4 => 2 .bc-page blocks and configured dimensions
        $resp = $this->actingAs($this->lib)->get('/books/' . $title->id . '/card')->assertOk();
        $resp->assertSee('50×25 مم')->assertSee('--bc-cols:2;--bc-w:50mm;--bc-h:25mm');
        $this->assertSame(2, substr_count($resp->getContent(), '<div class="bc-page">'));
    }

    public function test_camera_scanner_buttons_are_present_for_lend_return_shelf_audit_and_register_and_lend(): void
    {
        $this->assertFileExists(public_path('js/barcode-scanner.js'));
        $this->assertGreaterThan(1000, filesize(public_path('js/barcode-scanner.js')));
        $this->assertFileExists(public_path('js/zxing.min.js'));
        $this->assertFileExists(public_path('js/quagga.min.js'));

        $this->actingAs($this->lib)->get('/loan-requests')->assertOk()
            ->assertSee('js/barcode-scanner.js', false)
            ->assertSee('camFileInput', false)
            ->assertSee("openCameraScanner('directBarcodeInput','directLendSubmit',{autoSubmit:true", false)
            ->assertSee("openCameraScanner('returnBarcodeInput','returnByCodeSubmit',{autoSubmit:true})", false);

        $this->actingAs($this->lib)->get('/accounts/register-and-lend')->assertOk()
            ->assertSee("openCameraScanner('lendBarcodeInput','accountCreateSubmit',{autoSubmit:false})", false);

        $this->actingAs($this->lib)->post('/shelf-audit', ['shelf' => 'كل الرفوف'])->assertRedirect();
        $this->actingAs($this->lib)->get('/shelf-audit')->assertOk()
            ->assertSee("openCameraScanner('shelfBarcodeInput','shelfScanSubmit',{autoSubmit:true})", false);
    }
}
