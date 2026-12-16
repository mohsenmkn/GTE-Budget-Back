<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('budget_kpis', function (Blueprint $table) {
            $table->foreignId('organizational_unit_id')->nullable()->after('objective_id');
            $table->foreign('organizational_unit_id', 'budget_kpi_unit_fk')
                ->references('id')->on('organizational_units')->restrictOnDelete();
            $table->index('organizational_unit_id', 'budget_kpi_unit_idx');
        });
    }

    public function down(): void
    {
        Schema::table('budget_kpis', function (Blueprint $table) {
            $table->dropForeign('budget_kpi_unit_fk');
            $table->dropIndex('budget_kpi_unit_idx');
            $table->dropColumn('organizational_unit_id');
        });
    }
};
