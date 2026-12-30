<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('auto_reply_settings', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->unique()->constrained()->cascadeOnDelete();
            // Null while switched off. Nothing received before is answered.
            $table->timestamp('enabled_at')->nullable();
            $table->text('website_url')->nullable();
            $table->string('whatsapp_number', 20)->nullable();
            $table->string('whatsapp_message', 200)->nullable();
            $table->json('delicate_words')->nullable();
            $table->timestamps();
        });

        Schema::create('auto_reply_rules', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            // Null for both comments and private messages.
            $table->string('channel', 10)->nullable();
            // Empty for the general reply.
            $table->json('keywords');
            $table->json('texts');
            $table->boolean('enabled')->default(true);
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();

            $table->index(['workspace_id', 'position']);
        });

        Schema::create('auto_reply_logs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('connected_account_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('auto_reply_rule_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('post_target_reply_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('conversation_id')->nullable()->constrained()->nullOnDelete();
            $table->string('platform', 20);
            $table->string('channel', 10);
            // One automatic reply per person and post, or per private message.
            $table->string('claim_key', 64)->unique();
            $table->string('person_name')->nullable();
            $table->text('incoming_text');
            $table->text('text')->nullable();
            $table->string('status', 10);
            $table->string('reason', 20)->nullable();
            $table->text('detail')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->index(['workspace_id', 'created_at']);
            $table->index(['connected_account_id', 'created_at']);
            $table->index(['conversation_id', 'created_at']);
        });

        Schema::table('connected_accounts', function (Blueprint $table): void {
            $table->timestamp('auto_reply_comments_since')->nullable();
            $table->timestamp('auto_reply_messages_since')->nullable();
        });

        Schema::table('post_target_replies', fn (Blueprint $table) => $table->boolean('is_automatic')->default(false));
        Schema::table('direct_messages', fn (Blueprint $table) => $table->boolean('is_automatic')->default(false));

        // 'website' or 'whatsapp' when the link went out in an automatic reply.
        Schema::table('tracked_links', fn (Blueprint $table) => $table->string('auto_reply', 10)->nullable());
    }

    public function down(): void
    {
        Schema::table('tracked_links', fn (Blueprint $table) => $table->dropColumn('auto_reply'));
        Schema::table('direct_messages', fn (Blueprint $table) => $table->dropColumn('is_automatic'));
        Schema::table('post_target_replies', fn (Blueprint $table) => $table->dropColumn('is_automatic'));
        Schema::table('connected_accounts', fn (Blueprint $table) => $table->dropColumn(['auto_reply_comments_since', 'auto_reply_messages_since']));
        Schema::dropIfExists('auto_reply_logs');
        Schema::dropIfExists('auto_reply_rules');
        Schema::dropIfExists('auto_reply_settings');
    }
};
