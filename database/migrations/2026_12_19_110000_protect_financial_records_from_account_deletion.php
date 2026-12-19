<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Deleting a customer used to delete their orders, and with them order items, payments and returns (ON DELETE
 * CASCADE). The database now refuses instead; AccountDeletionService anonymises such accounts and marks them with
 * users.anonymized_at. No existing row changes.
 */
return new class extends Migration
{
    /** Rebuilding a table on SQLite inside a transaction would fire the very cascades this removes. */
    public $withinTransaction = false;

    private const RESTRICTED = [['orders', 'user_id', 'users'], ['returns', 'user_id', 'users'], ['payments', 'order_id', 'orders']];

    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('anonymized_at')->nullable();
        });

        $this->setRule('restrict');
    }

    public function down(): void
    {
        $this->setRule('cascade');

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('anonymized_at');
        });
    }

    private function setRule(string $onDelete): void
    {
        foreach (self::RESTRICTED as [$name, $column, $parent]) {
            Schema::table($name, function (Blueprint $table) use ($column, $parent, $onDelete) {
                $table->dropForeign([$column]);
                $table->foreign($column)->references('id')->on($parent)->onDelete($onDelete);
            });
        }
    }
};
