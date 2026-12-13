<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('budget_proposal_items', function (Blueprint $table) {
            $table->foreignId('activity_id')->nullable()->after('budget_proposal_id');
            $table->index('activity_id', 'budget_items_activity_idx');
            $table->foreign('activity_id', 'budget_items_activity_fk')
                ->references('id')->on('budget_activities')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('budget_proposal_items', function (Blueprint $table) {
            $table->dropForeign('budget_items_activity_fk');
            $table->dropIndex('budget_items_activity_idx');
            $table->dropColumn('activity_id');
        });
    }
};
