<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('users')->select('id')->orderBy('id')->chunkById(100, function ($users): void {
            foreach ($users as $user) {
                DB::table('users')->where('id', $user->id)->update([
                    'session_token' => Str::random(64),
                ]);
            }
        });
    }

    public function down(): void
    {
        // Existing sessions must remain invalid after a rollback.
    }
};
