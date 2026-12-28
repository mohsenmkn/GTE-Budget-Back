<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('budget_proposals', function (Blueprint $table) {
            $table->string('workflow_stage', 40)->nullable()->index();
            $table->foreignId('current_approver_id')->nullable()->after('created_by')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('budget_proposals', function (Blueprint $table) {
            $table->dropConstrainedForeignId('current_approver_id');
            $table->dropColumn('workflow_stage');
        });
    }
};
