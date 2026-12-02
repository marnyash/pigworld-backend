<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('farms', function (Blueprint $table): void {
            $table->unsignedInteger('male_pig_count')->default(0)->after('mother_pig_count');
            $table->unsignedInteger('female_pig_count')->default(0)->after('male_pig_count');
        });
    }

    public function down(): void
    {
        Schema::table('farms', function (Blueprint $table): void {
            $table->dropColumn(['male_pig_count', 'female_pig_count']);
        });
    }
};
