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
        $links = $request->user()->links()
            ->withCount('clicks')
            ->latest()
            ->get()
            ->map(fn (Link $link) => $this->present($link));

        return response()->json($links);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'url' => $this->url_rules(),
            'slug' => ['nullable', 'alpha_dash:ascii', 'min:3', 'max:40', 'unique:links,slug'], // redirect route only matches ascii slugs
        ]);

        $link = Link::create([
            'slug' => $data['slug'] ?? $this->uniqueSlug(),
            'original_url' => $data['url'],
            'user_id' => $request->user('sanctum')?->id, // route is outside auth:sanctum, so plain user() never sees the bearer token
        ]);

        $link->loadCount('clicks');

        return response()->json($this->present($link), 201);
    }

    public function show(string $slug)
    {
        $link = Link::where('slug', $slug)->withCount('clicks')->firstOrFail();

        return response()->json([
            'link' => $this->present($link),
            'stats' => [
                'total' => $link->clicks_count,
                'by_day' => $this->clicks_by_day($link),
                'top_referers' => $this->top_referers($link),
                'recent' => $this->recent_clicks($link),
            ],
        ]);
    }

    public function update(Request $request, string $slug)
    {
        $link = Link::where('slug', $slug)->withCount('clicks')->firstOrFail();

        Gate::forUser($request->user())->authorize('update', $link);

        $data = $request->validate(['url' => $this->url_rules()]);
        $link->update(['original_url' => $data['url']]); // slug and clicks stay, printed links keep working

        return response()->json($this->present($link));
    }

    public function destroy(Request $request, string $slug)
    {
        $link = Link::where('slug', $slug)->firstOrFail();

        Gate::forUser($request->user())->authorize('delete', $link);

        $link->delete();

        return response()->json(['deleted' => true]);
    }

    private function url_rules(): array
    {
        return ['required', 'url:http,https', 'max:2048']; // default url rule also passes file:, data:, ms-settings: ...
    }

    private function clicks_by_day(Link $link)
    {
        // sqlite locally, postgres in production, they truncate a timestamp to a day differently
        $day = DB::connection()->getDriverName() === 'pgsql' ? 'created_at::date' : 'date(created_at)';

        return $link->clicks()
            ->select(DB::raw("{$day} as day"), DB::raw('count(*) as count'))
            ->where('created_at', '>=', now()->subDays(30))
            ->groupBy('day')
            ->orderBy('day')
            ->get()
            ->map(fn ($row) => ['day' => (string) $row->day, 'count' => (int) $row->count]);
    }

    private function top_referers(Link $link)
    {
        return $link->clicks()
            ->select('referer', DB::raw('count(*) as count'))
            ->groupBy('referer')
            ->orderByDesc('count')
            ->limit(5)
            ->get()
            ->map(fn ($row) => ['referer' => $this->referer_label($row->referer), 'count' => (int) $row->count]);
    }

    private function recent_clicks(Link $link)
    {
        return $link->clicks()
            ->latest()
            ->limit(10)
            ->get(['referer', 'created_at'])
            ->map(fn ($click) => ['referer' => $this->referer_label($click->referer), 'at' => $click->created_at->toIso8601String()]);
    }

    private function referer_label(?string $referer): string
    {
        return $referer ?: 'Direct / unknown';
    }

    private function present(Link $link): array
    {
        return [
            'slug' => $link->slug,
            'original_url' => $link->original_url,
            'short_url' => url($link->slug),
            'clicks' => $link->clicks_count ?? 0,
            'created_at' => $link->created_at->toIso8601String(),
        ];
    }

    private function uniqueSlug(): string
    {
        do {
            $slug = Str::lower(Str::random(6));
        } while (Link::where('slug', $slug)->exists());

        return $slug;
    }
}
