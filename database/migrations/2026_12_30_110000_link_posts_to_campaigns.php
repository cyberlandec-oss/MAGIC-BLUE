<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales_campaigns', function (Blueprint $table): void {
            $table->boolean('track_clicks')->default(true);
        });

        Schema::table('posts', function (Blueprint $table): void {
            $table->foreignUuid('sales_campaign_id')->nullable()->constrained('sales_campaigns')->nullOnDelete();
        });

        // A published link must keep working, so losing the campaign, post or
        // target only detaches it.
        Schema::create('tracked_links', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('sales_campaign_id')->nullable()->constrained('sales_campaigns')->nullOnDelete();
            $table->foreignUuid('post_id')->nullable()->constrained()->nullOnDelete();
            $table->string('platform', 20);
            $table->string('code', 16)->unique();
            $table->string('dedupe_key', 64)->unique();
            $table->text('original_url');
            $table->text('url');
            $table->unsignedInteger('clicks')->default(0);
            $table->timestamps();

            $table->index(['sales_campaign_id', 'platform']);
            $table->index('post_id');
        });

        Schema::create('tracked_link_days', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('tracked_link_id')->constrained()->cascadeOnDelete();
            $table->date('day');
            $table->unsignedInteger('clicks')->default(0);

            $table->unique(['tracked_link_id', 'day']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tracked_link_days');
        Schema::dropIfExists('tracked_links');
        Schema::table('posts', fn (Blueprint $table) => $table->dropConstrainedForeignId('sales_campaign_id'));
        Schema::table('sales_campaigns', fn (Blueprint $table) => $table->dropColumn('track_clicks'));
    }
};
