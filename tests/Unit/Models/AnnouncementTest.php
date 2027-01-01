<?php

declare(strict_types=1);

namespace Tests\Unit\Models;

use App\Enums\AnnouncementTargetType;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Announcement;
use App\Models\Certification;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Announcement モデルの属性・キャスト・リレーション・外部キー制約を検証する Unit テスト。
 */
class AnnouncementTest extends TestCase
{
    use RefreshDatabase;

    public function test_作成時の属性とキャストおよび_d_b既定値を確認(): void
    {
        // Arrange
        // 配信者（管理者）ユーザーを作成
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::InProgress,
        ]);
        $dispatchedAt = Carbon::parse('2027-01-01 10:00:00');

        // Act
        // お知らせレコードを作成（dispatched_count は未指定で DB 既定値 0 を確認）
        $announcement = Announcement::create([
            'title' => 'メンテナンス予告',
            'body' => '本日深夜にメンテナンスを実施します。',
            'target_type' => AnnouncementTargetType::AllStudents,
            'dispatched_at' => $dispatchedAt,
            'created_by' => $admin->id,
        ]);
        $announcement->refresh();

        // Assert
        // ULID主キー（26文字）・キャスト・DB既定値を検証
        $this->assertNotEmpty($announcement->id);
        $this->assertSame(26, strlen((string) $announcement->id));
        $this->assertInstanceOf(AnnouncementTargetType::class, $announcement->target_type);
        $this->assertSame(AnnouncementTargetType::AllStudents, $announcement->target_type);
        $this->assertInstanceOf(Carbon::class, $announcement->dispatched_at);
        $this->assertTrue($announcement->dispatched_at->equalTo($dispatchedAt));
        $this->assertIsInt($announcement->dispatched_count);
        $this->assertSame(0, $announcement->dispatched_count);
    }

    public function test_対象資格リレーションで資格モデルを取得できる(): void
    {
        // Arrange
        // 資格・管理者・お知らせを作成
        $certification = Certification::factory()->create();
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
        ]);
        $announcement = Announcement::create([
            'title' => '資格別お知らせ',
            'body' => '対象資格の受講生向け案内です。',
            'target_type' => AnnouncementTargetType::Certification,
            'target_certification_id' => $certification->id,
            'dispatched_count' => 1,
            'dispatched_at' => now(),
            'created_by' => $admin->id,
        ]);

        // Act
        // リレーション定義と関連モデルを取得
        $relation = $announcement->targetCertification();
        $relatedCertification = $announcement->targetCertification;

        // Assert
        // BelongsTo かつ紐づく資格モデルであることを検証
        $this->assertInstanceOf(BelongsTo::class, $relation);
        $this->assertNotNull($relatedCertification);
        $this->assertSame($certification->id, $relatedCertification->id);
    }

    public function test_対象ユーザーリレーションでユーザーモデルを取得できる(): void
    {
        // Arrange
        // 対象受講生・管理者・お知らせを作成
        $student = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
        ]);
        $announcement = Announcement::create([
            'title' => '個別お知らせ',
            'body' => '個別連絡です。',
            'target_type' => AnnouncementTargetType::User,
            'target_user_id' => $student->id,
            'dispatched_count' => 1,
            'dispatched_at' => now(),
            'created_by' => $admin->id,
        ]);

        // Act
        // リレーション定義と関連モデルを取得
        $relation = $announcement->targetUser();
        $relatedUser = $announcement->targetUser;

        // Assert
        // BelongsTo かつ紐づくユーザーモデルであることを検証
        $this->assertInstanceOf(BelongsTo::class, $relation);
        $this->assertNotNull($relatedUser);
        $this->assertSame($student->id, $relatedUser->id);
    }

    public function test_配信者リレーションで作成者ユーザーを取得できる(): void
    {
        // Arrange
        // 管理者・お知らせを作成
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
        ]);
        $announcement = Announcement::create([
            'title' => '配信者確認',
            'body' => '本文です。',
            'target_type' => AnnouncementTargetType::AllStudents,
            'dispatched_count' => 0,
            'dispatched_at' => now(),
            'created_by' => $admin->id,
        ]);

        // Act
        // リレーション定義と関連モデルを取得
        $relation = $announcement->createdBy();
        $creator = $announcement->createdBy;

        // Assert
        // BelongsTo かつ配信者ユーザーモデルであることを検証
        $this->assertInstanceOf(BelongsTo::class, $relation);
        $this->assertNotNull($creator);
        $this->assertSame($admin->id, $creator->id);
    }

    public function test_対象資格削除時に配信先資格_i_dが_nul_lになる(): void
    {
        // Arrange
        // 資格・管理者・お知らせを作成
        $certification = Certification::factory()->create();
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
        ]);
        $announcement = Announcement::create([
            'title' => '資格削除テスト',
            'body' => '本文です。',
            'target_type' => AnnouncementTargetType::Certification,
            'target_certification_id' => $certification->id,
            'dispatched_count' => 0,
            'dispatched_at' => now(),
            'created_by' => $admin->id,
        ]);

        // Act
        // 対象資格を削除
        $certification->delete();
        $announcement->refresh();

        // Assert
        // 外部キー制約（nullOnDelete）により NULL になることを検証
        $this->assertNull($announcement->target_certification_id);
    }

    public function test_対象ユーザー削除時に配信先ユーザー_i_dが_nul_lになる(): void
    {
        // Arrange
        // 対象ユーザー・管理者・お知らせを作成
        $student = User::factory()->create([
            'role' => UserRole::Student,
        ]);
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
        ]);
        $announcement = Announcement::create([
            'title' => 'ユーザー削除テスト',
            'body' => '本文です。',
            'target_type' => AnnouncementTargetType::User,
            'target_user_id' => $student->id,
            'dispatched_count' => 0,
            'dispatched_at' => now(),
            'created_by' => $admin->id,
        ]);

        // Act
        // User は SoftDeletes のため物理削除（forceDelete）で外部キー制約を発火させる
        $student->forceDelete();
        $announcement->refresh();

        // Assert
        // 外部キー制約（nullOnDelete）により NULL になることを検証
        $this->assertNull($announcement->target_user_id);
    }

    public function test_配信者ユーザー削除が外部キー制約で拒否される(): void
    {
        // Arrange
        // 管理者・お知らせを作成
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
        ]);
        Announcement::create([
            'title' => '配信者削除拒否テスト',
            'body' => '本文です。',
            'target_type' => AnnouncementTargetType::AllStudents,
            'dispatched_count' => 0,
            'dispatched_at' => now(),
            'created_by' => $admin->id,
        ]);

        // Act & Assert
        // User は SoftDeletes のため物理削除（forceDelete）で外部キー制約（restrictOnDelete）を検証
        $this->expectException(QueryException::class);
        $admin->forceDelete();
    }
}
