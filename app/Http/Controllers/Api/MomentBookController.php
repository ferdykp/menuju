<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\MomentBook;
use App\Models\MomentBookPage;
use App\Models\Workspace;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class MomentBookController extends Controller
{
    public function index(Request $request, Workspace $workspace)
    {
        $this->authorize('view', $workspace);

        return response()->json([
            'relationship_started_on' => $workspace->relationship_started_on?->toDateString(),
            'reminder_enabled' => $workspace->anniversary_reminder_enabled,
            'reminder_days' => $workspace->anniversary_reminder_days,
            'anniversary' => $this->anniversaryFor($workspace),
            'books' => $workspace->momentBooks()->with('pages')->orderByDesc('edition_number')->get()->map(fn(MomentBook $book) => $this->bookPayload($book)),
        ]);
    }

    public function saveSettings(Request $request, Workspace $workspace)
    {
        $this->authorize('view', $workspace);
        $data = $request->validate([
            'relationship_started_on' => ['required', 'date', 'before_or_equal:today'],
            'reminder_enabled' => ['required', 'boolean'],
            'reminder_days' => ['required', 'integer', Rule::in([0, 1, 3, 7, 14])],
        ]);
        $workspace->update([
            'relationship_started_on' => $data['relationship_started_on'],
            'anniversary_reminder_enabled' => $data['reminder_enabled'],
            'anniversary_reminder_days' => $data['reminder_days'],
        ]);

        return response()->json(['message' => 'Pengaturan anniversary tersimpan.']);
    }

    public function store(Request $request, Workspace $workspace)
    {
        $this->authorize('view', $workspace);
        abort_unless($workspace->relationship_started_on, 422, 'Atur tanggal jadian sebelum membuat buku perjalanan.');

        $start = $workspace->relationship_started_on->copy()->startOfDay();
        $today = now($workspace->timezone)->startOfDay();
        abort_if($start->greaterThan($today), 422, 'Tanggal jadian belum tiba.');
        $anniversaryThisYear = $today->copy()->setDate(
            $today->year,
            $start->month,
            min($start->day, $today->copy()->setDate($today->year, $start->month, 1)->endOfMonth()->day),
        )->startOfDay();
        $editionNumber = ($anniversaryThisYear->lt($today) ? $today->year + 1 : $today->year) - $start->year;
        $editionNumber = max(1, $editionNumber);
        if ($workspace->momentBooks()->where('edition_number', $editionNumber)->exists()) {
            return response()->json(['message' => 'Edisi tahun ini sudah ada.'], 409);
        }

        $names = collect([$workspace->partner_one_name, $workspace->partner_two_name])->filter()->implode(' & ');
        $book = $workspace->momentBooks()->create([
            'created_by' => $request->user()->id,
            'edition_number' => $editionNumber,
            'slug' => Str::lower(Str::random(14)),
            'title' => 'Buku Perjalanan Kita',
            'subtitle' => $names ? "{$names} · Tahun ke-{$editionNumber}" : "Tahun ke-{$editionNumber}",
            'theme_key' => 'celebration',
        ]);

        return response()->json(['book' => $this->bookPayload($book->load('pages'))], 201);
    }

    public function update(Request $request, Workspace $workspace, MomentBook $book)
    {
        $this->authorize('view', $workspace);
        abort_unless($book->workspace_id === $workspace->id, 404);
        $data = $request->validate([
            'title' => ['sometimes', 'required', 'string', 'max:120'],
            'subtitle' => ['sometimes', 'nullable', 'string', 'max:180'],
            'dedication' => ['sometimes', 'nullable', 'string', 'max:1200'],
            'theme_key' => ['sometimes', Rule::in(['celebration', 'garden', 'sunset'])],
        ]);
        $book->update($data);

        return response()->json(['book' => $this->bookPayload($book->fresh()->load('pages'))]);
    }

    public function storePage(Request $request, Workspace $workspace, MomentBook $book)
    {
        $this->authorize('view', $workspace);
        abort_unless($book->workspace_id === $workspace->id, 404);
        abort_if($book->pages()->count() >= 20, 422, 'Buku maksimal berisi 20 momen.');
        $data = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'moment_date' => ['nullable', 'date'],
            'story' => ['nullable', 'string', 'max:1200'],
            'layout' => ['required', Rule::in(['photo-left', 'photo-right', 'photo-full', 'note'])],
        ]);
        $data['sort_order'] = ((int) $book->pages()->max('sort_order')) + 1;
        $page = $book->pages()->create($data);

        return response()->json(['page' => $this->pagePayload($book, $page)], 201);
    }

    public function updatePage(Request $request, Workspace $workspace, MomentBook $book, MomentBookPage $page)
    {
        $this->authorize('view', $workspace);
        abort_unless($book->workspace_id === $workspace->id && $page->moment_book_id === $book->id, 404);
        $data = $request->validate([
            'title' => ['sometimes', 'required', 'string', 'max:120'],
            'moment_date' => ['sometimes', 'nullable', 'date'],
            'story' => ['sometimes', 'nullable', 'string', 'max:1200'],
            'layout' => ['sometimes', Rule::in(['photo-left', 'photo-right', 'photo-full', 'note'])],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:20'],
        ]);
        $page->update($data);

        return response()->json(['page' => $this->pagePayload($book, $page->fresh())]);
    }

    public function deletePage(Request $request, Workspace $workspace, MomentBook $book, MomentBookPage $page)
    {
        $this->authorize('view', $workspace);
        abort_unless($book->workspace_id === $workspace->id && $page->moment_book_id === $book->id, 404);
        if ($page->image_path) Storage::disk('local')->delete($page->image_path);
        $page->delete();
        $book->pages()->orderBy('sort_order')->get()->each(fn($row, $index) => $row->update(['sort_order' => $index]));

        return response()->json(['message' => 'Momen dihapus.']);
    }

    public function uploadCover(Request $request, Workspace $workspace, MomentBook $book)
    {
        $this->authorize('view', $workspace);
        abort_unless($book->workspace_id === $workspace->id, 404);
        $data = $request->validate(['image' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:8192', 'dimensions:min_width=480,min_height=320,max_width=8000,max_height=10000']]);
        $oldPath = $book->cover_image_path;
        $book->update(['cover_image_path' => $data['image']->store("moment-books/{$workspace->id}", 'local')]);
        if ($oldPath) Storage::disk('local')->delete($oldPath);

        return response()->json(['book' => $this->bookPayload($book->fresh()->load('pages'))]);
    }

    public function uploadPageImage(Request $request, Workspace $workspace, MomentBook $book, MomentBookPage $page)
    {
        $this->authorize('view', $workspace);
        abort_unless($book->workspace_id === $workspace->id && $page->moment_book_id === $book->id, 404);
        $data = $request->validate(['image' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:8192', 'dimensions:min_width=480,min_height=320,max_width=8000,max_height=10000']]);
        $oldPath = $page->image_path;
        $page->update(['image_path' => $data['image']->store("moment-books/{$workspace->id}/pages", 'local')]);
        if ($oldPath) Storage::disk('local')->delete($oldPath);

        return response()->json(['page' => $this->pagePayload($book, $page->fresh())]);
    }

    public function publish(Request $request, Workspace $workspace, MomentBook $book)
    {
        $this->authorize('view', $workspace);
        abort_unless($book->workspace_id === $workspace->id, 404);
        $data = $request->validate(['published' => ['required', 'boolean']]);
        if ($request->boolean('published')) {
            abort_if(blank($book->title), 422, 'Lengkapi judul buku sebelum membagikan.');
            abort_if($book->pages()->count() === 0, 422, 'Tambahkan setidaknya satu momen sebelum membagikan.');
        }
        $book->update(['published_at' => $request->boolean('published') ? ($book->published_at ?? now()) : null]);

        return response()->json(['book' => $this->bookPayload($book->fresh()->load('pages'))]);
    }

    public function serveImage(Request $request, MomentBook $book, ?MomentBookPage $page = null)
    {
        if (! $book->published_at) {
            abort_unless($request->user(), 404);
            $this->authorize('view', $book->workspace);
        }
        abort_unless(! $page || $page->moment_book_id === $book->id, 404);
        $path = $page?->image_path ?? $book->cover_image_path;
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, basename($path), [
            'Cache-Control' => $book->published_at ? 'public, max-age=3600' : 'private, no-store',
        ]);
    }

    public function publicShow(MomentBook $book)
    {
        abort_unless($book->published_at, 404);
        return response()->json(['book' => $this->bookPayload($book->load('pages'))]);
    }

    private function bookPayload(MomentBook $book): array
    {
        return [
            'id' => $book->id,
            'edition_number' => $book->edition_number,
            'slug' => $book->slug,
            'title' => $book->title,
            'subtitle' => $book->subtitle,
            'dedication' => $book->dedication,
            'theme_key' => $book->theme_key,
            'published_at' => $book->published_at?->toIso8601String(),
            'updated_at' => $book->updated_at?->timestamp,
            'share_url' => $book->published_at ? url('/b/' . $book->slug) : null,
            'cover_image_url' => $book->cover_image_path ? '/api/public/moment-books/' . $book->slug . '/cover' : null,
            'pages' => $book->pages->map(fn(MomentBookPage $page) => $this->pagePayload($book, $page)),
        ];
    }

    private function anniversaryFor(Workspace $workspace): ?array
    {
        if (! $workspace->relationship_started_on) return null;
        $start = $workspace->relationship_started_on;
        $today = now($workspace->timezone)->startOfDay();
        $dateForYear = fn(int $year) => $today->copy()->setDate(
            $year,
            $start->month,
            min($start->day, $today->copy()->setDate($year, $start->month, 1)->endOfMonth()->day),
        )->startOfDay();
        $date = $dateForYear($today->year);
        if ($date->lt($today)) $date = $dateForYear($today->year + 1);

        return [
            'date' => $date->toDateString(),
            'days_until' => (int) $today->diffInDays($date, false),
            'edition_number' => max(1, $date->year - $start->year),
        ];
    }

    private function pagePayload(MomentBook $book, MomentBookPage $page): array
    {
        return [
            'id' => $page->id,
            'title' => $page->title,
            'moment_date' => $page->moment_date?->toDateString(),
            'story' => $page->story,
            'layout' => $page->layout,
            'sort_order' => $page->sort_order,
            'image_url' => $page->image_path ? '/api/public/moment-books/' . $book->slug . '/pages/' . $page->id . '/image?v=' . $page->updated_at?->timestamp : null,
        ];
    }
}
