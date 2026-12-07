<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('school_applications', function (Blueprint $table): void {
            $table->id();
            $table->char('code_hash', 64)->unique();
            $table->string('name', 100);
            $table->string('previous_school', 150);
            $table->text('email'); // Encrypted cast; bukan kunci identitas siswa.
            $table->enum('status', ['pending', 'accepted', 'declined'])->default('pending');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('school_applications');
    }
};