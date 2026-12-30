<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mcp_grant_workspaces', function (Blueprint $table): void {
            $table->string('access', 16)->default('draft')->after('workspace_id');
        });

        // Connections approved before access levels existed could do everything;
        // keep them working. New ones choose their level on the consent screen.
        DB::table('mcp_grant_workspaces')->update(['access' => 'full']);
    }

    public function down(): void
    {
        Schema::table('mcp_grant_workspaces', function (Blueprint $table): void {
            $table->dropColumn('access');
        });
    }
};
