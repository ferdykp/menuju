<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('moment_books', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedSmallInteger('edition_number');
            $table->string('slug', 32)->unique();
            $table->string('title', 120);
            $table->string('subtitle', 180)->nullable();
            $table->text('dedication')->nullable();
            $table->string('theme_key', 32)->default('celebration');
            $table->string('cover_image_path')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            $table->unique(['workspace_id', 'edition_number']);
            $table->index(['workspace_id', 'published_at']);
        });

        Schema::create('moment_book_pages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('moment_book_id')->constrained()->cascadeOnDelete();
            $table->string('title', 120);
            $table->date('moment_date')->nullable();
            $table->text('story')->nullable();
            $table->string('layout', 24)->default('photo-left');
            $table->string('image_path')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
            $table->index(['moment_book_id', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('moment_book_pages');
        Schema::dropIfExists('moment_books');
    }
};
