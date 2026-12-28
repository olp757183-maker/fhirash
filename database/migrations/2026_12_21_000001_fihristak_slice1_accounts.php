<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  Schema::create('roles', function(Blueprint $t){ $t->id(); $t->string('name'); $t->string('slug')->unique(); $t->unsignedTinyInteger('level')->default(10); $t->json('permissions')->nullable(); $t->boolean('is_system')->default(false); $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete(); $t->softDeletes(); $t->timestamps(); });
  Schema::table('users', function(Blueprint $t){
   $t->string('user_type')->default('student')->index();
   $t->foreignId('role_id')->nullable()->constrained('roles')->nullOnDelete();
   $t->string('phone')->nullable(); $t->string('academic_number')->nullable()->unique();
   $t->string('department')->nullable(); $t->string('specialization')->nullable();
   $t->string('status')->default('active')->index(); $t->boolean('must_change_password')->default(false);
   $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
   $t->timestamp('last_login_at')->nullable(); $t->softDeletes();
  });
  Schema::create('custom_fields', function(Blueprint $t){ $t->id(); $t->string('user_type')->index(); $t->string('label'); $t->string('key'); $t->string('type')->default('text'); $t->json('options')->nullable(); $t->boolean('required')->default(false); $t->boolean('active')->default(true); $t->unsignedSmallInteger('sort_order')->default(0); $t->softDeletes(); $t->timestamps(); $t->unique(['user_type','key']); });
  Schema::create('custom_field_values', function(Blueprint $t){ $t->id(); $t->foreignId('user_id')->constrained()->cascadeOnDelete(); $t->foreignId('custom_field_id')->constrained()->cascadeOnDelete(); $t->text('value')->nullable(); $t->timestamps(); $t->unique(['user_id','custom_field_id']); });
  Schema::create('settings', function(Blueprint $t){ $t->id(); $t->string('key')->unique(); $t->text('value')->nullable(); $t->timestamps(); });
  Schema::create('audit_logs', function(Blueprint $t){ $t->id(); $t->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete(); $t->string('action')->index(); $t->string('subject_type')->nullable(); $t->unsignedBigInteger('subject_id')->nullable(); $t->json('details')->nullable(); $t->string('ip_address',45)->nullable(); $t->timestamps(); });
  // Stub ready for circulation slice: disable guard already reads it.
  Schema::create('loans', function(Blueprint $t){ $t->id(); $t->foreignId('user_id')->constrained()->cascadeOnDelete(); $t->string('ticket_number')->unique(); $t->string('status')->default('active')->index(); $t->timestamp('due_at')->nullable(); $t->timestamp('returned_at')->nullable(); $t->softDeletes(); $t->timestamps(); });
 }
 public function down(): void {
  Schema::dropIfExists('loans'); Schema::dropIfExists('audit_logs'); Schema::dropIfExists('settings');
  Schema::dropIfExists('custom_field_values'); Schema::dropIfExists('custom_fields');
  Schema::table('users', function(Blueprint $t){ $t->dropConstrainedForeignId('role_id'); $t->dropConstrainedForeignId('created_by'); $t->dropColumn(['user_type','phone','academic_number','department','specialization','status','must_change_password','last_login_at','deleted_at']); });
  Schema::dropIfExists('roles');
 }
};
