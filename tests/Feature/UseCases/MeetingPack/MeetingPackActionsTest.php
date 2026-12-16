<?php

declare(strict_types=1);

namespace Tests\Feature\UseCases\MeetingPack;

use App\Enums\MeetingPackStatus;
use App\Models\MeetingPack;
use App\Models\Payment;
use App\Models\User;
use App\UseCases\MeetingPack\ArchiveAction;
use App\UseCases\MeetingPack\DestroyAction;
use App\UseCases\MeetingPack\IndexAction;
use App\UseCases\MeetingPack\PublishAction;
use App\UseCases\MeetingPack\ShowAction;
use App\UseCases\MeetingPack\StoreAction;
use App\UseCases\MeetingPack\UnarchiveAction;
use App\UseCases\MeetingPack\UpdateAction;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 面談パック UseCase（Index / Show / Store / Update / Destroy / Publish / Archive / Unarchive）の検証。
 */
class MeetingPackActionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_一覧取得_actionで絞り込み・並び順・読込ができる(): void
    {
        // Arrange: 作成者・更新者と、絞り込み・並び順検証用の面談パックを作成
        $admin = User::factory()->create();

        $olderMatching = MeetingPack::factory()->create([
            'name' => 'スタンダード面談パック',
            'status' => MeetingPackStatus::Published,
            'sort_order' => 10,
            'created_at' => now()->subDay(),
            'created_by_user_id' => $admin->id,
            'updated_by_user_id' => $admin->id,
        ]);
        $newerMatching = MeetingPack::factory()->create([
            'name' => 'スタンダード面談パック',
            'status' => MeetingPackStatus::Published,
            'sort_order' => 10,
            'created_at' => now(),
            'created_by_user_id' => $admin->id,
            'updated_by_user_id' => $admin->id,
        ]);
        $higherOrderMatching = MeetingPack::factory()->create([
            'name' => 'スタンダード面談パック',
            'status' => MeetingPackStatus::Published,
            'sort_order' => 20,
            'created_by_user_id' => $admin->id,
            'updated_by_user_id' => $admin->id,
        ]);
        MeetingPack::factory()->create([
            'name' => 'スタンダード面談パック',
            'status' => MeetingPackStatus::Draft,
            'sort_order' => 1,
        ]);
        MeetingPack::factory()->create([
            'name' => 'プレミアム面談パック',
            'status' => MeetingPackStatus::Published,
            'sort_order' => 1,
        ]);

        // Act: キーワードと公開中ステータスで一覧取得Actionを実行
        $result = (new IndexAction)([
            'keyword' => 'スタンダード',
            'status' => MeetingPackStatus::Published->value,
        ]);

        // Assert: 並び順（sort_order昇順・作成日時降順）とリレーション読み込みを確認
        $ids = $result['plans']->getCollection()->pluck('id')->all();
        $this->assertSame([
            $newerMatching->id,
            $olderMatching->id,
            $higherOrderMatching->id,
        ], $ids);
        $this->assertTrue($result['plans']->first()->relationLoaded('createdBy'));
        $this->assertTrue($result['plans']->first()->relationLoaded('updatedBy'));
    }

    public function test_一覧取得_actionで不正なstatusが無視される(): void
    {
        // Arrange: 異なるステータスの面談パックを作成
        $draftPlan = MeetingPack::factory()->create(['status' => MeetingPackStatus::Draft]);
        $publishedPlan = MeetingPack::factory()->create(['status' => MeetingPackStatus::Published]);

        // Act: 不正なstatus値を指定して一覧取得Actionを実行
        $result = (new IndexAction)(['status' => 'invalid_status']);

        // Assert: 絞り込み条件が無視され対象パックが含まれること
        $ids = $result['plans']->getCollection()->pluck('id')->all();
        $this->assertContains($draftPlan->id, $ids);
        $this->assertContains($publishedPlan->id, $ids);
    }

    public function test_詳細取得_actionで対象と関連情報が取得できる(): void
    {
        // Arrange: 作成者・更新者と対象面談パックを作成
        $creator = User::factory()->create();
        $updater = User::factory()->create();
        $plan = MeetingPack::factory()->create([
            'created_by_user_id' => $creator->id,
            'updated_by_user_id' => $updater->id,
        ]);

        // Act: 詳細取得Actionを実行
        $result = (new ShowAction)($plan);

        // Assert: 対象パックと関連リレーションが読み込まれていること
        $this->assertTrue($result['plan']->is($plan));
        $this->assertTrue($result['plan']->relationLoaded('createdBy'));
        $this->assertTrue($result['plan']->relationLoaded('updatedBy'));

        if (class_exists(Payment::class) && method_exists($plan, 'payments')) {
            $this->assertTrue($result['plan']->relationLoaded('payments'));
        }
    }

    public function test_作成_actionで下書きとして入力データが正常に登録される(): void
    {
        // Arrange: 実行ユーザーと空文字・未指定を含む入力値を用意
        $actor = User::factory()->create();
        $attributes = [
            'name' => '新規面談パック',
            'description' => '',
            'meeting_count' => '3',
            'price' => '15000',
            'stripe_price_id' => '',
            'sort_order' => '',
        ];

        // Act: 作成Actionを実行
        $plan = (new StoreAction)($actor, $attributes);

        // Assert: 下書き・作成者/更新者ID・空文字のnull化・sort_order初期値0を確認
        $this->assertSame(MeetingPackStatus::Draft, $plan->status);
        $this->assertSame($actor->id, $plan->created_by_user_id);
        $this->assertSame($actor->id, $plan->updated_by_user_id);
        $this->assertNull($plan->description);
        $this->assertNull($plan->stripe_price_id);
        $this->assertSame(0, $plan->sort_order);
        $this->assertDatabaseHas('meeting_packs', [
            'id' => $plan->id,
            'name' => '新規面談パック',
            'meeting_count' => 3,
            'price' => 15000,
            'sort_order' => 0,
            'status' => MeetingPackStatus::Draft->value,
            'created_by_user_id' => $actor->id,
            'updated_by_user_id' => $actor->id,
        ]);
    }

    public function test_更新_actionで入力内容と更新者_i_dが正しく更新される(): void
    {
        // Arrange: 作成者・更新者と既存面談パックを作成
        $creator = User::factory()->create();
        $updater = User::factory()->create();
        $plan = MeetingPack::factory()->create([
            'name' => '更新前パック',
            'description' => '元の説明',
            'meeting_count' => 2,
            'price' => 10000,
            'stripe_price_id' => 'price_old',
            'sort_order' => 5,
            'status' => MeetingPackStatus::Draft,
            'created_by_user_id' => $creator->id,
            'updated_by_user_id' => $creator->id,
        ]);
        $attributes = [
            'name' => '更新後パック',
            'description' => '',
            'meeting_count' => '5',
            'price' => '25000',
            'stripe_price_id' => '',
            'sort_order' => '',
        ];

        // Act: 更新Actionを実行
        $updated = (new UpdateAction)($updater, $plan, $attributes);

        // Assert: 基本情報・更新者ID・空文字正規化・sort_orderフォールバックを確認
        $this->assertSame('更新後パック', $updated->name);
        $this->assertNull($updated->description);
        $this->assertSame(5, $updated->meeting_count);
        $this->assertSame(25000, $updated->price);
        $this->assertNull($updated->stripe_price_id);
        $this->assertSame(0, $updated->sort_order);
        $this->assertSame($creator->id, $updated->created_by_user_id);
        $this->assertSame($updater->id, $updated->updated_by_user_id);
    }

    public function test_更新_actionでステータスが維持される(): void
    {
        // Arrange: 公開中ステータスの面談パックを作成
        $actor = User::factory()->create();
        $plan = MeetingPack::factory()->create([
            'status' => MeetingPackStatus::Published,
            'updated_by_user_id' => $actor->id,
        ]);

        // Act: 更新Actionを実行
        $updated = (new UpdateAction)($actor, $plan, [
            'name' => '公開中パック更新',
            'meeting_count' => 4,
            'price' => 20000,
        ]);

        // Assert: ステータスがPublishedのまま維持されること
        $this->assertSame(MeetingPackStatus::Published, $updated->status);
    }

    public function test_削除_actionで非公開は削除され公開中は例外が発生する(): void
    {
        // Arrange: 下書き・アーカイブ・公開中の面談パックを作成
        $draftPlan = MeetingPack::factory()->create(['status' => MeetingPackStatus::Draft]);
        $archivedPlan = MeetingPack::factory()->create(['status' => MeetingPackStatus::Archived]);
        $publishedPlan = MeetingPack::factory()->create(['status' => MeetingPackStatus::Published]);

        // Act & Assert: 非公開（下書き・アーカイブ）は削除されること
        (new DestroyAction)($draftPlan);
        $this->assertDatabaseMissing('meeting_packs', ['id' => $draftPlan->id]);

        (new DestroyAction)($archivedPlan);
        $this->assertDatabaseMissing('meeting_packs', ['id' => $archivedPlan->id]);

        // Act & Assert: 公開中はDomainExceptionが発生し削除されないこと
        try {
            (new DestroyAction)($publishedPlan);
            $this->fail('DomainExceptionが発生する想定でした。');
        } catch (DomainException) {
            $this->assertDatabaseHas('meeting_packs', ['id' => $publishedPlan->id]);
        }
    }

    public function test_公開_actionで下書き→公開中と不正遷移で例外が発生する(): void
    {
        // Arrange: 下書きとアーカイブの面談パックを作成
        $actor = User::factory()->create();
        $draftPlan = MeetingPack::factory()->create(['status' => MeetingPackStatus::Draft]);
        $archivedPlan = MeetingPack::factory()->create(['status' => MeetingPackStatus::Archived]);

        // Act: 下書きから公開中へ遷移
        $publishedPlan = (new PublishAction)($actor, $draftPlan);

        // Assert: ステータスがPublishedになり更新者IDが記録されること
        $this->assertSame(MeetingPackStatus::Published, $publishedPlan->status);
        $this->assertSame($actor->id, $publishedPlan->updated_by_user_id);

        // Act & Assert: 下書き以外からの遷移はDomainExceptionが発生すること
        $this->expectException(DomainException::class);
        (new PublishAction)($actor, $archivedPlan);
    }

    public function test_アーカイブ_actionで公開中→アーカイブで例外が発生する(): void
    {
        // Arrange: 公開中と下書きの面談パックを作成
        $actor = User::factory()->create();
        $publishedPlan = MeetingPack::factory()->create(['status' => MeetingPackStatus::Published]);
        $draftPlan = MeetingPack::factory()->create(['status' => MeetingPackStatus::Draft]);

        // Act: 公開中からアーカイブへ遷移
        $archivedPlan = (new ArchiveAction)($actor, $publishedPlan);

        // Assert: ステータスがArchivedになり更新者IDが記録されること
        $this->assertSame(MeetingPackStatus::Archived, $archivedPlan->status);
        $this->assertSame($actor->id, $archivedPlan->updated_by_user_id);

        // Act & Assert: 公開中以外からの遷移はDomainExceptionが発生すること
        $this->expectException(DomainException::class);
        (new ArchiveAction)($actor, $draftPlan);
    }

    public function test_下書き戻し_actionでアーカイブ→下書きで例外が発生する(): void
    {
        // Arrange: アーカイブと公開中の面談パックを作成
        $actor = User::factory()->create();
        $archivedPlan = MeetingPack::factory()->create(['status' => MeetingPackStatus::Archived]);
        $publishedPlan = MeetingPack::factory()->create(['status' => MeetingPackStatus::Published]);

        // Act: アーカイブから下書きへ戻す
        $draftPlan = (new UnarchiveAction)($actor, $archivedPlan);

        // Assert: ステータスがDraftになり更新者IDが記録されること
        $this->assertSame(MeetingPackStatus::Draft, $draftPlan->status);
        $this->assertSame($actor->id, $draftPlan->updated_by_user_id);

        // Act & Assert: アーカイブ以外からの遷移はDomainExceptionが発生すること
        $this->expectException(DomainException::class);
        (new UnarchiveAction)($actor, $publishedPlan);
    }
}
