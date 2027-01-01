<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('personal_workspace_roles', function (Blueprint $table) {
            $table->string('role', 32)->primary();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
        });
        Schema::create('personal_ledgers', function (Blueprint $table) {
            $table->foreignId('user_id')->primary()->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('revision');
            $table->longText('payload');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('personal_ledgers');
        Schema::dropIfExists('personal_workspace_roles');
    }
};
