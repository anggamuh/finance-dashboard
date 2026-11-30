<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::create('staff_employees', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->unsignedInteger('hourly_rate');
            $table->unsignedInteger('overtime_rate');
            $table->boolean('active')->default(true);
            $table->timestamps();
        });
        Schema::create('staff_attendance', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('staff_employees')->restrictOnDelete();
            $table->date('work_date');
            $table->string('status', 16);
            $table->unsignedSmallInteger('work_minutes')->default(0);
            $table->unsignedSmallInteger('overtime_minutes')->default(0);
            $table->unsignedInteger('hourly_rate');
            $table->unsignedInteger('overtime_rate');
            $table->string('note', 255)->nullable();
            $table->timestamps();
            $table->unique(['employee_id','work_date']);
            $table->index('work_date');
        });
    }
    public function down(): void {
        Schema::dropIfExists('staff_attendance');
        Schema::dropIfExists('staff_employees');
    }
};