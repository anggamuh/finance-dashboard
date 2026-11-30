<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        foreach (['staff_employees','staff_attendance'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->unsignedInteger('daily_rate')->nullable();
                $table->unsignedSmallInteger('standard_minutes')->nullable();
            });
        }
    }
    public function down(): void {
        foreach (['staff_attendance','staff_employees'] as $name) {
            Schema::table($name, fn(Blueprint $table) => $table->dropColumn(['daily_rate','standard_minutes']));
        }
    }
};