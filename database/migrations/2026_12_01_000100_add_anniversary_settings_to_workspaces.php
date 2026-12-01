<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workspaces', function (Blueprint $table): void {
            $table->date('relationship_started_on')->nullable();
            $table->boolean('anniversary_reminder_enabled')->default(false);
            $table->unsignedTinyInteger('anniversary_reminder_days')->default(7);
        });
    }

    public function down(): void
    {
        Schema::table('workspaces', function (Blueprint $table): void {
            $table->dropColumn(['relationship_started_on', 'anniversary_reminder_enabled', 'anniversary_reminder_days']);
        });
    }
};
