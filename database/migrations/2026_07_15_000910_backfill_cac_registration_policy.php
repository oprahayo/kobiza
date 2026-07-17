<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('businesses')->whereNotNull('cac_verified_at')->update([
            'cac_registered' => true,
            'registration_status' => 'registered',
            'unregistered_restrictions' => json_encode([]),
        ]);
        DB::table('businesses')->whereNull('cac_verified_at')->update([
            'registration_status' => DB::raw("CASE WHEN cac_registered = 1 THEN 'verification_pending' ELSE 'unregistered' END"),
            'unregistered_restrictions' => json_encode(config('cac.unregistered_restrictions')),
        ]);
    }

    public function down(): void
    {
        DB::table('businesses')->update(['unregistered_restrictions' => null]);
    }
};
