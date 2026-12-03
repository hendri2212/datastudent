<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('password_change_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('requested_at')->nullable();
            $table->timestamp('changed_at')->nullable();
            $table->string('changed_by');
            $table->timestamps();
            $table->index(['user_id', 'changed_at']);
        });

        DB::table('users')
            ->whereNotNull('password_changed_at')
            ->orWhereNotNull('password_reset_completed_at')
            ->get(['id', 'password_reset_requested_at', 'password_reset_completed_at', 'password_changed_at', 'password_changed_by'])
            ->each(function ($user): void {
                $changedAt = $user->password_changed_at ?? $user->password_reset_completed_at;
                if ($changedAt === null) {
                    return;
                }

                DB::table('password_change_histories')->insert([
                    'user_id' => $user->id,
                    'requested_at' => $user->password_reset_requested_at && $changedAt >= $user->password_reset_requested_at
                        ? $user->password_reset_requested_at
                        : null,
                    'changed_at' => $changedAt,
                    'changed_by' => $user->password_changed_by ?? 'Tidak tercatat',
                    'created_at' => $changedAt,
                    'updated_at' => $changedAt,
                ]);
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('password_change_histories');
    }
};
