<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** One row per outside service set up in admin (nimbuspost, email), and who changed it. */
    public function up(): void
    {
        Schema::create('integration_settings', function (Blueprint $table) {
            $table->id();
            $table->string('integration', 40)->unique();
            $table->boolean('enabled')->default(false);
            $table->json('options')->nullable();      // nothing secret
            $table->text('secrets')->nullable();      // encrypted as a whole with APP_KEY
            $table->string('check_status', 20)->nullable();
            $table->string('check_message', 500)->nullable();
            $table->timestamp('checked_at')->nullable();
            $table->unsignedInteger('revision')->default(1);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('integration_audits', function (Blueprint $table) {
            $table->id();
            $table->string('integration', 40);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('admin_name')->nullable();
            $table->string('action', 60);
            $table->json('details')->nullable();      // names of changed fields, never secret values
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('created_at')->nullable();
            $table->index(['integration', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('integration_audits');
        Schema::dropIfExists('integration_settings');
    }
};
