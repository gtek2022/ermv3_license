<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Global defaults for the v2 licence client. Inserted only when missing, never overwritten.
 */
return new class extends Migration
{
    private const ROWS = [
        ['licensing.cron_tick_tolerance', '600', 'integer', 'Seconds without a scheduler tick before a client reports CRON_STOPPED'],
        ['licensing.client_min_version', '2.0.0', 'string', 'Minimum gemilang/license-client version considered current'],
        ['licensing.legacy_client_action', 'dashboard', 'string', 'Default action for clients on the old licence code: dashboard | warning | enforce'],
    ];

    public function up(): void
    {
        foreach (self::ROWS as [$key, $value, $type, $description]) {
            if (DB::table('master_configs')->where('config_key', $key)->exists()) {
                continue;
            }
            DB::table('master_configs')->insert([
                'config_key' => $key,
                'config_value' => $value,
                'config_type' => $type,
                'category' => 'licensing',
                'description' => $description,
                'is_encrypted' => false,
                'is_public' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        DB::table('master_configs')->whereIn('config_key', array_column(self::ROWS, 0))->delete();
    }
};
