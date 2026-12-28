<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
 public function up(): void {
  Schema::table('titles', function (Blueprint $t) {
   $t->string('cover_image')->nullable();
  });
 }

 public function down(): void {
  Schema::table('titles', function (Blueprint $t) {
   $t->dropColumn('cover_image');
  });
 }
};
