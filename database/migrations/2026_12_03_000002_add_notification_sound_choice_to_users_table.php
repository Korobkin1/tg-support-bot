<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasColumn('users', 'notification_sound')) {
            return;
        }

        Schema::table('users', function (Blueprint $table): void {
            $table->string('notification_sound', 16)->default('shared');
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('users', 'notification_sound')) {
            return;
        }

        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('notification_sound');
        });
    }
};
