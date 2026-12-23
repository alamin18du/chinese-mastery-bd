<?php

namespace Tests\Feature;

use App\Admin\Resources;
use App\Models\User;
use App\Models\Word;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdminTest extends TestCase
{
    public function test_admin_area_needs_role_and_two_step_sign_in(): void
    {
        $this->getJson('/api/v1/admin/overview')->assertUnauthorized();
        $this->actingAs(User::factory()->create())->getJson('/api/v1/admin/overview')->assertForbidden();
        $this->actingAs($this->staff('admin', false))->getJson('/api/v1/admin/overview')->assertForbidden()->assertJsonPath('code', 'two_factor_setup_required');
        $this->actingAs($this->staff('admin'))->getJson('/api/v1/admin/overview')->assertOk();
    }

    public function test_every_module_lists_and_opens(): void
    {
        $this->actingAs($this->staff('super_admin'));
        $this->getJson('/api/v1/admin/schema')->assertOk()->assertJsonCount(count(Resources::all()), 'resources')->assertSee('"options":{"0":"free"', false);
        foreach (array_keys(Resources::all()) as $key) {
            $id = $this->getJson("/api/v1/admin/records/$key")->assertOk()->json('data.0.id');
            $this->getJson("/api/v1/admin/records/$key/options")->assertOk();
            if ($id) {
                $data = $this->getJson("/api/v1/admin/records/$key/$id")->assertOk()->json('data');
                // Saving exactly what was read must be accepted and must not change anything.
                $this->putJson("/api/v1/admin/records/$key/$id", $data)->assertOk();
                $this->assertEquals($data, $this->getJson("/api/v1/admin/records/$key/$id")->json('data'), $key);
            }
        }
        foreach (['reports', 'users', 'roles', 'payments', 'subscriptions', 'settings', 'logs', 'imports'] as $p) {
            $this->getJson("/api/v1/admin/$p")->assertOk();
        }
    }

    private function word(): array
    {
        return [
            'code' => 'V-T1', 'curriculum_id' => DB::table('curricula')->value('id'), 'level_id' => DB::table('levels')->where('number', 1)->value('id'), 'sequence' => 5000, 'simplified' => '孟加拉国', 'traditional' => '孟加拉國',
            'pinyin' => 'Mèngjiālāguó', 'parts_of_speech' => ['noun'], 'access_rank' => 0, 'verification_status' => 'supplementary', 'text' => ['meaning' => ['bn' => 'বাংলাদেশ', 'en' => 'Bangladesh']],
            'nested' => ['examples' => [['zh' => '我来自孟加拉国。', 'pinyin' => 'Wǒ láizì Mèngjiālāguó.', 'bn' => 'আমি বাংলাদেশ থেকে এসেছি।', 'en' => 'I am from Bangladesh.']]],
        ];
    }

    public function test_content_goes_from_draft_to_published_with_the_right_people(): void
    {
        $editor = $this->staff('content_editor');
        $id = $this->actingAs($editor)->postJson('/api/v1/admin/records/words', $this->word())->assertCreated()->json('id');
        $this->postJson('/api/v1/admin/records/words', ['text' => ['meaning' => ['bn' => 'x']]] + $this->word())->assertJsonValidationErrors(['code', 'text.meaning.en']);
        $this->getJson("/api/v1/words/$id")->assertNotFound();
        $step = fn ($to) => $this->postJson('/api/v1/admin/records/words/transition', ['ids' => [$id], 'to' => $to]);
        $step('published')->assertUnprocessable();
        $step('review')->assertOk();
        $step('approved')->assertForbidden();
        $admin = $this->staff('admin');
        $this->actingAs($admin);
        $step('approved')->assertOk();
        $step('published')->assertOk();
        $this->assertSame($admin->id, Word::find($id)->human_verified_by);
        $this->getJson("/api/v1/words/$id")->assertOk()->assertJsonPath('data.sentences.0.text.en', 'I am from Bangladesh.')->assertJsonPath('data.provenance.reviewed', true);

        // An editor's later change must be reviewed again.
        $data = ['pinyin' => 'Mèngjiālā guó'] + $this->word();
        $this->actingAs($editor)->putJson("/api/v1/admin/records/words/$id", $data)->assertOk();
        $w = Word::find($id);
        $this->assertSame(['review', null, 2], [$w->status, $w->human_verified_at, $w->version]);
        $this->postJson("/api/v1/admin/records/words/$id/restore/1")->assertOk();
        $this->assertSame('Mèngjiālāguó', Word::find($id)->pinyin);
        $this->assertDatabaseHas('content_reviews', ['reviewable_id' => $id, 'reviewable_type' => 'word', 'to_status' => 'approved', 'reviewer_id' => $admin->id]);
    }

    public function test_new_article_is_split_into_tappable_words(): void
    {
        $this->actingAs($this->staff('super_admin'));
        $id = $this->postJson('/api/v1/admin/records/articles', [
            'slug' => 'new-story', 'level_id' => DB::table('levels')->where('number', 1)->value('id'), 'type' => 'story', 'title_zh' => '你好', 'access_rank' => 0, 'verification_status' => 'ai_draft', 'text' => ['title' => ['en' => 'Hello']],
            'nested' => ['sentences' => [['zh' => '我是大学生。', 'pinyin' => 'Wǒ shì dàxuéshēng.', 'bn' => 'আমি বিশ্ববিদ্যালয়ের শিক্ষার্থী।', 'en' => 'I am a student.']]],
        ])->assertCreated()->json('id');
        $tokens = json_decode(DB::table('reading_sentences')->where('reading_article_id', $id)->value('tokens'), true);
        $this->assertSame(['我', '是', '大学生', '。'], array_column($tokens, 't'));
        $this->assertNull($tokens[3]['w']);
    }

    public function test_bad_questions_are_refused(): void
    {
        $this->actingAs($this->staff('content_editor'));
        $q = ['code' => 'Q-T', 'level_id' => DB::table('levels')->value('id'), 'skill' => 'vocabulary', 'type' => 'choice', 'options' => [['zh' => 'a'], ['zh' => 'b']], 'answer' => 2, 'access_rank' => 0, 'verification_status' => 'ai_draft'];
        $this->postJson('/api/v1/admin/records/questions', $q)->assertJsonValidationErrors('answer');
        $this->postJson('/api/v1/admin/records/questions', ['answer' => 1] + $q)->assertCreated();
    }

    public function test_import_preview_commit_and_rollback(): void
    {
        Storage::fake('local');
        $this->actingAs($this->staff('content_editor'));
        $csv = "level,simplified,pinyin,part_of_speech,meaning_bn,meaning_en,example_zh,example_pinyin,example_bn,example_en\n"
            ."1,孟加拉国,Mèngjiālāguó,noun,বাংলাদেশ,Bangladesh,我来自孟加拉国。,Wǒ láizì Mèngjiālāguó.,আমি বাংলাদেশ থেকে এসেছি।,I am from Bangladesh.\n"
            ."1,爱,ài,verb,ভালোবাসা (নতুন),to love,,,,\n1,,x,noun,ক,k,,,,\n1,孟加拉国,Mèngjiālāguó,noun,বাংলাদেশ,Bangladesh,,,,\n9,玖,jiǔ,noun,ক,k,,,,\n";
        $r = $this->post('/api/v1/admin/imports', ['type' => 'words', 'file' => UploadedFile::fake()->createWithContent('w.csv', $csv)], ['Accept' => 'application/json'])->assertCreated();
        $r->assertJson(['total' => 5, 'duplicates' => 1, 'errors' => 2]);
        $this->assertSame([4, 5], array_keys($r->json('problems')));
        $this->assertDatabaseMissing('words', ['simplified' => '孟加拉国']);
        $id = $r->json('id');
        $this->postJson("/api/v1/admin/imports/$id/commit", ['duplicates' => 'update'])->assertJson(['created' => 2, 'updated' => 1]);
        $this->postJson("/api/v1/admin/imports/$id/commit", ['duplicates' => 'update'])->assertStatus(409);
        $love = Word::where('code', 'V-0001')->first();
        $this->assertSame('ভালোবাসা (নতুন)', $love->meanings()['bn']);
        $this->assertGreaterThan(0, $love->sentences()->count(), 'an import must not drop existing examples');
        $this->assertSame('draft', Word::where('simplified', '孟加拉国')->value('status'));
        $this->postJson("/api/v1/admin/imports/$id/rollback")->assertOk();
        $this->assertDatabaseMissing('words', ['simplified' => '孟加拉国']);
        $this->assertSame('ভালোবাসা', Word::where('code', 'V-0001')->first()->meanings()['bn']);
    }

    public function test_exports_can_be_imported_again(): void
    {
        $this->actingAs($this->staff('content_editor'));
        foreach (['words' => 'xlsx', 'grammar' => 'csv', 'articles' => 'xlsx', 'sentences' => 'csv', 'questions' => 'csv'] as $type => $format) {
            $path = $this->get("/api/v1/admin/export/$type?format=$format")->assertOk()->baseResponse->getFile()->getPathname();
            $file = new UploadedFile($path, "x.$format", null, null, true);
            $r = $this->post('/api/v1/admin/imports', compact('type', 'file'), ['Accept' => 'application/json'])->assertCreated();
            $this->assertSame($r->json('total'), $r->json('duplicates'), $type);
            if ($type !== 'questions') {
                $this->assertSame(0, $r->json('errors'), $type.json_encode($r->json('problems'), JSON_UNESCAPED_UNICODE));
            }
        }
    }

    public function test_only_a_super_admin_hands_out_roles(): void
    {
        $u = User::factory()->create();
        $this->actingAs($this->staff('admin'))->patchJson("/api/v1/admin/users/$u->id", ['roles' => ['admin']])->assertForbidden();
        $this->patchJson("/api/v1/admin/users/$u->id", ['status' => 'suspended'])->assertOk();
        $boss = $this->staff('super_admin');
        $this->actingAs($boss)->patchJson("/api/v1/admin/users/$u->id", ['roles' => ['content_editor']])->assertOk();
        $this->patchJson("/api/v1/admin/users/$boss->id", ['roles' => []])->assertUnprocessable();
        $this->actingAs($this->staff('content_editor'))->getJson('/api/v1/admin/payments')->assertForbidden();
        $this->getJson('/api/v1/admin/records/coupons')->assertForbidden();
    }

    public function test_prices_can_be_changed_without_code(): void
    {
        $this->actingAs($this->staff('admin'));
        $id = DB::table('plans')->where('code', 'basic')->value('id');
        $data = $this->getJson("/api/v1/admin/records/plans/$id")->json('data');
        foreach ($data['nested']['prices'] as &$p) {
            $p['amount'] = $p['currency'] === 'BDT' && $p['interval'] === 'monthly' ? 149 : $p['amount'];
        }
        $this->putJson("/api/v1/admin/records/plans/$id", $data)->assertOk();
        $prices = collect($this->getJson('/api/v1/plans')->json('data.1.prices'));
        $this->assertSame(14900, $prices->where('currency', 'BDT')->firstWhere('interval', 'monthly')['amount']);
    }
}
