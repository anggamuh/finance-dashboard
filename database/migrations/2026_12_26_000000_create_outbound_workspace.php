<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('workspace_role', 24)->default('pending');
        });
        DB::table('users')->update(['workspace_role' => 'finance']);

        Schema::create('outbound_days', function (Blueprint $table) {
            $table->date('day')->primary();
            $table->boolean('uses_sheets');
            $table->json('stores');
            $table->json('operators');
            $table->json('imports');
            $table->timestamp('updated_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('outbound_days');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('workspace_role'));
    }
};
