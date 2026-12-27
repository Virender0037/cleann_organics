<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // What a page or blog post looked like each time it was saved, and at most one unpublished draft of it.
        Schema::create('content_versions', function (Blueprint $table) {
            $table->id();
            $table->string('subject_type', 20);           // page, blog
            $table->unsignedBigInteger('subject_id');
            $table->boolean('is_draft')->default(false);
            $table->longText('data');                     // the fields as JSON
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('user_name')->nullable();
            $table->timestamps();
            $table->index(['subject_type', 'subject_id', 'id']);
        });

        // Products chosen by staff to be shown together. Nothing here is worked out from orders.
        Schema::create('product_relations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('related_product_id')->constrained('products')->cascadeOnDelete();
            $table->string('type', 20);                   // complementary, similar
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->unique(['product_id', 'type', 'related_product_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_relations');
        Schema::dropIfExists('content_versions');
    }
};
