<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Old web addresses of products, categories and blog posts. A row points to the record, not to another address, so redirects never chain or loop. */
    public function up(): void
    {
        Schema::create('slug_redirects', function (Blueprint $table) {
            $table->id();
            $table->string('type', 20);
            $column = $table->string('old_slug');
            // MariaDB compares text without regard to case by default; "Bamboo-Diary" and "bamboo-diary" are two addresses here.
            if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
                $column->charset('utf8mb4')->collation('utf8mb4_bin');
            }
            $table->unsignedBigInteger('target_id');
            $table->timestamp('created_at')->nullable();
            $table->unique(['type', 'old_slug']);
            $table->index(['type', 'target_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('slug_redirects');
    }
};
