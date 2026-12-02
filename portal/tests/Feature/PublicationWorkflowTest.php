<?php

namespace Tests\Feature;

use App\Models\Publication;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

final class PublicationWorkflowTest extends TestCase
{
    use DatabaseTransactions;

    private User $operator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeSecond();
        $this->operator = new User(['name' => 'Operator uji alur', 'email' => bin2hex(random_bytes(8)).'@example.test', 'password' => bin2hex(random_bytes(24))]);
        $this->operator->is_operator = true;
        $this->operator->saveOrFail();
        $this->actingAs($this->operator, 'web');
    }

    private function createAnnouncement(string $status): Publication
    {
        $this->post(route('admin.publikasi.store'), [
            'type' => 'announcement', 'status' => $status, 'title' => 'Jadwal layanan', 'body' => 'Pukul 09.00 WITA.',
        ])->assertRedirectToRoute('admin.publikasi.index')->assertSessionHasNoErrors();

        return $this->operator->publications()->latest('id')->firstOrFail();
    }

    private function assertInDatabaseAndList(int $id, array $expected): void
    {
        $this->assertDatabaseHas('publications', ['id' => $id] + $expected);
        $list = $this->get(route('admin.publikasi.index', ['type' => 'announcement', 'status' => $expected['status']]))
            ->assertOk()->assertSeeText($expected['title'])->assertSee(route('admin.publikasi.edit', $id))->viewData('daftar');
        $row = $list->getCollection()->find($id);
        self::assertNotNull($row);
        foreach ($expected as $column => $value) {
            self::assertSame($value, $row->getRawOriginal($column), $column);
        }
    }

    public function test_announcement_workflow_keeps_the_same_row_until_the_operator_confirms_delete(): void
    {
        $draft = $this->createAnnouncement('draft');
        $expected = ['title' => 'Jadwal layanan', 'body' => 'Pukul 09.00 WITA.', 'slug' => 'jadwal-layanan',
            'type' => 'announcement', 'author_id' => $this->operator->id, 'status' => 'draft', 'published_at' => null];
        $this->assertInDatabaseAndList($draft->id, $expected);

        $other = $this->createAnnouncement('published');
        $this->assertInDatabaseAndList($other->id, array_replace($expected, ['slug' => 'jadwal-layanan-2', 'status' => 'published', 'published_at' => now()->toDateTimeString()]));
        $this->assertInDatabaseAndList($draft->id, $expected);

        $this->travel(1)->minute();
        $this->patch(route('admin.publikasi.publish', $draft->id))->assertRedirectToRoute('admin.publikasi.edit', $draft->id);
        $expected['status'] = 'published';
        $expected['published_at'] = now()->toDateTimeString();
        $this->assertInDatabaseAndList($draft->id, $expected);

        $this->travel(1)->minute();
        $edits = ['title' => 'Jadwal layanan terbaru', 'body' => 'Pukul 10.00 WITA.'];
        $this->patch(route('admin.publikasi.update', $draft->id), $edits)->assertRedirectToRoute('admin.publikasi.edit', $draft->id);
        $expected = array_replace($expected, $edits);
        $this->assertInDatabaseAndList($draft->id, $expected);

        $this->patch(route('admin.publikasi.unpublish', $draft->id))->assertRedirectToRoute('admin.publikasi.edit', $draft->id);
        $expected['status'] = 'draft';
        $expected['published_at'] = null;
        $this->assertInDatabaseAndList($draft->id, $expected);

        $confirm = route('admin.publikasi.confirm-delete', $draft->id);
        $destroy = route('admin.publikasi.destroy', $draft->id);
        $before = $draft->fresh()->getRawOriginal();
        $this->get($confirm)->assertOk()->assertViewIs('admin.publications.delete')->assertSeeText($edits['title'])
            ->assertSee($destroy)->assertSeeText('Batal')->assertSee(route('admin.publikasi.index'));
        $this->assertInDatabaseAndList($draft->id, $expected); // Batal: GET daftar, bukan DELETE.
        self::assertSame($before, $draft->fresh()->getRawOriginal());

        $this->get($confirm)->assertOk();
        $this->post($destroy, ['_method' => 'DELETE', 'id' => $other->id])->assertRedirectToRoute('admin.publikasi.index')->assertSessionHas('success');
        $this->assertDatabaseMissing('publications', ['id' => $draft->id]);
        $this->get(route('admin.publikasi.index'))->assertOk()->assertDontSeeText($edits['title'])->assertDontSee(route('admin.publikasi.edit', $draft->id))
            ->assertSeeText($other->title)->assertSee(route('admin.publikasi.edit', $other->id));
        $this->get($confirm)->assertNotFound();
        $this->get(route('admin.publikasi.edit', $draft->id))->assertNotFound();
        $this->delete($destroy)->assertNotFound();
        self::assertSame($other->getRawOriginal(), $other->fresh()->getRawOriginal());
        self::assertSame(1, $this->operator->publications()->count());
    }

    public function test_only_delete_can_remove_a_published_item_not_get_or_plain_post(): void
    {
        $item = $this->createAnnouncement('published');
        $url = route('admin.publikasi.destroy', $item->id);
        $this->get(route('admin.publikasi.confirm-delete', $item->id))->assertOk();
        $this->get($url)->assertStatus(405);
        $this->post($url)->assertStatus(405);
        self::assertSame($item->getRawOriginal(), $item->fresh()->getRawOriginal());
        $this->delete($url)->assertRedirectToRoute('admin.publikasi.index')->assertSessionHas('success');
        $this->assertDatabaseMissing('publications', ['id' => $item->id]);
        $this->assertDatabaseHas('users', ['id' => $this->operator->id]);
    }

    public function test_database_failure_rolls_back_delete_and_does_not_report_success(): void
    {
        $item = $this->createAnnouncement('draft');
        $confirm = route('admin.publikasi.confirm-delete', $item->id);
        $this->get($confirm)->assertOk();
        // Paksa kesalahan FK setelah DELETE, tanpa mengubah skema atau data di luar transaksi tes.
        Event::listen('eloquent.deleted: '.Publication::class, static function (Publication $deleted): void {
            DB::table('publications')->insert(array_replace($deleted->getRawOriginal(), ['author_id' => 0]));
        });
        $this->delete(route('admin.publikasi.destroy', $item->id))->assertRedirect($confirm)->assertSessionHas('error')->assertSessionMissing('success');
        self::assertSame($item->getRawOriginal(), $item->fresh()->getRawOriginal());
        $this->get(route('admin.publikasi.index'))->assertOk()->assertSeeText($item->title)->assertSee(route('admin.publikasi.edit', $item->id));
    }
}