<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('post_approvals', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('post_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignUuid('requested_by')->nullable()->constrained('users')->nullOnDelete();
            // Encrypted so the team can copy the same link again; looked up by hash.
            $table->text('token');
            $table->string('token_hash', 64)->unique();
            $table->string('status', 24)->default('pending');
            $table->string('content_hash', 64);
            $table->text('note')->nullable();
            $table->timestamp('requested_at');
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();
        });

        Schema::create('post_approval_decisions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('post_approval_id')->constrained()->cascadeOnDelete();
            $table->string('status', 24);
            $table->string('name', 80);
            $table->text('comment')->nullable();
            $table->string('content_hash', 64);
            // The texts and accounts the client saw, kept as a record.
            $table->json('content');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('post_approval_decisions');
        Schema::dropIfExists('post_approvals');
    }
};
