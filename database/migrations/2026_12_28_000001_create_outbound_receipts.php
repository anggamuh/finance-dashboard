<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('outbound_receipts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('operator');
            $table->uuid('ticket');
            $table->date('day');
            $table->boolean('uses_sheets');
            $table->unsignedTinyInteger('shop');
            $table->string('folder', 40);
            $table->string('code', 60);
            $table->string('result', 12)->nullable();
            $table->unsignedInteger('attempts')->default(0);
            $table->timestamp('available_at');
            $table->timestamps();
            $table->unique(['operator', 'ticket']);
            $table->index(['day', 'result', 'available_at']);
            $table->index(['result', 'available_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('outbound_receipts');
    }
};
