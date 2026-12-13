<?php

namespace App\Http\Controllers;

use App\Models\Link;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class LinkController extends Controller
{
    public function index(Request $request)
    {
        $result = [];
        $links = $request->user()->links()->withCount('clicks')->latest()->get();

        foreach ($links as $link) {
            $result[] = $this->linkToArray($link);
        }

        return response()->json($result);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'url' => ['required', 'url', 'max:2048'],
            'slug' => ['nullable', 'alpha_dash', 'min:3', 'max:40', 'unique:links,slug'],
        ]);

        // this route is outside auth:sanctum, so a plain $request->user() asks the session guard
        // and is always null. asking sanctum directly reads the bearer token
        $link = Link::create([
            'slug' => $data['slug'] ?? $this->randomSlug(), // custom slug is optional
            'original_url' => $data['url'],
            'user_id' => $request->user('sanctum')?->id, // null when logged out, anyone can shorten a link
        ]);
        $link->clicks_count = 0; // brand new link, no need to ask the db

        return response()->json($this->linkToArray($link), 201);
    }

    public function show(Link $link)
    {
        $link->loadCount('clicks');

        return response()->json([
            'link' => $this->linkToArray($link),
            'stats' => [
                'total' => $link->clicks_count,
                'by_day' => $this->clicksByDay($link),
                'top_referers' => $this->topReferers($link),
                'recent' => $this->recentClicks($link),
            ],
        ]);
    }

    public function destroy(Link $link)
    {
        Gate::authorize('delete', $link); // LinkPolicy, 403 if it's not your link

        $link->delete(); // clicks go with it (cascadeOnDelete in the migration)

        return response()->json(['deleted' => true]);
    }

    // region helpers
    private function linkToArray(Link $link): array
    {
        return [
            'slug' => $link->slug,
            'original_url' => $link->original_url,
            'short_url' => url($link->slug), // the redirect lives on the api host, not on the frontend
            'clicks' => $link->clicks_count ?? 0,
            'created_at' => $link->created_at->toIso8601String(),
        ];
    }

    private function randomSlug(): string
    {
        do {
            $slug = Str::lower(Str::random(6));
        } while (Link::where('slug', $slug)->exists()); // collisions are rare, but just roll again

        return $slug;
    }

    private function clicksByDay(Link $link): array
    {
        $result = [];

        // sqlite locally, postgres in production, they write "date part of a timestamp" differently
        $day = 'date(created_at)';
        if (DB::connection()->getDriverName() === 'pgsql') {
            $day = 'created_at::date';
        }

        $rows = $link->clicks()
            ->selectRaw("{$day} as day, count(*) as count")
            ->where('created_at', '>=', now()->subDays(30)) // uses the created_at index
            ->groupBy('day')
            ->orderBy('day')
            ->get();

        foreach ($rows as $row) {
            $result[] = ['day' => (string) $row->day, 'count' => (int) $row->count]; // days with 0 clicks are missing, the frontend fills them
        }

        return $result;
    }

    private function topReferers(Link $link): array
    {
        $result = [];
        $rows = $link->clicks()
            ->selectRaw('referer, count(*) as count')
            ->groupBy('referer')
            ->orderByDesc('count')
            ->limit(5)
            ->get();

        foreach ($rows as $row) {
            $result[] = ['referer' => $row->referer ?: 'Direct / unknown', 'count' => (int) $row->count];
        }

        return $result;
    }

    private function recentClicks(Link $link): array
    {
        $result = [];
        $clicks = $link->clicks()->latest()->limit(10)->get();

        foreach ($clicks as $click) {
            $result[] = ['referer' => $click->referer ?: 'Direct / unknown', 'at' => $click->created_at->toIso8601String()];
        }

        return $result;
    }
    // endregion
}
