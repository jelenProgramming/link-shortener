<?php

namespace Tests\Feature;

use App\Models\Link;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PruneClicksTest extends TestCase
{
    use RefreshDatabase;

    public function test_prune_deletes_only_clicks_older_than_the_window(): void
    {
        $link = Link::create(['slug' => 'abc123', 'original_url' => 'https://example.com']);
        $old = $link->clicks()->create(['referer' => 'old']);
        $old->created_at = now()->subDays(100);
        $old->save();
        $link->clicks()->create(['referer' => 'new']);

        $this->artisan('clicks:prune', ['--days' => 90])->assertSuccessful();

        $this->assertDatabaseMissing('clicks', ['referer' => 'old']);
        $this->assertDatabaseHas('clicks', ['referer' => 'new']);
    }
}
