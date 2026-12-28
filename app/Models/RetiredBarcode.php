<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RetiredBarcode extends Model
{
    protected $fillable = ['barcode', 'copy_id', 'reason', 'retired_at'];

    protected function casts(): array
    {
        return ['retired_at' => 'datetime'];
    }

    public static function retire(string $barcode, ?int $copyId = null, string $reason = 'retired'): void
    {
        static::firstOrCreate(
            ['barcode' => $barcode],
            ['copy_id' => $copyId, 'reason' => $reason, 'retired_at' => now()]
        );
    }
}
