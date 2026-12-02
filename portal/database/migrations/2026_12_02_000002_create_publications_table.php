<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('publications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('author_id')->constrained('users')->restrictOnDelete();
            $table->enum('type', ['news', 'announcement', 'event']);
            $table->string('title', 160);
            $table->string('slug');
            $table->longText('body');
            $table->enum('status', ['draft', 'published'])->default('draft');
            $table->dateTime('published_at')->nullable();
            $table->date('event_date')->nullable();
            $table->string('location', 160)->nullable();
            $table->timestamps();

            $table->unique(['type', 'slug']);
            $table->index(['type', 'status', 'published_at']);
            $table->index(['type', 'status', 'event_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('publications');
    }
};