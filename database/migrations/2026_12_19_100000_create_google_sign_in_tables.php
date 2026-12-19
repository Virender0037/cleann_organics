<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Google Sign-In for customers (2026-12-19). Additive only: no existing row or column is changed.
 *  - social_identities: which Google account (its permanent `sub`) belongs to which customer. Its two unique keys
 *    are what prevents duplicates under concurrent requests. Used instead of users.provider / provider_id, which
 *    were never used, have no unique key and can hold one provider only (they are left untouched).
 *  - users.has_password: false only for accounts created through Google, whose stored password is a random value
 *    nobody knows. Every existing account keeps its password and gets true.
 *  - auth_provider_settings / auth_provider_audits: Admin → Settings → Authentication → Google Sign-In.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Google's `sub` is case-sensitive ASCII; the default MySQL/MariaDB collation would compare it loosely.
        $caseSensitive = in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true);

        Schema::create('social_identities', function (Blueprint $table) use ($caseSensitive) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('provider', 30);
            $providerUserId = $table->string('provider_user_id', 255);
            if ($caseSensitive) {
                $providerUserId->charset('ascii')->collation('ascii_bin');
            }
            $table->timestamps();

            $table->unique(['provider', 'provider_user_id']);
            $table->unique(['user_id', 'provider']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->boolean('has_password')->default(true)->after('password');
        });

        Schema::create('auth_provider_settings', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 30)->unique();
            $table->boolean('enabled')->default(false);
            $table->boolean('allow_registration')->default(true);
            $table->string('access_mode', 20)->default('testers');
            $table->text('tester_emails')->nullable();
            $table->string('client_id', 255)->nullable();
            $table->text('client_secret')->nullable();
            $table->string('verification_status', 20)->nullable();
            $table->string('verification_message', 255)->nullable();
            $table->timestamp('last_verified_at')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('revision')->default(0);
            $table->timestamps();
        });

        Schema::create('auth_provider_audits', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 30)->index();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 40);
            $table->text('details')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('auth_provider_audits');
        Schema::dropIfExists('auth_provider_settings');
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('has_password');
        });
        Schema::dropIfExists('social_identities');
    }
};
