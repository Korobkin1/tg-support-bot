<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        $addCustomName = ! Schema::hasColumn('bot_users', 'custom_name');
        $addInternalNote = ! Schema::hasColumn('bot_users', 'internal_note');
        $addSupportTags = ! Schema::hasColumn('bot_users', 'support_tags');

        if (! $addCustomName && ! $addInternalNote && ! $addSupportTags) {
            return;
        }

        Schema::table('bot_users', function (Blueprint $table) use ($addCustomName, $addInternalNote, $addSupportTags): void {
            if ($addCustomName) {
                $table->string('custom_name', 150)->nullable();
            }
            if ($addInternalNote) {
                $table->text('internal_note')->nullable();
            }
            if ($addSupportTags) {
                $table->json('support_tags')->nullable();
            }
        });
    }

    public function down(): void
    {
        // PR #250 may already have introduced these columns under this migration.
        // In that case rolling back this compatibility migration must preserve them.
        if (DB::table('migrations')->where('migration', '2026_10_26_120000_add_support_profiles_to_bot_users_table')->exists()) {
            return;
        }

        $columns = array_values(array_filter(
            ['custom_name', 'internal_note', 'support_tags'],
            static fn (string $column): bool => Schema::hasColumn('bot_users', $column),
        ));

        if ($columns !== []) {
            Schema::table('bot_users', function (Blueprint $table) use ($columns): void {
                $table->dropColumn($columns);
            });
        }
    }
};
