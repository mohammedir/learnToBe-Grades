<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // سجل الحركات: كل إضافة/تعديل/حذف/دخول، من فعلها ومتى. يُحذف ما مضى عليه أكثر من أسبوع تلقائياً
        Schema::create('activity_logs', function (Blueprint $table) {
            $table->id();
            $table->string('actor_type', 12)->default('system'); // user | student | system
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('actor_name')->nullable();
            $table->string('actor_role', 30)->nullable();
            $table->string('action', 20)->index();               // created | updated | deleted | login | logout | failed | export
            $table->string('subject_type', 40)->nullable()->index();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->string('description', 500);
            $table->json('changes')->nullable();
            $table->string('ip', 45)->nullable();
            $table->string('url', 300)->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
            $table->index(['actor_type', 'actor_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_logs');
    }
};
