<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        $addPath = ! Schema::hasColumn('users', 'notification_sound_path');
        $addName = ! Schema::hasColumn('users', 'notification_sound_name');

        if (! $addPath && ! $addName) {
            return;
        }

        Schema::table('users', function (Blueprint $table) use ($addPath, $addName): void {
            if ($addPath) {
                $table->string('notification_sound_path')->nullable();
            }
            if ($addName) {
                $table->string('notification_sound_name')->nullable();
            }
        });
    }

    public function down(): void
    {
        $columns = array_values(array_filter(
            ['notification_sound_path', 'notification_sound_name'],
            static fn (string $column): bool => Schema::hasColumn('users', $column),
        ));

        if ($columns !== []) {
            Schema::table('users', function (Blueprint $table) use ($columns): void {
                $table->dropColumn($columns);
            });
        }
    }
};
