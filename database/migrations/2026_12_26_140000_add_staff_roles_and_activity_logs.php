<?php

use App\Support\AdminRoles;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * users.role becomes free text so `staff` can exist beside `superadmin` and `customer`. Existing values stay as
     * they are: nobody gains or loses access. Adds the admin roles, their permissions, and the activity log.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('role', 20)->default('customer')->change();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('admin_theme', 10)->nullable(); // light, dark, system; null = light
        });

        Schema::create('activity_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('actor_name')->nullable(); // kept if the account is removed later
            $table->string('actor_role', 60)->nullable();
            $table->string('module', 40);
            $table->string('action', 60);
            $table->string('subject_type', 60)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->string('subject_label')->nullable();
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->string('outcome', 20)->default('success');
            $table->string('note', 500)->nullable();
            $table->uuid('correlation_id')->nullable(); // same for everything one request did
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['created_at', 'id']);
            $table->index(['module', 'created_at']);
            $table->index(['user_id', 'created_at']);
            $table->index(['subject_type', 'subject_id']);
            $table->index('correlation_id');
        });

        AdminRoles::sync();
    }

    /** Not reversed: dropping the log would destroy the audit trail and narrowing users.role would lose staff accounts. */
    public function down(): void {}
};
