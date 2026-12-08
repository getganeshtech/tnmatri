<?php

use App\Modules\Profile\Profile;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('profiles', fn (Blueprint $table) => $table->char('profile_code', 15)->nullable()->unique());
        DB::table('profiles')->select('id')->whereNull('profile_code')->chunkById(500, function ($profiles): void {
            foreach ($profiles as $profile) {
                DB::table('profiles')->where('id', $profile->id)->update(['profile_code' => Profile::referenceFor($profile->id)]);
            }
        });
        Schema::table('otp_requests', fn (Blueprint $table) => $table->char('sms_proof_digest', 64)->nullable());
    }

    public function down(): void
    {
        Schema::table('otp_requests', fn (Blueprint $table) => $table->dropColumn('sms_proof_digest'));
        Schema::table('profiles', function (Blueprint $table): void {
            $table->dropUnique(['profile_code']);
            $table->dropColumn('profile_code');
        });
    }
};
