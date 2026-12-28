<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  Schema::table('users', function(Blueprint $t){
   $t->timestamp('suspended_at')->nullable();
   $t->text('suspension_reason')->nullable();
   $t->string('suspension_cause')->nullable()->index(); // manual|dues|overdue|both
   $t->foreignId('suspended_by')->nullable()->constrained('users')->nullOnDelete();
  });
  Schema::create('loan_policies', function(Blueprint $t){
   $t->id();
   $t->string('holder_key')->index(); // student|doctor|staff|role:{id}
   $t->foreignId('role_id')->nullable()->constrained('roles')->cascadeOnDelete();
   $t->string('label');
   $t->unsignedSmallInteger('max_books')->default(3);
   $t->unsignedSmallInteger('loan_days')->default(7);
   $t->unsignedSmallInteger('renewals')->default(1);
   $t->unsignedSmallInteger('grace_days')->default(0);
   $t->unsignedInteger('daily_fine')->default(100);
   $t->boolean('auto_suspend_dues')->default(true);
   $t->unsignedInteger('dues_threshold')->nullable();
   $t->boolean('auto_suspend_overdue')->default(true);
   $t->unsignedSmallInteger('overdue_days_threshold')->nullable();
   $t->json('manual_due_amounts')->nullable();
   $t->softDeletes(); $t->timestamps();
   $t->unique('holder_key');
  });
  // Minimal catalogue foundation for members rules; full cataloguing is a later slice.
  Schema::create('titles', function(Blueprint $t){
   $t->id(); $t->string('title'); $t->string('author')->nullable();
   $t->softDeletes(); $t->timestamps();
  });
  Schema::create('copies', function(Blueprint $t){
   $t->id(); $t->foreignId('title_id')->constrained()->cascadeOnDelete();
   $t->string('barcode')->unique();
   $t->string('status')->default('available')->index(); // available|loaned|reserved|damaged|lost
   $t->softDeletes(); $t->timestamps();
  });
  Schema::table('loans', function(Blueprint $t){
   $t->foreignId('title_id')->nullable()->constrained('titles')->nullOnDelete();
   $t->foreignId('copy_id')->nullable()->constrained('copies')->nullOnDelete();
   $t->timestamp('loaned_at')->nullable();
   $t->unsignedSmallInteger('renewals_used')->default(0);
   // Copied policy terms at lend time (non-retroactive policy edits).
   $t->string('policy_holder')->nullable();
   $t->unsignedSmallInteger('policy_loan_days')->nullable();
   $t->unsignedSmallInteger('policy_renewals')->nullable();
   $t->unsignedSmallInteger('policy_grace_days')->nullable();
   $t->unsignedInteger('policy_daily_fine')->nullable();
   $t->string('return_condition')->nullable(); // normal|damaged|lost
  });
  Schema::create('loan_requests', function(Blueprint $t){
   $t->id(); $t->foreignId('user_id')->constrained()->cascadeOnDelete();
   $t->foreignId('title_id')->constrained()->cascadeOnDelete();
   $t->foreignId('copy_id')->nullable()->constrained('copies')->nullOnDelete();
   $t->string('status')->default('pending')->index(); // pending|approved|cancelled|fulfilled|rejected
   $t->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
   $t->timestamp('approved_at')->nullable();
   $t->text('cancelled_reason')->nullable();
   $t->foreignId('loan_id')->nullable()->constrained('loans')->nullOnDelete();
   $t->softDeletes(); $t->timestamps();
  });
  Schema::create('dues', function(Blueprint $t){
   $t->id(); $t->foreignId('user_id')->constrained()->cascadeOnDelete();
   $t->foreignId('loan_id')->nullable()->constrained('loans')->nullOnDelete();
   $t->string('type')->index(); // manual|late|damage|lost|reversal
   $t->integer('amount'); // whole riyals only; fractions rejected in validation
   $t->string('status')->default('open')->index(); // open|settled|reversed
   $t->text('reason')->nullable();
   $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
   $t->foreignId('settled_by')->nullable()->constrained('users')->nullOnDelete();
   $t->timestamp('settled_at')->nullable();
   $t->foreignId('reversed_by')->nullable()->constrained('users')->nullOnDelete();
   $t->timestamp('reversed_at')->nullable();
   $t->text('reversal_reason')->nullable();
   $t->foreignId('reversal_of_id')->nullable()->constrained('dues')->nullOnDelete();
   $t->softDeletes(); $t->timestamps();
  });
  Schema::create('member_notifications', function(Blueprint $t){
   $t->id(); $t->foreignId('user_id')->constrained()->cascadeOnDelete();
   $t->string('title'); $t->text('body');
   $t->timestamp('read_at')->nullable(); $t->timestamps();
  });
 }
 public function down(): void {
  Schema::dropIfExists('member_notifications');
  Schema::dropIfExists('dues');
  Schema::dropIfExists('loan_requests');
  Schema::table('loans', function(Blueprint $t){
   $t->dropConstrainedForeignId('title_id'); $t->dropConstrainedForeignId('copy_id');
   $t->dropColumn(['loaned_at','renewals_used','policy_holder','policy_loan_days','policy_renewals','policy_grace_days','policy_daily_fine','return_condition']);
  });
  Schema::dropIfExists('copies'); Schema::dropIfExists('titles'); Schema::dropIfExists('loan_policies');
  Schema::table('users', function(Blueprint $t){
   $t->dropConstrainedForeignId('suspended_by');
   $t->dropColumn(['suspended_at','suspension_reason','suspension_cause']);
  });
 }
};
