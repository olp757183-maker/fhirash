<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  Schema::create('categories', function(Blueprint $t){
   $t->id(); $t->string('name_ar'); $t->string('name_en')->nullable();
   $t->string('dewey',20)->nullable()->index(); $t->string('icon',16)->default('📚');
   $t->text('description')->nullable(); $t->unsignedInteger('base_count')->default(0);
   $t->softDeletes(); $t->timestamps();
  });
  Schema::table('titles', function(Blueprint $t){
   $t->string('code')->nullable()->unique(); $t->string('title_en')->nullable();
   $t->string('author_en')->nullable(); $t->string('isbn',32)->nullable()->index();
   $t->string('barcode')->nullable()->unique();
   $t->foreignId('category_id')->nullable()->constrained('categories')->nullOnDelete();
   $t->string('shelf',32)->nullable(); $t->string('dewey_code',32)->nullable();
   $t->unsignedSmallInteger('publish_year')->nullable(); $t->string('publisher')->nullable();
   $t->unsignedInteger('purchase_price')->nullable(); $t->unsignedInteger('replacement_price')->nullable();
   $t->string('status')->default('available')->index(); // available|loaned|reserved|damaged|lost
   $t->boolean('internal_only')->default(false);
   $t->string('acq_source')->nullable(); $t->string('acq_from')->nullable();
  });
  Schema::table('copies', function(Blueprint $t){ $t->string('shelf',32)->nullable(); });
  // copy status values extended in app: available|loaned|reserved|damaged|lost|processing|written_off
  Schema::table('users', function(Blueprint $t){
   $t->json('subjects')->nullable(); $t->string('admin_role_label')->nullable();
  });
  Schema::table('dues', function(Blueprint $t){
   $t->foreignId('title_id')->nullable()->constrained('titles')->nullOnDelete();
   $t->string('settlement_mode')->nullable(); // collect|waive|repair
  }); // due status extended: open|settled|waived|repair|reversed
  Schema::table('loans', function(Blueprint $t){ $t->text('return_notes')->nullable(); $t->string('source')->nullable(); });
  Schema::table('loan_requests', function(Blueprint $t){ $t->string('ticket_number')->nullable()->unique(); });
  Schema::create('authorities', function(Blueprint $t){
   $t->id(); $t->string('type')->index(); // author|publisher|subject
   $t->string('name'); $t->string('name_en')->nullable(); $t->text('notes')->nullable();
   $t->string('status')->default('approved')->index(); // approved|pending
   $t->softDeletes(); $t->timestamps(); $t->unique(['type','name']);
  });
  Schema::create('title_custom_values', function(Blueprint $t){
   $t->id(); $t->foreignId('title_id')->constrained()->cascadeOnDelete();
   $t->foreignId('custom_field_id')->constrained()->cascadeOnDelete();
   $t->text('value')->nullable(); $t->timestamps(); $t->unique(['title_id','custom_field_id']);
  });
  Schema::create('damage_records', function(Blueprint $t){
   $t->id(); $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
   $t->foreignId('title_id')->nullable()->constrained('titles')->nullOnDelete();
   $t->foreignId('copy_id')->nullable()->constrained('copies')->nullOnDelete();
   $t->foreignId('loan_id')->nullable()->constrained('loans')->nullOnDelete();
   $t->foreignId('due_id')->nullable()->constrained('dues')->nullOnDelete();
   $t->string('kind')->index(); // damaged|lost
   $t->string('status')->default('processing')->index(); // processing|repaired|restored|written_off
   $t->text('notes')->nullable(); $t->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
   $t->softDeletes(); $t->timestamps();
  });
  Schema::create('write_offs', function(Blueprint $t){
   $t->id(); $t->foreignId('title_id')->nullable()->constrained('titles')->nullOnDelete();
   $t->string('title_label'); $t->foreignId('copy_id')->nullable()->constrained('copies')->nullOnDelete();
   $t->unsignedInteger('copies_count')->default(1); $t->string('previous_status')->nullable();
   $t->string('reason'); $t->text('detail')->nullable();
   $t->foreignId('damage_record_id')->nullable()->constrained('damage_records')->nullOnDelete();
   $t->foreignId('due_id')->nullable()->constrained('dues')->nullOnDelete();
   $t->string('dues_fate')->nullable(); // keep|collect|waive
   $t->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
   $t->softDeletes(); $t->timestamps();
  });
  Schema::create('lost_found_items', function(Blueprint $t){
   $t->id(); $t->string('name'); $t->text('description'); $t->string('found_place');
   $t->date('found_at'); $t->string('status')->default('waiting')->index(); // waiting|delivered|archived
   $t->string('recipient_name')->nullable(); $t->date('delivered_at')->nullable();
   $t->text('notes')->nullable(); $t->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
   $t->softDeletes(); $t->timestamps();
  });
  Schema::create('ebook_sections', function(Blueprint $t){
   $t->id(); $t->string('name'); $t->unsignedInteger('sort_order')->default(0);
   $t->boolean('hidden')->default(false); $t->softDeletes(); $t->timestamps();
  });
  Schema::create('ebooks', function(Blueprint $t){
   $t->id(); $t->foreignId('section_id')->nullable()->constrained('ebook_sections')->nullOnDelete();
   $t->string('title'); $t->string('author'); $t->unsignedInteger('pages')->nullable();
   $t->string('access_mode')->default('both'); // both|read|download
   $t->string('file_path')->nullable(); $t->string('original_name')->nullable();
   $t->foreignId('added_by')->nullable()->constrained('users')->nullOnDelete();
   $t->softDeletes(); $t->timestamps();
  });
  Schema::create('shelf_audit_sessions', function(Blueprint $t){
   $t->id(); $t->foreignId('category_id')->nullable()->constrained('categories')->nullOnDelete();
   $t->string('category_name')->nullable(); $t->string('shelf',32);
   $t->string('status')->default('running')->index(); // running|finished
   $t->foreignId('started_by')->nullable()->constrained('users')->nullOnDelete();
   $t->timestamp('finished_at')->nullable(); $t->json('summary')->nullable();
   $t->softDeletes(); $t->timestamps();
  });
  Schema::create('shelf_audit_scans', function(Blueprint $t){
   $t->id(); $t->foreignId('session_id')->constrained('shelf_audit_sessions')->cascadeOnDelete();
   $t->foreignId('copy_id')->constrained('copies')->cascadeOnDelete();
   $t->foreignId('scanned_by')->nullable()->constrained('users')->nullOnDelete();
   $t->timestamps(); $t->unique(['session_id','copy_id']);
  });
  Schema::create('option_items', function(Blueprint $t){
   $t->id(); $t->string('list_key')->index(); $t->string('value');
   $t->unsignedInteger('sort_order')->default(0); $t->timestamps(); $t->unique(['list_key','value']);
  });
  Schema::create('backups', function(Blueprint $t){
   $t->id(); $t->string('name'); $t->string('path'); $t->unsignedBigInteger('size_bytes')->default(0);
   $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
   $t->timestamps();
  });
 }
 public function down(): void {
  foreach(['backups','option_items','shelf_audit_scans','shelf_audit_sessions','ebooks','ebook_sections','lost_found_items','write_offs','damage_records','title_custom_values','authorities'] as $t) Schema::dropIfExists($t);
 }
};
