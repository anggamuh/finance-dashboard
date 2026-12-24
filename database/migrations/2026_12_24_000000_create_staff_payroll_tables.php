<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('staff_payroll_adjustments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('staff_employees')->restrictOnDelete();
            $table->date('period_start');
            $table->string('type', 32);
            $table->unsignedBigInteger('amount');
            $table->string('note', 255)->nullable();
            $table->timestamps();
            $table->index(['period_start', 'employee_id']);
        });

        Schema::create('staff_payroll_runs', function (Blueprint $table) {
            $table->id();
            $table->date('period_start')->unique();
            $table->date('period_end');
            $table->unsignedBigInteger('gross_total')->default(0);
            $table->unsignedBigInteger('adjustment_total')->default(0);
            $table->unsignedBigInteger('net_total')->default(0);
            $table->foreignId('finalized_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('finalized_at');
            $table->timestamps();
        });

        Schema::create('staff_payroll_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payroll_run_id')->constrained('staff_payroll_runs')->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('staff_employees')->restrictOnDelete();
            $table->string('employee_name');
            $table->string('department')->nullable();
            $table->unsignedInteger('present_days')->default(0);
            $table->unsignedBigInteger('regular_amount')->default(0);
            $table->unsignedBigInteger('overtime_amount')->default(0);
            $table->unsignedBigInteger('premi_amount')->default(0);
            $table->unsignedBigInteger('deduction_amount')->default(0);
            $table->unsignedBigInteger('net_amount')->default(0);
            $table->json('adjustments')->nullable();
            $table->timestamps();
            $table->unique(['payroll_run_id', 'employee_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_payroll_items');
        Schema::dropIfExists('staff_payroll_runs');
        Schema::dropIfExists('staff_payroll_adjustments');
    }
};
