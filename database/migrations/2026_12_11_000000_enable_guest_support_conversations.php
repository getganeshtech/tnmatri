<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::connection()->getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE support_tickets
                DROP FOREIGN KEY support_tickets_user_id_foreign,
                MODIFY user_id BIGINT UNSIGNED NULL,
                ADD COLUMN guest_session_hash VARCHAR(64) NULL,
                ADD INDEX support_tickets_guest_lookup (brand_id, guest_session_hash),
                ADD CONSTRAINT support_tickets_member_foreign FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE');

            return;
        }

        Schema::table('support_tickets', function (Blueprint $table): void {
            $table->unsignedBigInteger('user_id')->nullable()->change();
            $table->string('guest_session_hash', 64)->nullable();
            $table->index(['brand_id', 'guest_session_hash'], 'support_tickets_guest_lookup');
        });
    }

    public function down(): void
    {
        if (DB::table('support_tickets')->whereNull('user_id')->exists()) {
            throw new RuntimeException('Guest conversations cannot be represented by the previous schema.');
        }

        if (DB::connection()->getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE support_tickets
                DROP FOREIGN KEY support_tickets_member_foreign,
                DROP INDEX support_tickets_guest_lookup,
                DROP COLUMN guest_session_hash,
                MODIFY user_id BIGINT UNSIGNED NOT NULL,
                ADD CONSTRAINT support_tickets_user_id_foreign FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE');

            return;
        }

        Schema::table('support_tickets', function (Blueprint $table): void {
            $table->dropIndex('support_tickets_guest_lookup');
            $table->dropColumn('guest_session_hash');
            $table->unsignedBigInteger('user_id')->nullable(false)->change();
        });
    }
};
