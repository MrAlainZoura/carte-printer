<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('carte_roses', function (Blueprint $table) {
            $table->softDeletes();
        });

        Schema::table('plaques', function (Blueprint $table) {
            $table->softDeletes();
        });

        Schema::table('vehicules', function (Blueprint $table) {
            $table->boolean('deleted_card_recoverable')->nullable()->after('deleted_at');
        });
    }

    public function down(): void
    {
        Schema::table('vehicules', function (Blueprint $table) {
            $table->dropColumn('deleted_card_recoverable');
        });

        Schema::table('plaques', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });

        Schema::table('carte_roses', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
    }
};
