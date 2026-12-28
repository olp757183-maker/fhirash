<?php
namespace Database\Seeders;
use App\Models\{LoanPolicy,OptionItem,Setting};
use Illuminate\Database\Seeder;
class DatabaseSeeder extends Seeder {
 public function run(): void {
   // Production-safe: settings only, NO user accounts. Create first admin with:
   // php artisan fihristak:create-admin
   Setting::set('institution_name','مكتبة الجامعة الوطنية');
   Setting::set('timezone','Asia/Aden');
   LoanPolicy::ensureDefaults(); OptionItem::ensureDefaults();
 }
}
