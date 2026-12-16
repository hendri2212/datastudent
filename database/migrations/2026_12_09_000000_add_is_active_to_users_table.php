<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('is_active')->default(true)->after('role');
        });

        $trashedProfiles = DB::table('students')->whereNotNull('deleted_at');
        $userIds = (clone $trashedProfiles)->whereNotNull('user_id')->pluck('user_id');
        $emails = (clone $trashedProfiles)->whereNull('user_id')->whereNotNull('email')->pluck('email');

        DB::table('users')->where('role', 'student')->whereIn('id', $userIds)->update(['is_active' => false]);
        DB::table('users')->where('role', 'student')->whereIn('email', $emails)->update(['is_active' => false]);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('is_active');
        });
    }
};
