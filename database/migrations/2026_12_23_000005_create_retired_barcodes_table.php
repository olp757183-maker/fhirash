<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('retired_barcodes', function (Blueprint $t) {
            $t->id();
            $t->string('barcode')->unique();
            $t->unsignedBigInteger('copy_id')->nullable();
            $t->string('reason')->nullable();
            $t->timestamp('retired_at')->useCurrent();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('retired_barcodes');
    }
};
