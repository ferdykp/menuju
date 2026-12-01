<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Workspace;
use App\Models\MomentBook;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use Carbon\Carbon;

class MomentBookWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_anniversary_settings_create_a_yearly_edition_and_publication_can_be_revoked(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-01 09:00:00', 'Asia/Jakarta'));
        [$user, $workspace] = $this->workspace();
        $workspace->update(['partner_one_name' => 'Ayu', 'partner_two_name' => 'Bima']);
        $this->actingAs($user);

        $this->putJson("/api/workspaces/{$workspace->id}/moment-books/settings", [
            'relationship_started_on' => '2023-12-02',
            'reminder_enabled' => true,
            'reminder_days' => 7,
        ])->assertOk();

        $this->getJson("/api/workspaces/{$workspace->id}/moment-books")
            ->assertOk()
            ->assertJsonPath('anniversary.date', '2026-12-02')
            ->assertJsonPath('anniversary.days_until', 1)
            ->assertJsonPath('anniversary.edition_number', 3);

        $this->getJson("/api/workspaces/{$workspace->id}/home")
            ->assertOk()
            ->assertJsonPath('anniversary_reminder.date', '2026-12-02')
            ->assertJsonPath('anniversary_reminder.edition_number', 3);

        $book = $this->postJson("/api/workspaces/{$workspace->id}/moment-books")
            ->assertCreated()
            ->assertJsonPath('book.edition_number', 3)
            ->assertJsonPath('book.subtitle', 'Ayu & Bima · Tahun ke-3')
            ->json('book');

        $this->postJson("/api/workspaces/{$workspace->id}/moment-books")->assertConflict();
        $page = $this->postJson("/api/workspaces/{$workspace->id}/moment-books/{$book['id']}/pages", [
            'title' => 'Liburan pertama',
            'moment_date' => '2024-01-15',
            'story' => 'Kami tersesat lalu menemukan kedai kecil.',
            'layout' => 'photo-left',
        ])->assertCreated()->json('page');

        $this->getJson("/api/public/moment-books/{$book['slug']}")->assertNotFound();
        MomentBook::findOrFail($book['id'])->update(['title' => '', 'subtitle' => 'Ayu & Bima']);
        $this->postJson("/api/workspaces/{$workspace->id}/moment-books/{$book['id']}/publish", ['published' => true])->assertUnprocessable();
        $this->patchJson("/api/workspaces/{$workspace->id}/moment-books/{$book['id']}", [
            'title' => 'Buku Perjalanan Kita', 'subtitle' => 'Ayu & Bima · Tahun ke-3',
        ])->assertOk();
        $this->postJson("/api/workspaces/{$workspace->id}/moment-books/{$book['id']}/publish", ['published' => true])->assertOk();
        $this->getJson("/api/public/moment-books/{$book['slug']}")
            ->assertOk()
            ->assertJsonPath('book.title', 'Buku Perjalanan Kita')
            ->assertJsonPath('book.pages.0.title', 'Liburan pertama')
            ->assertJsonMissingPath('book.cover_image_path')
            ->assertJsonMissingPath('book.pages.0.image_path');

        $outsider = $this->user('Rani');
        $this->actingAs($outsider)->getJson("/api/workspaces/{$workspace->id}/moment-books")->assertForbidden();
        $this->actingAs($user);
        $this->postJson("/api/workspaces/{$workspace->id}/moment-books/{$book['id']}/publish", ['published' => false])->assertOk();
        $this->getJson("/api/public/moment-books/{$book['slug']}")->assertNotFound();

        $otherWorkspace = $this->workspaceFor($outsider, 'Rani & Danu');
        $this->patchJson("/api/workspaces/{$otherWorkspace->id}/moment-books/{$book['id']}", ['title' => 'Tidak berhak'])->assertForbidden();
        $this->assertDatabaseHas('moment_book_pages', ['id' => $page['id'], 'moment_book_id' => $book['id']]);
    }

    public function test_leap_day_anniversary_is_clamped_to_february_in_non_leap_years(): void
    {
        Carbon::setTestNow(Carbon::parse('2025-02-27 09:00:00', 'Asia/Jakarta'));
        [$user, $workspace] = $this->workspace();
        $workspace->update([
            'relationship_started_on' => '2020-02-29',
            'anniversary_reminder_enabled' => true,
            'anniversary_reminder_days' => 7,
        ]);
        $this->actingAs($user);

        $this->getJson("/api/workspaces/{$workspace->id}/moment-books")
            ->assertOk()
            ->assertJsonPath('anniversary.date', '2025-02-28')
            ->assertJsonPath('anniversary.days_until', 1)
            ->assertJsonPath('anniversary.edition_number', 5);

        $this->getJson("/api/workspaces/{$workspace->id}/home")
            ->assertOk()
            ->assertJsonPath('anniversary_reminder.date', '2025-02-28')
            ->assertJsonPath('anniversary_reminder.days_until', 1);
    }

    public function test_book_images_are_private_until_publication_and_are_hidden_again_after_revoke(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-01 09:00:00', 'Asia/Jakarta'));
        Storage::fake('local');
        [$user, $workspace] = $this->workspace();
        $workspace->update(['relationship_started_on' => '2023-12-02']);
        $this->actingAs($user);

        $book = $this->postJson("/api/workspaces/{$workspace->id}/moment-books")->assertCreated()->json('book');
        $cover = $this->postJson("/api/workspaces/{$workspace->id}/moment-books/{$book['id']}/cover", [
            'image' => UploadedFile::fake()->image('cover.jpg', 1200, 800),
        ])->assertOk()->json('book');
        $page = $this->postJson("/api/workspaces/{$workspace->id}/moment-books/{$book['id']}/pages", [
            'title' => 'Hari yang indah', 'layout' => 'photo-full',
        ])->assertCreated()->json('page');
        $image = $this->postJson("/api/workspaces/{$workspace->id}/moment-books/{$book['id']}/pages/{$page['id']}/image", [
            'image' => UploadedFile::fake()->image('moment.jpg', 1200, 800),
        ])->assertOk()->json('page');

        $this->get($cover['cover_image_url'])->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->get($image['image_url'])->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->app['auth']->logout();
        $this->get($cover['cover_image_url'])->assertNotFound();
        $this->get($image['image_url'])->assertNotFound();

        $this->actingAs($user);
        $this->postJson("/api/workspaces/{$workspace->id}/moment-books/{$book['id']}/publish", ['published' => true])->assertOk();
        $publicBook = $this->getJson("/api/public/moment-books/{$book['slug']}")->assertOk()->json('book');
        $this->assertStringStartsWith('/api/public/moment-books/'.$book['slug'].'/cover', $publicBook['cover_image_url']);
        $this->get($publicBook['cover_image_url'])->assertOk()->assertHeader('content-type', 'image/jpeg');
        $this->get($publicBook['pages'][0]['image_url'])->assertOk()->assertHeader('content-type', 'image/jpeg');

        $this->postJson("/api/workspaces/{$workspace->id}/moment-books/{$book['id']}/publish", ['published' => false])->assertOk();
        $this->getJson("/api/public/moment-books/{$book['slug']}")->assertNotFound();
        $this->app['auth']->logout();
        $this->get($publicBook['cover_image_url'])->assertNotFound();
        $this->get($publicBook['pages'][0]['image_url'])->assertNotFound();
    }

    private function workspace(): array
    {
        $user = $this->user('Ayu');
        return [$user, $this->workspaceFor($user, 'Ayu & Bima')];
    }

    private function workspaceFor(User $user, string $name): Workspace
    {
        $workspace = $user->ownedWorkspaces()->create(['name' => $name]);
        $workspace->members()->attach($user->id, ['role' => 'owner', 'status' => 'active']);
        return $workspace;
    }

    private function user(string $name): User
    {
        return User::create([
            'name' => $name,
            'email' => uniqid(strtolower($name)).'@example.test',
            'password' => 'Wedding2027',
        ]);
    }
}
