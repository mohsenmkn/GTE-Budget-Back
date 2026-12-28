<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organizational_units', function (Blueprint $table) {
            $table->unsignedBigInteger('external_org_id')->nullable()->unique();
        });

        Schema::table('employee_positions', function (Blueprint $table) {
            $table->unsignedBigInteger('external_position_id')->nullable()->index();
            $table->foreignId('reports_to_user_id')->nullable()->after('user_id')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('employee_positions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('reports_to_user_id');
            $table->dropColumn('external_position_id');
        });

        Schema::table('organizational_units', function (Blueprint $table) {
            $table->dropUnique(['external_org_id']);
            $table->dropColumn('external_org_id');
        });
    }
};
