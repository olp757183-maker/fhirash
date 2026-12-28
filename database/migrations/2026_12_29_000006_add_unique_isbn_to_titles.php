<?php

use App\Support\Isbn;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        $rows = DB::table('titles')->select('id', 'isbn')->whereNotNull('isbn')->get();
        foreach ($rows as $row) {
            $raw = trim((string) $row->isbn);
            if ($raw === '') {
                DB::table('titles')->where('id', $row->id)->update(['isbn' => null]);
                continue;
            }
            $norm = Isbn::tryNormalize($raw);
            if ($norm !== null && $norm !== $row->isbn) {
                $exists = DB::table('titles')->where('isbn', $norm)->where('id', '!=', $row->id)->exists();
                if (! $exists) {
                    DB::table('titles')->where('id', $row->id)->update(['isbn' => $norm]);
                }
            }
        }

        Schema::table('titles', function (Blueprint $t) {
            $t->dropIndex(['isbn']);
            $t->unique('isbn');
        });
    }

    public function down(): void
    {
        Schema::table('titles', function (Blueprint $t) {
            $t->dropUnique(['isbn']);
            $t->index('isbn');
        });
    }
};
