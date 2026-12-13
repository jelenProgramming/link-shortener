<?php

namespace Tests\Feature;

use App\Models\Link;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LinkTest extends TestCase
{
    use RefreshDatabase;

    // region create
    public function test_a_logged_in_user_can_create_a_link(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('test')->plainTextToken;

        // a real token, not actingAs(): actingAs() switches the default guard to sanctum, so a plain $request->user() would pass here too
        $response = $this->withToken($token)->postJson('/api/links', ['url' => 'https://example.com']);

        $response->assertStatus(201);
        $response->assertJsonPath('original_url', 'https://example.com');
        $response->assertJsonPath('clicks', 0);
        $this->assertSame(6, strlen($response->json('slug'))); // random slug when none is given
        $this->assertDatabaseHas('links', ['original_url' => 'https://example.com', 'user_id' => $user->id]);
        $this->withToken($token)->getJson('/api/links')->assertJsonCount(1); // and it shows up in "your links"
    }

    public function test_a_link_can_have_a_custom_slug(): void
    {
        $response = $this->postJson('/api/links', ['url' => 'https://example.com', 'slug' => 'my-link']);

        $response->assertStatus(201);
        $response->assertJsonPath('slug', 'my-link');
        $response->assertJsonPath('short_url', url('my-link'));
    }

    public function test_a_guest_can_create_a_link_without_an_owner(): void
    {
        $response = $this->postJson('/api/links', ['url' => 'https://example.com', 'slug' => 'guest']);

        $response->assertStatus(201);
        $this->assertDatabaseHas('links', ['slug' => 'guest', 'user_id' => null]);
    }

    public function test_create_rejects_bad_input(): void
    {
        Link::create(['slug' => 'taken', 'original_url' => 'https://example.com']);

        $this->postJson('/api/links', ['url' => 'not a url'])->assertStatus(422)->assertJsonValidationErrors('url');
        $this->postJson('/api/links', ['url' => 'https://example.com', 'slug' => 'taken'])->assertStatus(422)->assertJsonValidationErrors('slug');
        $this->postJson('/api/links', ['url' => 'https://example.com', 'slug' => 'no spaces'])->assertStatus(422)->assertJsonValidationErrors('slug');
    }
    // endregion

    // region list
    public function test_guests_cannot_list_links(): void
    {
        $this->getJson('/api/links')->assertStatus(401);
    }

    public function test_users_only_see_their_own_links(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        Link::create(['slug' => 'mine', 'original_url' => 'https://example.com', 'user_id' => $user->id]);
        Link::create(['slug' => 'theirs', 'original_url' => 'https://example.org', 'user_id' => $otherUser->id]);

        $response = $this->actingAs($user, 'sanctum')->getJson('/api/links');

        $response->assertStatus(200);
        $response->assertJsonCount(1);
        $response->assertJsonPath('0.slug', 'mine');
    }
    // endregion

    // region stats
    public function test_stats_show_clicks_by_day_referrers_and_recent_visits(): void
    {
        $link = Link::create(['slug' => 'abc123', 'original_url' => 'https://example.com']);
        $link->clicks()->create(['referer' => 'https://news.ycombinator.com']);
        $link->clicks()->create(['referer' => 'https://news.ycombinator.com']);
        $link->clicks()->create(['referer' => null]);

        $response = $this->getJson('/api/links/abc123');

        $response->assertStatus(200);
        $response->assertJsonPath('stats.total', 3);
        $response->assertJsonPath('stats.by_day.0.day', now()->toDateString());
        $response->assertJsonPath('stats.by_day.0.count', 3);
        $response->assertJsonPath('stats.top_referers.0', ['referer' => 'https://news.ycombinator.com', 'count' => 2]);
        $response->assertJsonPath('stats.top_referers.1', ['referer' => 'Direct / unknown', 'count' => 1]);
        $response->assertJsonCount(3, 'stats.recent');
    }

    public function test_stats_for_a_missing_slug_is_404(): void
    {
        $this->getJson('/api/links/nope')->assertStatus(404);
    }
    // endregion

    // region delete
    public function test_guests_cannot_delete_links(): void
    {
        $owner = User::factory()->create();
        Link::create(['slug' => 'abc123', 'original_url' => 'https://example.com', 'user_id' => $owner->id]);

        $this->deleteJson('/api/links/abc123')->assertStatus(401);

        $this->assertDatabaseHas('links', ['slug' => 'abc123']);
    }

    public function test_owners_can_delete_their_own_links(): void
    {
        $user = User::factory()->create();
        $link = Link::create(['slug' => 'abc123', 'original_url' => 'https://example.com', 'user_id' => $user->id]);
        $link->clicks()->create(['referer' => null]);

        $this->actingAs($user, 'sanctum')->deleteJson('/api/links/abc123')->assertStatus(200);

        $this->assertDatabaseMissing('links', ['slug' => 'abc123']);
        $this->assertDatabaseCount('clicks', 0); // clicks are deleted together with the link
    }

    public function test_users_cannot_delete_links_they_do_not_own(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        Link::create(['slug' => 'abc123', 'original_url' => 'https://example.com', 'user_id' => $owner->id]);

        $this->actingAs($otherUser, 'sanctum')->deleteJson('/api/links/abc123')->assertStatus(403);

        $this->assertDatabaseHas('links', ['slug' => 'abc123']);
    }

    public function test_nobody_can_delete_a_link_made_by_a_guest(): void
    {
        $user = User::factory()->create();
        Link::create(['slug' => 'abc123', 'original_url' => 'https://example.com']);

        $this->actingAs($user, 'sanctum')->deleteJson('/api/links/abc123')->assertStatus(403);
    }
    // endregion
}
