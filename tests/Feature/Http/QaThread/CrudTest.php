<?php

declare(strict_types=1);

namespace Tests\Feature\Http\QaThread;

use App\Enums\CertificationStatus;
use App\Enums\QaThreadStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Certification;
use App\Models\QaReply;
use App\Models\QaThread;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 質問スレッドの投稿・編集・削除・解決切替(/qa-board/*)の検証。
 * 認証・認可、初期状態、資格ID固定、状態遷移、回答有無による削除制御を確認する。
 */
class CrudTest extends TestCase
{
    use RefreshDatabase;

    public function test_未認証ユーザーが新規投稿・作成にアクセスするとリダイレクトされる(): void
    {
        // Arrange: 事前データなし（ゲスト状態）

        // Act: 新規作成画面および投稿エンドポイントへアクセス
        $createResponse = $this->get(route('qa-board.create'));
        $storeResponse = $this->post(route('qa-board.store'), []);

        // Assert: ログイン画面へリダイレクトされること
        $createResponse->assertStatus(302);
        $createResponse->assertRedirect(route('login'));
        $storeResponse->assertStatus(302);
        $storeResponse->assertRedirect(route('login'));
    }

    public function test_未認証ユーザーが編集・更新にアクセスするとリダイレクトされる(): void
    {
        // Arrange: 公開中資格と対象スレッドを作成
        $certification = Certification::factory()->create([
            'status' => CertificationStatus::Published,
        ]);
        $author = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        $thread = QaThread::create([
            'certification_id' => $certification->id,
            'user_id' => $author->id,
            'title' => '編集対象タイトル',
            'body' => '編集対象本文',
        ]);

        // Act: 未認証状態で編集画面および更新エンドポイントへアクセス
        $editResponse = $this->get(route('qa-board.edit', $thread));
        $updateResponse = $this->patch(route('qa-board.update', $thread), [
            'title' => '更新後タイトル',
            'body' => '更新後本文',
        ]);

        // Assert: ログイン画面へリダイレクトされること
        $editResponse->assertStatus(302);
        $editResponse->assertRedirect(route('login'));
        $updateResponse->assertStatus(302);
        $updateResponse->assertRedirect(route('login'));
    }

    public function test_未認証ユーザーが削除にアクセスするとリダイレクトされる(): void
    {
        // Arrange: 公開中資格と対象スレッドを作成
        $certification = Certification::factory()->create([
            'status' => CertificationStatus::Published,
        ]);
        $author = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        $thread = QaThread::create([
            'certification_id' => $certification->id,
            'user_id' => $author->id,
            'title' => '削除対象タイトル',
            'body' => '削除対象本文',
        ]);

        // Act: 未認証状態で削除エンドポイントへアクセス
        $response = $this->delete(route('qa-board.destroy', $thread));

        // Assert: ログイン画面へリダイレクトされ、レコードが残ること
        $response->assertStatus(302);
        $response->assertRedirect(route('login'));
        $this->assertDatabaseHas('qa_threads', ['id' => $thread->id]);
    }

    public function test_未認証ユーザーが解決・未解決切替にアクセスするとリダイレクトされる(): void
    {
        // Arrange: 公開中資格、投稿者、未解決スレッドと解決済みスレッドを作成
        $certification = Certification::factory()->create([
            'status' => CertificationStatus::Published,
        ]);
        $author = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        $unresolvedThread = QaThread::create([
            'certification_id' => $certification->id,
            'user_id' => $author->id,
            'title' => '未解決スレッド',
            'body' => '未解決本文',
        ]);
        $resolvedThread = QaThread::create([
            'certification_id' => $certification->id,
            'user_id' => $author->id,
            'title' => '解決済みスレッド',
            'body' => '解決済み本文',
            'resolved_at' => now(),
        ]);

        // Act: 未認証状態で解決・未解決切替エンドポイントへアクセス
        $resolveResponse = $this->post(route('qa-board.resolve', $unresolvedThread));
        $unresolveResponse = $this->post(route('qa-board.unresolve', $resolvedThread));

        // Assert: どちらもログイン画面へリダイレクトされること
        $resolveResponse->assertStatus(302);
        $resolveResponse->assertRedirect(route('login'));
        $unresolveResponse->assertStatus(302);
        $unresolveResponse->assertRedirect(route('login'));
    }

    public function test_コーチや非受講中ユーザーは新規投稿画面を表示できない（403）(): void
    {
        // Arrange: 受講中コーチと退会（非受講中）受講生を作成
        $coach = User::factory()->create([
            'role' => UserRole::Coach,
            'status' => UserStatus::InProgress,
        ]);
        $withdrawnStudent = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::Withdrawn,
        ]);

        // Act: 各ユーザーで新規投稿画面へアクセス
        $coachResponse = $this->actingAs($coach)->get(route('qa-board.create'));
        $withdrawnResponse = $this->actingAs($withdrawnStudent)->get(route('qa-board.create'));

        // Assert: どちらも403 Forbiddenになること
        $coachResponse->assertStatus(403);
        $withdrawnResponse->assertStatus(403);
    }

    public function test_コーチや非受講中ユーザーは新規投稿を実行できない（403）(): void
    {
        // Arrange: 公開中資格、受講中コーチ、非受講中ユーザーを作成
        $certification = Certification::factory()->create([
            'status' => CertificationStatus::Published,
        ]);
        $coach = User::factory()->create([
            'role' => UserRole::Coach,
            'status' => UserStatus::InProgress,
        ]);
        $withdrawnStudent = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::Withdrawn,
        ]);
        $payload = [
            'certification_id' => $certification->id,
            'title' => '投稿不可タイトル',
            'body' => '投稿不可本文',
        ];

        // Act: 各ユーザーで新規投稿を実行
        $coachResponse = $this->actingAs($coach)->post(route('qa-board.store'), $payload);
        $withdrawnResponse = $this->actingAs($withdrawnStudent)->post(route('qa-board.store'), $payload);

        // Assert: どちらも403になり、DBに保存されないこと
        $coachResponse->assertStatus(403);
        $withdrawnResponse->assertStatus(403);
        $this->assertDatabaseMissing('qa_threads', ['title' => '投稿不可タイトル']);
    }

    public function test_受講中の受講生が新規投稿画面を表示できる(): void
    {
        // Arrange: 公開中資格と受講中の受講生を作成
        Certification::factory()->create([
            'name' => '基本情報技術者',
            'status' => CertificationStatus::Published,
        ]);
        $student = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);

        // Act: 受講生で新規投稿画面へアクセス
        $response = $this->actingAs($student)->get(route('qa-board.create'));

        // Assert: 200 OKが返り、公開中資格が表示されること
        $response->assertOk();
        $response->assertSee('基本情報技術者');
    }

    public function test_受講中の受講生が公開中資格を選択してスレッドを新規投稿できる(): void
    {
        // Arrange: 公開中資格と受講中の受講生を作成
        $certification = Certification::factory()->create([
            'status' => CertificationStatus::Published,
        ]);
        $student = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);

        // Act: 公開中資格を指定してスレッドを新規投稿
        $response = $this->actingAs($student)->post(route('qa-board.store'), [
            'certification_id' => $certification->id,
            'title' => '新規質問タイトル',
            'body' => '新規質問の本文です',
        ]);

        // Assert: 作成されたスレッドの初期状態が未解決であること
        $thread = QaThread::where('title', '新規質問タイトル')->firstOrFail();
        $response->assertStatus(302);
        $this->assertSame($certification->id, $thread->certification_id);
        $this->assertSame($student->id, $thread->user_id);
        $this->assertSame('新規質問の本文です', $thread->body);
        $this->assertNull($thread->resolved_at);
        if (enum_exists(QaThreadStatus::class)) {
            $this->assertSame(QaThreadStatus::Unresolved, $thread->status);
        }
    }

    public function test_投稿者本人がスレッド編集画面を表示できる(): void
    {
        // Arrange: 公開中資格、投稿者本人、スレッドを作成
        $certification = Certification::factory()->create([
            'status' => CertificationStatus::Published,
        ]);
        $author = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        $thread = QaThread::create([
            'certification_id' => $certification->id,
            'user_id' => $author->id,
            'title' => '編集画面表示タイトル',
            'body' => '編集画面表示本文',
        ]);

        // Act: 投稿者本人で編集画面へアクセス
        $response = $this->actingAs($author)->get(route('qa-board.edit', $thread));

        // Assert: 200 OKが返り、既存タイトル・本文が表示されること
        $response->assertOk();
        $response->assertSee('編集画面表示タイトル');
        $response->assertSee('編集画面表示本文');
    }

    public function test_投稿者以外のユーザーがスレッド編集画面を表示すると403になる(): void
    {
        // Arrange: 投稿者、別受講生、スレッドを作成
        $certification = Certification::factory()->create([
            'status' => CertificationStatus::Published,
        ]);
        $author = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        $otherStudent = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        $thread = QaThread::create([
            'certification_id' => $certification->id,
            'user_id' => $author->id,
            'title' => '他人のスレッド',
            'body' => '他人の本文',
        ]);

        // Act: 投稿者以外の受講生で編集画面へアクセス
        $response = $this->actingAs($otherStudent)->get(route('qa-board.edit', $thread));

        // Assert: 403 Forbiddenになること
        $response->assertStatus(403);
    }

    public function test_投稿者本人がスレッドを編集・更新できる(): void
    {
        // Arrange: 公開中資格、投稿者本人、スレッドを作成
        $certification = Certification::factory()->create([
            'status' => CertificationStatus::Published,
        ]);
        $author = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        $thread = QaThread::create([
            'certification_id' => $certification->id,
            'user_id' => $author->id,
            'title' => '更新前タイトル',
            'body' => '更新前本文',
        ]);

        // Act: 投稿者本人でスレッドを更新
        $response = $this->actingAs($author)->patch(route('qa-board.update', $thread), [
            'title' => '更新後タイトル',
            'body' => '更新後本文',
        ]);

        // Assert: リダイレクトされ、DBの内容が更新されること
        $thread->refresh();
        $response->assertStatus(302);
        $this->assertSame('更新後タイトル', $thread->title);
        $this->assertSame('更新後本文', $thread->body);
    }

    public function test_投稿者本人がスレッド更新時に資格_i_dを変更しようとしても変更されない(): void
    {
        // Arrange: 2つの公開中資格、投稿者本人、元資格のスレッドを作成
        $originalCertification = Certification::factory()->create([
            'status' => CertificationStatus::Published,
        ]);
        $otherCertification = Certification::factory()->create([
            'status' => CertificationStatus::Published,
        ]);
        $author = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        $thread = QaThread::create([
            'certification_id' => $originalCertification->id,
            'user_id' => $author->id,
            'title' => '資格固定テストタイトル',
            'body' => '資格固定テスト本文',
        ]);

        // Act: 更新リクエストに別の certification_id を混ぜて送信
        $response = $this->actingAs($author)->patch(route('qa-board.update', $thread), [
            'certification_id' => $otherCertification->id,
            'title' => '資格変更試行後タイトル',
            'body' => '資格変更試行後本文',
        ]);

        // Assert: タイトル・本文は更新されても certification_id は元のまま維持されること
        $thread->refresh();
        $response->assertStatus(302);
        $this->assertSame($originalCertification->id, $thread->certification_id);
        $this->assertSame('資格変更試行後タイトル', $thread->title);
    }

    public function test_投稿者以外のユーザーがスレッド編集・更新を実行すると403になる(): void
    {
        // Arrange: 投稿者、別受講生、スレッドを作成
        $certification = Certification::factory()->create([
            'status' => CertificationStatus::Published,
        ]);
        $author = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        $otherStudent = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        $thread = QaThread::create([
            'certification_id' => $certification->id,
            'user_id' => $author->id,
            'title' => '元のタイトル',
            'body' => '元の本文',
        ]);

        // Act: 投稿者以外のユーザーで更新を実行
        $response = $this->actingAs($otherStudent)->patch(route('qa-board.update', $thread), [
            'title' => '不正更新タイトル',
            'body' => '不正更新本文',
        ]);

        // Assert: 403になり、DBが変更されないこと
        $thread->refresh();
        $response->assertStatus(403);
        $this->assertSame('元のタイトル', $thread->title);
        $this->assertSame('元の本文', $thread->body);
    }

    public function test_投稿者本人がスレッドを解決済みにするとresolved_atが設定される(): void
    {
        // Arrange: 公開中資格、投稿者本人、未解決スレッドを作成
        $certification = Certification::factory()->create([
            'status' => CertificationStatus::Published,
        ]);
        $author = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        $thread = QaThread::create([
            'certification_id' => $certification->id,
            'user_id' => $author->id,
            'title' => '解決切替スレッド',
            'body' => '解決切替本文',
        ]);

        // Act: 投稿者本人で解決済み切替を実行
        $response = $this->actingAs($author)->post(route('qa-board.resolve', $thread));

        // Assert: resolved_at が設定されること
        $thread->refresh();
        $response->assertStatus(302);
        $this->assertNotNull($thread->resolved_at);
    }

    public function test_投稿者本人がスレッドを未解決に戻すとresolved_atが_nul_lになる(): void
    {
        // Arrange: 公開中資格、投稿者本人、解決済みスレッドを作成
        $certification = Certification::factory()->create([
            'status' => CertificationStatus::Published,
        ]);
        $author = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        $thread = QaThread::create([
            'certification_id' => $certification->id,
            'user_id' => $author->id,
            'title' => '未解決戻しスレッド',
            'body' => '未解決戻し本文',
            'resolved_at' => now(),
        ]);

        // Act: 投稿者本人で未解決へ戻す処理を実行
        $response = $this->actingAs($author)->post(route('qa-board.unresolve', $thread));

        // Assert: resolved_at が NULL になること
        $thread->refresh();
        $response->assertStatus(302);
        $this->assertNull($thread->resolved_at);
    }

    public function test_投稿者以外のユーザーが解決・未解決切替を実行すると403になる(): void
    {
        // Arrange: 投稿者、別受講生、スレッドを作成
        $certification = Certification::factory()->create([
            'status' => CertificationStatus::Published,
        ]);
        $author = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        $otherStudent = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        $thread = QaThread::create([
            'certification_id' => $certification->id,
            'user_id' => $author->id,
            'title' => '他人のスレッド',
            'body' => '他人の本文',
        ]);

        // Act: 投稿者以外のユーザーで解決・未解決切替を実行
        $resolveResponse = $this->actingAs($otherStudent)->post(route('qa-board.resolve', $thread));
        $unresolveResponse = $this->actingAs($otherStudent)->post(route('qa-board.unresolve', $thread));

        // Assert: どちらも403 Forbiddenになること
        $resolveResponse->assertStatus(403);
        $unresolveResponse->assertStatus(403);
    }

    public function test_回答0件のスレッドは投稿者本人が物理削除できる(): void
    {
        // Arrange: 公開中資格、投稿者本人、回答0件のスレッドを作成
        $certification = Certification::factory()->create([
            'status' => CertificationStatus::Published,
        ]);
        $author = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        $thread = QaThread::create([
            'certification_id' => $certification->id,
            'user_id' => $author->id,
            'title' => '削除可能スレッド',
            'body' => '削除可能本文',
        ]);

        // Act: 投稿者本人でスレッドを削除
        $response = $this->actingAs($author)->delete(route('qa-board.destroy', $thread));

        // Assert: リダイレクトされ、DBから物理削除されること
        $response->assertStatus(302);
        $this->assertDatabaseMissing('qa_threads', ['id' => $thread->id]);
    }

    public function test_回答ありのスレッドは投稿者本人でも削除されずエラーになる(): void
    {
        // Arrange: 公開中資格、投稿者、スレッド、および配下回答を作成
        $certification = Certification::factory()->create([
            'status' => CertificationStatus::Published,
        ]);
        $author = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        $thread = QaThread::create([
            'certification_id' => $certification->id,
            'user_id' => $author->id,
            'title' => '回答ありスレッド',
            'body' => '回答あり本文',
        ]);
        QaReply::create([
            'qa_thread_id' => $thread->id,
            'user_id' => $author->id,
            'body' => '回答が存在するコメント',
        ]);

        // Act: 投稿者本人で削除を実行
        $response = $this->actingAs($author)->delete(route('qa-board.destroy', $thread));

        // Assert: スレッドが削除されず、エラーが表示されること
        $response->assertStatus(302);
        $this->assertDatabaseHas('qa_threads', ['id' => $thread->id]);
        $response->assertSessionHas('error', '回答が付いているスレッドは削除できません。');
    }

    public function test_投稿者以外のユーザーがスレッド削除を実行すると403になる(): void
    {
        // Arrange: 投稿者、別受講生、スレッドを作成
        $certification = Certification::factory()->create([
            'status' => CertificationStatus::Published,
        ]);
        $author = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        $otherStudent = User::factory()->create([
            'role' => UserRole::Student,
            'status' => UserStatus::InProgress,
        ]);
        $thread = QaThread::create([
            'certification_id' => $certification->id,
            'user_id' => $author->id,
            'title' => '削除不可スレッド',
            'body' => '削除不可本文',
        ]);

        // Act: 投稿者以外のユーザーで削除を実行
        $response = $this->actingAs($otherStudent)->delete(route('qa-board.destroy', $thread));

        // Assert: 403 Forbiddenになり、DBから削除されないこと
        $response->assertStatus(403);
        $this->assertDatabaseHas('qa_threads', ['id' => $thread->id]);
    }
}
