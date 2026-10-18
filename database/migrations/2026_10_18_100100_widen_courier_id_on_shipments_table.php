<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * NimbusPost v2 courier ids are 24-character ids; the original varchar(20) could not hold one (it was being
     * stored as NULL rather than truncated). Widening only — existing values are unchanged.
     */
    public function up(): void
    {
        Schema::table('shipments', function (Blueprint $table) {
            $table->string('courier_id', 64)->nullable()->change();
        });
    }

    /**
     * Deliberately not narrowed back: once a 24-character id is stored, varchar(20) would fail in strict mode (or
     * truncate real data). A wider column is harmless to the previous code. Roll back by restoring a backup instead.
     */
    public function down(): void
    {
        //
    }
};
