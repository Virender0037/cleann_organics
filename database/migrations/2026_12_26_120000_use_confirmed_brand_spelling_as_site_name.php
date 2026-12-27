<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** The confirmed spelling is "Cleann Organics". Only the site name, and only where it is exactly the old spelling. */
    public function up(): void
    {
        DB::table('settings')->where('group', 'general')->where('key', 'site_name')->get(['id', 'value'])
            ->filter(fn ($row) => $row->value === 'CleannOrganics')
            ->each(fn ($row) => DB::table('settings')->where('id', $row->id)->update(['value' => 'Cleann Organics', 'updated_at' => now()]));

        Cache::forget('settings.general');
    }

    public function down(): void {}
};
