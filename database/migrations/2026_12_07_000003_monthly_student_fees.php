<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // بند شهري: مبلغ كل شهر من شهر البداية إلى شهر النهاية
        Schema::table('fee_items', function (Blueprint $table) {
            $table->string('frequency', 10)->default('once')->after('amount'); // once | monthly
            $table->date('start_month')->nullable()->after('frequency');
            $table->date('end_month')->nullable()->after('start_month');
        });

        // تاريخ التحاق الطالب: يبدأ منه استحقاق رسومه الشهرية (مثلاً من منتصف الشهر)
        Schema::table('students', function (Blueprint $table) {
            $table->date('joined_at')->nullable()->after('birth_date');
        });

        // اشتراك طالب في بند شهري: مبلغه الشهري وتاريخ بدء استحقاقه الخاص به
        Schema::create('student_fee_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('fee_item_id')->constrained()->cascadeOnDelete();
            $table->decimal('monthly_amount', 10, 2);
            $table->date('start_date');
            $table->date('end_date')->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['student_id', 'fee_item_id']);
        });

        Schema::table('student_charges', function (Blueprint $table) {
            $table->foreignId('plan_id')->nullable()->after('fee_item_id')->constrained('student_fee_plans')->cascadeOnDelete();
            $table->date('period_start')->nullable()->after('due_date');
            $table->date('period_end')->nullable()->after('period_start');
            $table->unique(['plan_id', 'period_start']);
        });
    }

    public function down(): void
    {
        Schema::table('student_charges', function (Blueprint $table) {
            $table->dropUnique(['plan_id', 'period_start']);
            $table->dropConstrainedForeignId('plan_id');
            $table->dropColumn(['period_start', 'period_end']);
        });
        Schema::dropIfExists('student_fee_plans');
        Schema::table('students', fn (Blueprint $t) => $t->dropColumn('joined_at'));
        Schema::table('fee_items', fn (Blueprint $t) => $t->dropColumn(['frequency', 'start_month', 'end_month']));
    }
};
