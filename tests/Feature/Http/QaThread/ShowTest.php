<?php

declare(strict_types=1);

namespace Tests\Feature\Http\QaThread;

use App\Enums\CertificationStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Certification;
use App\Models\QaReply;
use App\Models\QaThread;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * 質問スレッド詳細画面(QaThreadController::show)の検証。
 * 閲覧認可（受講生・担当コーチ・対象外ユーザー）やスレッド・回答の表示、操作制御を確認する。
 */
class ShowTest extends TestCase
{
    use RefreshDatabase;

    public function test_未認証ユーザーが詳細画面にアクセスするとログイン画面へリダイレクトされる(): void
    {
        // Arrange
        // 公開中資格を作成
        $certification = Certification::factory()->create([
            'status' => CertificationStatus::Published,
        ]);
        // 受講中の受講生ユーザーを作成
        $student = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        // 詳細表示対象のスレッドを作成
        $thread = QaThread::create([
            'certification_id' => $certification->id,
            'user_id' => $student->id,
            'title' => 'テスト質問タイトル',
            'body' => 'テスト質問本文',
        ]);

        // Act: 未認証状態（ゲスト）で詳細画面へアクセス
        $response = $this->get(route('qa-board.show', $thread));

        // Assert: 302リダイレクトでログイン画面へ遷移すること
        $response->assertStatus(302);
        $response->assertRedirect(route('login'));
    }

    public function test_非受講中ユーザーが詳細画面にアクセスすると403になる(): void
    {
        // Arrange
        // 公開中資格を作成
        $certification = Certification::factory()->create([
            'status' => CertificationStatus::Published,
        ]);
        // スレッド投稿者となる受講中の受講生ユーザーを作成
        $author = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        // 退会ユーザー（非受講中）を作成
        $withdrawnUser = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::Withdrawn,
        ]);
        // 詳細表示対象のスレッドを作成
        $thread = QaThread::create([
            'certification_id' => $certification->id,
            'user_id' => $author->id,
            'title' => 'テスト質問タイトル',
            'body' => 'テスト質問本文',
        ]);

        // Act: 非受講中ユーザーで詳細画面へアクセス
        $response = $this->actingAs($withdrawnUser)
            ->get(route('qa-board.show', $thread));

        // Assert: 403 Forbidden が返されること
        $response->assertStatus(403);
    }

    public function test_受講中の受講生が公開中資格のスレッド詳細を閲覧できる(): void
    {
        // Arrange
        // 公開中資格を作成
        $certification = Certification::factory()->create([
            'status' => CertificationStatus::Published,
        ]);
        // 受講中の受講生ユーザーを作成
        $student = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        // 公開中資格のスレッドを作成
        $thread = QaThread::create([
            'certification_id' => $certification->id,
            'user_id' => $student->id,
            'title' => '受講生閲覧スレッド',
            'body' => '受講生閲覧本文',
        ]);

        // Act: 受講中の受講生で詳細画面へアクセス
        $response = $this->actingAs($student)
            ->get(route('qa-board.show', $thread));

        // Assert: 200 OK が返され、スレッドのタイトルと本文が表示されること
        $response->assertOk();
        $response->assertSee('受講生閲覧スレッド');
        $response->assertSee('受講生閲覧本文');
    }

    public function test_担当コーチが担当資格のスレッド詳細を閲覧できる(): void
    {
        // Arrange
        // 公開中資格を作成
        $certification = Certification::factory()->create([
            'status' => CertificationStatus::Published,
        ]);
        // スレッド投稿者となる受講生ユーザーを作成
        $student = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        // 担当資格を割り当てる管理者ユーザーを作成
        $assigner = User::factory()->create([
            'role' => UserRole::Admin,
        ]);
        // 受講中のコーチユーザーを作成
        $coach = User::factory()->create([
            'role' => UserRole::Coach,
            'status' => UserStatus::InProgress,
        ]);
        // コーチに担当資格を割り当て
        DB::table('certification_coach_assignments')->insert([
            'id' => (string) Str::ulid(),
            'certification_id' => $certification->id,
            'user_id' => $coach->id,
            'assigned_by_user_id' => $assigner->id,
            'assigned_at' => now(),
        ]);
        // 担当資格のスレッドを作成
        $thread = QaThread::create([
            'certification_id' => $certification->id,
            'user_id' => $student->id,
            'title' => '担当コーチ閲覧スレッド',
            'body' => '担当コーチ閲覧本文',
        ]);

        // Act: 担当コーチで詳細画面へアクセス
        $response = $this->actingAs($coach)
            ->get(route('qa-board.show', $thread));

        // Assert: 200 OK が返され、担当資格のスレッドが表示されること
        $response->assertOk();
        $response->assertSee('担当コーチ閲覧スレッド');
    }

    public function test_担当外コーチがスレッド詳細にアクセスすると403になる(): void
    {
        // Arrange
        // 公開中資格を作成
        $certification = Certification::factory()->create([
            'status' => CertificationStatus::Published,
        ]);
        // スレッド投稿者となる受講生ユーザーを作成
        $student = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        // 担当割り当てのないコーチユーザーを作成
        $coach = User::factory()->create([
            'role' => UserRole::Coach,
            'status' => UserStatus::InProgress,
        ]);
        // 対象スレッドを作成
        $thread = QaThread::create([
            'certification_id' => $certification->id,
            'user_id' => $student->id,
            'title' => '担当外スレッド',
            'body' => '担当外本文',
        ]);

        // Act: 担当外コーチで詳細画面へアクセス
        $response = $this->actingAs($coach)
            ->get(route('qa-board.show', $thread));

        // Assert: 403 Forbidden が返されること
        $response->assertStatus(403);
    }

    public function test_公開停止中資格のスレッド詳細にアクセスすると403になる(): void
    {
        // Arrange
        // 公開停止中資格（下書き）を作成
        $certification = Certification::factory()->create([
            'status' => CertificationStatus::Draft,
        ]);
        // 受講中の受講生ユーザーを作成
        $student = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        // 公開停止中資格のスレッドを作成
        $thread = QaThread::create([
            'certification_id' => $certification->id,
            'user_id' => $student->id,
            'title' => '下書き資格スレッド',
            'body' => '下書き資格本文',
        ]);

        // Act: 受講生で公開停止中資格のスレッド詳細へアクセス
        $response = $this->actingAs($student)
            ->get(route('qa-board.show', $thread));

        // Assert: 403 Forbidden が返されること
        $response->assertStatus(403);
    }

    public function test_管理者が詳細画面にアクセスすると403になる(): void
    {
        // Arrange
        // 公開中資格を作成
        $certification = Certification::factory()->create([
            'status' => CertificationStatus::Published,
        ]);
        // スレッド投稿者となる受講生ユーザーを作成
        $student = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        // 管理者ユーザーを作成
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
        ]);
        // 対象スレッドを作成
        $thread = QaThread::create([
            'certification_id' => $certification->id,
            'user_id' => $student->id,
            'title' => '管理者アクセススレッド',
            'body' => '管理者アクセス本文',
        ]);

        // Act: 管理者で詳細画面へアクセス
        $response = $this->actingAs($admin)
            ->get(route('qa-board.show', $thread));

        // Assert: 403 Forbidden が返されること
        $response->assertStatus(403);
    }

    public function test_スレッド本文・資格・状態バッジ・投稿者・日時と配下回答が時系列順に表示される(): void
    {
        // Arrange
        // 資格名を指定して公開中資格を作成
        $certification = Certification::factory()->create([
            'name' => '基本情報技術者',
            'status' => CertificationStatus::Published,
        ]);
        // 投稿者名を指定して受講生ユーザーを作成
        $student = User::factory()->create([
            'name' => '山田太郎',
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        // 2時間前に投稿されたスレッドを作成（create後にforceFillで日時を上書き）
        $threadCreatedAt = now()->subHours(2)->setSecond(0);
        $thread = QaThread::create([
            'certification_id' => $certification->id,
            'user_id' => $student->id,
            'title' => '詳細表示スレッド',
            'body' => '詳細表示の質問本文です',
        ]);
        $thread->forceFill([
            'created_at' => $threadCreatedAt,
            'updated_at' => $threadCreatedAt,
        ])->save();
        // 1時間前の回答を作成
        $olderReply = QaReply::create([
            'qa_thread_id' => $thread->id,
            'user_id' => $student->id,
            'body' => '最初の回答コメント',
        ]);
        $olderReply->forceFill([
            'created_at' => now()->subHour(),
            'updated_at' => now()->subHour(),
        ])->save();

        // 10分前の回答を作成
        $newerReply = QaReply::create([
            'qa_thread_id' => $thread->id,
            'user_id' => $student->id,
            'body' => 'あとの回答コメント',
        ]);
        $newerReply->forceFill([
            'created_at' => now()->subMinutes(10),
            'updated_at' => now()->subMinutes(10),
        ])->save();

        // Act: 詳細画面へアクセス
        $response = $this->actingAs($student)
            ->get(route('qa-board.show', $thread));

        // Assert: 200 OK が返され、スレッド情報・状態バッジ・投稿者・日時・回答が時系列順に表示されること
        $response->assertOk();
        $response->assertSee('詳細表示スレッド');
        $response->assertSee('詳細表示の質問本文です');
        $response->assertSee('基本情報技術者');
        $response->assertSee('未解決');
        $response->assertSee('山田太郎');
        $response->assertSee($threadCreatedAt->format('Y/m/d H:i'));
        $response->assertSeeInOrder([
            '最初の回答コメント',
            'あとの回答コメント',
        ]);
    }

    public function test_投稿者本人には編集削除解決未解決操作が表示される(): void
    {
        // Arrange
        // 公開中資格を作成
        $certification = Certification::factory()->create([
            'status' => CertificationStatus::Published,
        ]);
        // スレッド投稿者本人を作成
        $author = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        // 投稿者本人が作成したスレッドを用意
        $thread = QaThread::create([
            'certification_id' => $certification->id,
            'user_id' => $author->id,
            'title' => '本人操作スレッド',
            'body' => '本人操作本文',
        ]);

        // Act: 投稿者本人で詳細画面へアクセス
        $response = $this->actingAs($author)
            ->get(route('qa-board.show', $thread));

        // Assert: 編集・削除などの操作リンクが表示されること
        $response->assertOk();
        $response->assertSee(route('qa-board.edit', $thread), false);
        $response->assertSee(route('qa-board.destroy', $thread), false);
    }

    public function test_投稿者以外のユーザーには編集削除解決未解決操作が表示されない(): void
    {
        // Arrange
        // 公開中資格を作成
        $certification = Certification::factory()->create([
            'status' => CertificationStatus::Published,
        ]);
        // スレッド投稿者を作成
        $author = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        // 別の受講生ユーザーを作成
        $otherStudent = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        // 投稿者本人のスレッドを作成
        $thread = QaThread::create([
            'certification_id' => $certification->id,
            'user_id' => $author->id,
            'title' => '他人閲覧スレッド',
            'body' => '他人閲覧本文',
        ]);

        // Act: 投稿者以外の受講生で詳細画面へアクセス
        $response = $this->actingAs($otherStudent)
            ->get(route('qa-board.show', $thread));

        // Assert: 編集・削除・解決/未解決の操作ボタンが表示されないこと
        $response->assertOk();
        $response->assertDontSee(route('qa-board.edit', $thread), false);
        $response->assertDontSee('この質問を削除しますか？');
        $response->assertDontSee('解決済にする');
        $response->assertDontSee('未解決にする');
    }

    public function test_受講生コーチには回答投稿フォームが表示される(): void
    {
        // Arrange
        // 公開中資格を作成
        $certification = Certification::factory()->create([
            'status' => CertificationStatus::Published,
        ]);
        // 受講中の受講生ユーザーを作成
        $student = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        // 対象スレッドを作成
        $thread = QaThread::create([
            'certification_id' => $certification->id,
            'user_id' => $student->id,
            'title' => '回答フォーム確認スレッド',
            'body' => '回答フォーム確認本文',
        ]);

        // Act: 受講生で詳細画面へアクセス
        $response = $this->actingAs($student)
            ->get(route('qa-board.show', $thread));

        // Assert: 回答投稿フォームの送信先ルートが表示されること
        $response->assertOk();
        $response->assertSee(route('qa-board.replies.store', $thread), false);
    }
}
