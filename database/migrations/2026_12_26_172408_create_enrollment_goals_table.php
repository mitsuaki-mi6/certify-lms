<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 受講登録ごとの個人学習目標テーブル。
 *
 * 受講生本人が受講登録(enrollment)単位で目標を管理する。
 * 達成状態は achieved_at の有無(未達成: null / 達成済: 達成日時)で管理する。
 * 親の enrollment が物理削除された場合は cascadeOnDelete() で連動削除する。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('enrollment_goals', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('enrollment_id')
                ->constrained('enrollments')
                ->cascadeOnDelete();
            $table->string('title', 100);
            $table->text('description')->nullable();
            $table->date('target_date')->nullable();
            $table->dateTime('achieved_at')->nullable();
            $table->timestamps();

            $table->index(['enrollment_id', 'target_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('enrollment_goals');
    }
};
