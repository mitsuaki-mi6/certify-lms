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
 * 質問掲示板一覧画面(QaThreadController::index)の検証。
 * 未認証ユーザーが一覧にアクセスした際、ログイン画面へリダイレクトされることを確認する。
 */
class IndexTest extends TestCase
{
    use RefreshDatabase;

    public function test_未認証ユーザーが一覧にアクセスするとログイン画面へリダイレクトされる(): void
    {
        // Arrange: 未認証状態（ゲスト）

        // Act
        $response = $this->get(route('qa-board.index'));

        // Assert: ログイン画面へリダイレクトされる
        $response->assertStatus(302);
        $response->assertRedirect(route('login'));
    }

    public function test_非受講中ユーザーが一覧にアクセスすると403になる(): void
    {
        // Arrange: 退会ユーザー（非受講中）を作成
        $withdrawnUser = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::Withdrawn,
        ]);

        // Act: 一覧画面へアクセス
        $response = $this->actingAs($withdrawnUser)
            ->get(route('qa-board.index'));

        // Assert: 403 Forbidden が返される
        $response->assertStatus(403);
    }

    public function test_管理者が一覧にアクセスすると403になる(): void
    {
        // Arrange
        // 管理者ユーザーを作成
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
        ]);

        // Act: 一覧画面へアクセス
        $response = $this->actingAs($admin)
            ->get(route('qa-board.index'));

        // Assert: 403 Forbidden が返される
        $response->assertStatus(403);
    }

    public function test_受講中の受講生が公開中資格のスレッド一覧を閲覧できる(): void
    {
        // Arrange
        // 公開中資格を作成
        $certification = Certification::factory()->create([
            'status' => CertificationStatus::Published,
        ]);
        // 質問投稿者となる受講生ユーザーを作成
        $student = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        // 質問テーブル（qa_threads）のレコードを作成
        $thread = QaThread::create([
            'certification_id' => $certification->id,
            'user_id' => $student->id,
            'title' => 'テスト質問タイトル',
            'body' => 'テスト質問本文',
        ]);

        // Act: 一覧画面へアクセス
        $response = $this->actingAs($student)
            ->get(route('qa-board.index'));

        // Assert: 200 OK が返され、公開中資格のスレッドが表示される
        $response->assertOk();
        $response->assertSee('テスト質問タイトル');
    }

    public function test_受講生には公開停止中資格のスレッドが表示されない(): void
    {
        // Arrange
        // 公開停止中資格(下書き)を作成
        $certification = Certification::factory()->create([
            'status' => CertificationStatus::Draft,
        ]);
        // 質問投稿者となる受講生ユーザーを作成
        $student = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        // 質問テーブル（qa_threads）のレコードを作成
        $thread = QaThread::create([
            'certification_id' => $certification->id,
            'user_id' => $student->id,
            'title' => 'テスト質問タイトル',
            'body' => 'テスト質問本文',
        ]);

        // Act: 一覧画面へアクセス
        $response = $this->actingAs($student)
            ->get(route('qa-board.index'));

        // Assert: 200 OK が返され、公開停止中資格のスレッドが表示されない
        $response->assertOk();
        $response->assertDontSee('テスト質問タイトル');
    }

    public function test_担当コーチが担当資格のスレッド一覧を閲覧できる(): void
    {
        // Arrange
        // 公開中資格を作成
        $certification = Certification::factory()->create([
            'status' => CertificationStatus::Published,
        ]);
        // 質問投稿者となる受講生ユーザーを作成
        $student = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        // 質問テーブル（qa_threads）のレコードを作成
        $thread = QaThread::create([
            'certification_id' => $certification->id,
            'user_id' => $student->id,
            'title' => 'テスト質問タイトル',
            'body' => 'テスト質問本文',
        ]);
        // 担当資格を割り当てる管理者ユーザーを作成
        $assigner = User::factory()->create([
            'role' => UserRole::Admin,
        ]);
        // コーチユーザーを作成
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

        // Act: 一覧画面へアクセス
        $response = $this->actingAs($coach)
            ->get(route('qa-board.index'));

        // Assert: 200 OK が返され、公開中資格のスレッドが表示される
        $response->assertOk();
        $response->assertSee('テスト質問タイトル');
    }

    public function test_担当外コーチのスレッドが除外される(): void
    {
        // Arrange
        // 公開中資格を作成
        $certification = Certification::factory()->create([
            'status' => CertificationStatus::Published,
        ]);
        // 質問投稿者となる受講生ユーザーを作成
        $student = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        // 質問テーブル（qa_threads）のレコードを作成
        $thread = QaThread::create([
            'certification_id' => $certification->id,
            'user_id' => $student->id,
            'title' => 'テスト質問タイトル',
            'body' => 'テスト質問本文',
        ]);
        // コーチユーザーを作成
        $coach = User::factory()->create([
            'role' => UserRole::Coach,
            'status' => UserStatus::InProgress,
        ]);

        // Act: 一覧画面へアクセス
        $response = $this->actingAs($coach)
            ->get(route('qa-board.index'));

        // Assert: 200 OK が返され、公開中資格のスレッドが表示されない
        $response->assertOk();
        $response->assertDontSee('テスト質問タイトル');
    }

    public function test_公開停止中資格のスレッドが除外される(): void
    {
        // Arrange
        // 公開停止中資格(下書き)を作成
        $certification = Certification::factory()->create([
            'status' => CertificationStatus::Draft,
        ]);
        // 質問投稿者となる受講生ユーザーを作成
        $student = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        // 質問テーブル（qa_threads）のレコードを作成
        $thread = QaThread::create([
            'certification_id' => $certification->id,
            'user_id' => $student->id,
            'title' => 'テスト質問タイトル',
            'body' => 'テスト質問本文',
        ]);

        // Act: 一覧画面へアクセス
        $response = $this->actingAs($student)
            ->get(route('qa-board.index'));

        // Assert: 200 OK が返され、公開停止中資格のスレッドが表示されない
        $response->assertOk();
        $response->assertDontSee('テスト質問タイトル');
    }

    public function test_スレッドが新着順で20件ページネーションされる(): void
    {
        // Arrange
        // 公開中資格を作成
        $certification = Certification::factory()->create([
            'status' => CertificationStatus::Published,
        ]);
        // 受講生ユーザーを作成
        $student = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        // 25件のスレッドを created_at を変えて作成（1〜25）
        $baseTime = now()->subMinutes(30);
        for ($i = 1; $i <= 25; $i++) {
            $thread = QaThread::create([
                'certification_id' => $certification->id,
                'user_id' => $student->id,
                'title' => sprintf('質問タイトル_%02d', $i),
                'body' => sprintf('質問本文_%02d', $i),
            ]);
            $thread->forceFill([
                'created_at' => $baseTime->copy()->addMinutes($i),
                'updated_at' => $baseTime->copy()->addMinutes($i),
            ])->save();
        }

        // Act: 一覧画面（1ページ目）へアクセス
        $response = $this->actingAs($student)
            ->get(route('qa-board.index'));

        // Assert: 200 OK が返され、最新20件（25〜06）が表示され、古い5件（01〜05）は1ページ目に表示されない
        $response->assertOk();
        for ($i = 25; $i >= 6; $i--) {
            $response->assertSee(sprintf('質問タイトル_%02d', $i));
        }
        for ($i = 5; $i >= 1; $i--) {
            $response->assertDontSee(sprintf('質問タイトル_%02d', $i));
        }
    }

    public function test_ページネーション時に検索と絞り込み条件が維持される(): void
    {
        // Arrange
        // 公開中資格を2つ作成（絞り込み対象と対象外）
        $targetCertification = Certification::factory()->create([
            'status' => CertificationStatus::Published,
        ]);
        $otherCertification = Certification::factory()->create([
            'status' => CertificationStatus::Published,
        ]);

        // 受講生ユーザーを作成
        $student = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);

        // 検索・絞り込み条件に合致するスレッドを25件作成（created_atをずらす）
        $baseTime = now()->subMinutes(30);
        for ($i = 1; $i <= 25; $i++) {
            $thread = QaThread::create([
                'certification_id' => $targetCertification->id,
                'user_id' => $student->id,
                'title' => sprintf('Laravel質問_%02d', $i),
                'body' => '検索テスト用本文',
            ]);
            $thread->forceFill([
                'created_at' => $baseTime->copy()->addMinutes($i),
                'updated_at' => $baseTime->copy()->addMinutes($i),
            ])->save();
        }

        // 絞り込み対象外の資格のスレッドを作成
        QaThread::create([
            'certification_id' => $otherCertification->id,
            'user_id' => $student->id,
            'title' => 'Laravel質問_別資格',
            'body' => '別資格の本文',
        ]);

        // 検索キーワードに合致しないスレッドを作成
        QaThread::create([
            'certification_id' => $targetCertification->id,
            'user_id' => $student->id,
            'title' => 'PHP質問_対象外',
            'body' => '別キーワードの本文',
        ]);

        // Act: 検索・絞り込み条件を付けて2ページ目へアクセス
        $response = $this->actingAs($student)
            ->get(route('qa-board.index', [
                'certification_id' => $targetCertification->id,
                'keyword' => 'Laravel',
                'page' => 2,
            ]));

        // Assert: 200 OK が返され、2ページ目（01〜05）が表示され、1ページ目（06〜25）や条件外は表示されない
        $response->assertOk();
        for ($i = 5; $i >= 1; $i--) {
            $response->assertSee(sprintf('Laravel質問_%02d', $i));
        }
        for ($i = 25; $i >= 6; $i--) {
            $response->assertDontSee(sprintf('Laravel質問_%02d', $i));
        }
        // 絞り込み条件（対象資格）が維持され、別資格のスレッドが出ないこと
        $response->assertDontSee('Laravel質問_別資格');

        // 検索条件（キーワード）が維持され、別キーワードのスレッドが出ないこと
        $response->assertDontSee('PHP質問_対象外');

        // 検索入力欄にキーワードが残っているかを確認
        $response->assertSee('value="Laravel"', false);
    }

    public function test_キーワード検索でタイトル質問本文回答本文の部分一致ができる(): void
    {
        // Arrange
        // 公開中資格を作成
        $certification = Certification::factory()->create([
            'status' => CertificationStatus::Published,
        ]);
        // 受講生ユーザーを作成
        $student = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);

        // 1. タイトルにキーワードを含むスレッド
        $titleMatchThread = QaThread::create([
            'certification_id' => $certification->id,
            'user_id' => $student->id,
            'title' => 'Laravelのルーティングについて',
            'body' => '質問本文のダミー',
        ]);

        // 2. 質問本文にキーワードを含むスレッド
        $bodyMatchThread = QaThread::create([
            'certification_id' => $certification->id,
            'user_id' => $student->id,
            'title' => '質問本文ヒット用スレッド',
            'body' => 'Laravelのミドルウェアの書き方を教えてください',
        ]);

        // 3. 回答本文にキーワードを含むスレッド（質問側にはキーワードなし）
        $replyMatchThread = QaThread::create([
            'certification_id' => $certification->id,
            'user_id' => $student->id,
            'title' => '回答本文ヒット用スレッド',
            'body' => '回答テスト用の質問本文',
        ]);
        QaReply::create([
            'qa_thread_id' => $replyMatchThread->id,
            'user_id' => $student->id,
            'body' => 'Laravelの公式ドキュメントを参照すると分かりやすいです',
        ]);

        // 4. どれにも一致しない対象外スレッド
        $unmatchedThread = QaThread::create([
            'certification_id' => $certification->id,
            'user_id' => $student->id,
            'title' => '対象外スレッド',
            'body' => '関係ない内容です',
        ]);

        // Act: キーワード「Laravel」で検索
        $response = $this->actingAs($student)
            ->get(route('qa-board.index', [
                'keyword' => 'Laravel',
            ]));

        // Assert: 3件すべてが表示され、対象外スレッドは表示されない
        $response->assertOk();
        $response->assertSee('Laravelのルーティングについて');
        $response->assertSee('質問本文ヒット用スレッド');
        $response->assertSee('回答本文ヒット用スレッド');
        $response->assertDontSee('対象外スレッド');
    }

    public function test_資格_i_d（公開中資格）での絞り込みができる(): void
    {
        // Arrange
        // 公開中資格を2つ作成（絞り込み対象と対象外）
        $targetCertification = Certification::factory()->create([
            'status' => CertificationStatus::Published,
        ]);
        $otherCertification = Certification::factory()->create([
            'status' => CertificationStatus::Published,
        ]);
        // 受講生ユーザーを作成
        $student = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);

        // 絞り込み対象スレッド
        QaThread::create([
            'certification_id' => $targetCertification->id,
            'user_id' => $student->id,
            'title' => '対象スレッド',
            'body' => '対象スレッド本文',
        ]);

        // 絞り込み対象外スレッド
        QaThread::create([
            'certification_id' => $otherCertification->id,
            'user_id' => $student->id,
            'title' => '対象外スレッド',
            'body' => '対象外スレッド本文',
        ]);

        // Act: 資格ID（公開中資格）での絞り込みで検索
        $response = $this->actingAs($student)
            ->get(route('qa-board.index', [
                'certification_id' => $targetCertification->id,
            ]));

        // Assert:絞り込み対象スレッドが表示され、対象外スレッドは表示されない
        $response->assertOk();
        $response->assertSee('対象スレッド');
        $response->assertDontSee('対象外スレッド');
    }

    public function test_未解決ステータスで絞り込みができる(): void
    {
        // Arrange
        // 公開中資格を作成
        $certification = Certification::factory()->create([
            'status' => CertificationStatus::Published,
        ]);
        // 受講生ユーザーを作成
        $student = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);

        // 未解決スレッド
        QaThread::create([
            'certification_id' => $certification->id,
            'user_id' => $student->id,
            'title' => '未解決スレッドタイトル',
            'body' => '未解決スレッド本文',
            'status' => 'unresolved',
        ]);

        // 解決済みスレッド
        QaThread::create([
            'certification_id' => $certification->id,
            'user_id' => $student->id,
            'title' => '解決済みスレッドタイトル',
            'body' => '解決済みスレッド本文',
            'status' => 'resolved',
        ]);

        // Act: status=unresolved で一覧へアクセス
        $response = $this->actingAs($student)
            ->get(route('qa-board.index', [
                'status' => 'unresolved',
            ]));

        // Assert: 未解決スレッドのみ表示され、解決済みスレッドは表示されない
        $response->assertOk();
        $response->assertSee('未解決スレッドタイトル');
        $response->assertDontSee('解決済みスレッドタイトル');
    }

    public function test_解決済みステータスで絞り込みができる(): void
    {
        // Arrange
        // 公開中資格を作成
        $certification = Certification::factory()->create([
            'status' => CertificationStatus::Published,
        ]);
        // 受講生ユーザーを作成
        $student = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);

        // 未解決スレッド
        QaThread::create([
            'certification_id' => $certification->id,
            'user_id' => $student->id,
            'title' => '未解決スレッドタイトル',
            'body' => '未解決スレッド本文',
            'status' => 'unresolved',
        ]);

        // 解決済みスレッド
        QaThread::create([
            'certification_id' => $certification->id,
            'user_id' => $student->id,
            'title' => '解決済みスレッドタイトル',
            'body' => '解決済みスレッド本文',
            'status' => 'resolved',
        ]);

        // Act: status=resolved で一覧へアクセス
        $response = $this->actingAs($student)
            ->get(route('qa-board.index', [
                'status' => 'resolved',
            ]));

        // Assert: 解決済みスレッドのみ表示され、未解決スレッドは表示されない
        $response->assertOk();
        $response->assertSee('解決済みスレッドタイトル');
        $response->assertDontSee('未解決スレッドタイトル');
    }
}
