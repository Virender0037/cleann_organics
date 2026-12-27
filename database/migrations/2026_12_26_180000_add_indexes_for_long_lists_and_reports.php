<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const INDEXES = [
        'orders' => [['created_at'], ['user_id', 'created_at']],
        'payments' => [['created_at']],
        'users' => [['role', 'created_at']],
        'shipments' => [['status', 'created_at']],
        'returns' => [['created_at']],
    ];

    public function up(): void
    {
        foreach (self::INDEXES as $table => $indexes) {
            Schema::table($table, fn (Blueprint $blueprint) => array_map(fn (array $columns) => $blueprint->index($columns), $indexes));
        }
    }

    public function down(): void
    {
        foreach (self::INDEXES as $table => $indexes) {
            Schema::table($table, fn (Blueprint $blueprint) => array_map(fn (array $columns) => $blueprint->dropIndex($columns), $indexes));
        }
    }
};
