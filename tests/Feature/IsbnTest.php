<?php

namespace Tests\Feature;

use App\Models\{Category, LoanPolicy, OptionItem, Setting, Title, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class IsbnTest extends TestCase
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
        $this->student = User::factory()->create(['user_type' => 'student', 'academic_number' => 'ST-ISBN']);
        $this->cat = Category::create(['name_ar' => 'العلوم', 'dewey' => '500']);
    }

    private function bookPayload(array $over = []): array
    {
        return array_merge([
            'title' => 'كتاب اختبار ISBN',
            'author' => 'مؤلف',
            'category_id' => $this->cat->id,
            'copies' => 2,
            'replacement_price' => 500,
        ], $over);
    }

    public function test_valid_isbn10_with_hyphens_and_x_is_converted_and_stored_as_isbn13(): void
    {
        // 0-8044-2957-X -> 9780804429573
        $this->actingAs($this->lib)
            ->post('/books', $this->bookPayload(['isbn' => '0-8044-2957-x', 'barcode' => 'BC-I1']))
            ->assertRedirect(route('books.index'))
            ->assertSessionHasNoErrors();

        $title = Title::where('barcode', 'BC-I1')->firstOrFail();
        $this->assertSame('9780804429573', $title->isbn);
    }

    public function test_valid_isbn13_with_spaces_is_stored_normalized_without_spaces(): void
    {
        $this->actingAs($this->lib)
            ->post('/books', $this->bookPayload(['isbn' => '978 0 13 110362 7', 'barcode' => 'BC-I2']))
            ->assertRedirect(route('books.index'))
            ->assertSessionHasNoErrors();

        $title = Title::where('barcode', 'BC-I2')->firstOrFail();
        $this->assertSame('9780131103627', $title->isbn);
    }

    public function test_invalid_check_digit_in_isbn10_or_isbn13_is_rejected_and_not_saved(): void
    {
        $this->actingAs($this->lib)
            ->post('/books', $this->bookPayload(['isbn' => '0-13-110362-9', 'barcode' => 'BC-BAD10']))
            ->assertSessionHasErrors('isbn');
        $this->assertDatabaseMissing('titles', ['barcode' => 'BC-BAD10']);

        $this->actingAs($this->lib)
            ->post('/books', $this->bookPayload(['isbn' => '978-0-13-110362-0', 'barcode' => 'BC-BAD13']))
            ->assertSessionHasErrors('isbn');
        $this->assertDatabaseMissing('titles', ['barcode' => 'BC-BAD13']);

        // ISBN-13 not starting with 978 or 979 is rejected
        $this->actingAs($this->lib)
            ->post('/books', $this->bookPayload(['isbn' => '9770000000000', 'barcode' => 'BC-BADPFX']))
            ->assertSessionHasErrors('isbn');
        $this->assertDatabaseMissing('titles', ['barcode' => 'BC-BADPFX']);
    }

    public function test_isbn_with_invalid_length_is_rejected(): void
    {
        foreach (['12345', '12345678901', '97801311036270'] as $bad) {
            $this->actingAs($this->lib)
                ->post('/books', $this->bookPayload(['isbn' => $bad, 'title' => 'طول خاطئ']))
                ->assertSessionHasErrors('isbn');
        }
        $this->assertDatabaseMissing('titles', ['title' => 'طول خاطئ']);
    }

    public function test_duplicate_edition_in_old_or_new_format_is_rejected_with_guidance(): void
    {
        // Save with ISBN-13 first
        $this->actingAs($this->lib)
            ->post('/books', $this->bookPayload(['title' => 'لغة C', 'isbn' => '978-0-13-110362-7', 'barcode' => 'BC-C1']))
            ->assertRedirect(route('books.index'));

        // Re-entering same edition using ISBN-10 (0-13-110362-8) is rejected
        $this->actingAs($this->lib)
            ->post('/books', $this->bookPayload(['title' => 'لغة C مكرر', 'isbn' => '0-13-110362-8', 'barcode' => 'BC-C2']))
            ->assertSessionHasErrors('isbn');
        $this->assertDatabaseMissing('titles', ['barcode' => 'BC-C2']);

        // Second edition with a different ISBN is allowed
        $this->actingAs($this->lib)
            ->post('/books', $this->bookPayload(['title' => 'لغة C ط2', 'isbn' => '978-0-13-235088-4', 'barcode' => 'BC-C3']))
            ->assertRedirect(route('books.index'))
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('titles', ['barcode' => 'BC-C3', 'isbn' => '9780132350884']);
    }

    public function test_multiple_books_without_isbn_are_saved_without_conflict(): void
    {
        $this->actingAs($this->lib)
            ->post('/books', $this->bookPayload(['title' => 'مخطوط 1', 'isbn' => null, 'barcode' => 'BC-NO1']))
            ->assertRedirect(route('books.index'));
        $this->actingAs($this->lib)
            ->post('/books', $this->bookPayload(['title' => 'مخطوط 2', 'isbn' => '', 'barcode' => 'BC-NO2']))
            ->assertRedirect(route('books.index'));

        $this->assertSame(2, Title::whereNull('isbn')->count());
    }

    public function test_search_by_isbn10_finds_book_stored_as_isbn13_and_vice_versa(): void
    {
        // Stored via ISBN-10 -> saved as 9780131103627
        $this->actingAs($this->lib)
            ->post('/books', $this->bookPayload(['title' => 'البرمجة بلغة C', 'isbn' => '0-13-110362-8', 'barcode' => 'BC-S1']))
            ->assertRedirect(route('books.index'));

        // Search with ISBN-13 (with spaces) finds it
        $this->actingAs($this->student)
            ->get('/catalogue?q=' . urlencode('978 0 13 110362 7'))
            ->assertOk()
            ->assertSee('البرمجة بلغة C');

        // Search with ISBN-10 (with hyphens) in /books finds it
        $this->actingAs($this->lib)
            ->get('/books?q=' . urlencode('0-13-110362-8'))
            ->assertOk()
            ->assertSee('البرمجة بلغة C');
    }

    public function test_printed_card_shows_isbn_text_and_copy_labels_show_copy_barcode(): void
    {
        $this->actingAs($this->lib)
            ->post('/books', $this->bookPayload(['title' => 'كتاب البطاقة', 'isbn' => '0-13-110362-8', 'barcode' => 'BC9800', 'copies' => 2]))
            ->assertRedirect(route('books.index'));

        $title = Title::where('barcode', 'BC9800')->firstOrFail();

        $this->actingAs($this->lib)
            ->get('/books/' . $title->id . '/card')
            ->assertOk()
            ->assertSee('9780131103627')
            ->assertSee('BC9800-01')
            ->assertSee('BC9800-02');
    }
}
