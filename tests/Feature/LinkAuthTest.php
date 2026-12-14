<?php

namespace Tests\Feature;

use App\Models\Click;
use App\Models\Link;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LinkAuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_cannot_list_links(): void
    {
        $response = $this->getJson('/api/links');

        $response->assertStatus(401);
    }

    public function test_authenticated_users_only_see_their_own_links(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        Link::create(['slug' => 'abc123', 'original_url' => 'https://example.com', 'user_id' => $user->id]);
        Link::create(['slug' => 'xyz789', 'original_url' => 'https://example.org', 'user_id' => $otherUser->id]);

        $response = $this->actingAs($user, 'sanctum')->getJson('/api/links');

        $response->assertStatus(200);
        $response->assertJsonCount(1);
        $response->assertJsonFragment(['slug' => 'abc123']);
    }

    public function test_link_created_with_a_token_belongs_to_that_user(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('api')->plainTextToken; // real bearer token, actingAs() would hide the bug

        $this->withToken($token)->postJson('/api/links', ['url' => 'https://example.com', 'slug' => 'mine123'])->assertStatus(201);

        $this->assertDatabaseHas('links', ['slug' => 'mine123', 'user_id' => $user->id]);
        $this->withToken($token)->getJson('/api/links')->assertJsonFragment(['slug' => 'mine123']);
    }

    public function test_guests_cannot_delete_links(): void
    {
        $owner = User::factory()->create();
        $link = Link::create(['slug' => 'abc123', 'original_url' => 'https://example.com', 'user_id' => $owner->id]);

        $response = $this->deleteJson("/api/links/{$link->slug}");

        $response->assertStatus(401);
        $this->assertDatabaseHas('links', ['slug' => 'abc123']);
    }

    public function test_owners_can_delete_their_own_links(): void
    {
        $user = User::factory()->create();
        $link = Link::create(['slug' => 'abc123', 'original_url' => 'https://example.com', 'user_id' => $user->id]);

        $response = $this->actingAs($user, 'sanctum')->deleteJson("/api/links/{$link->slug}");

        $response->assertStatus(200);
        $this->assertDatabaseMissing('links', ['slug' => 'abc123']);
    }

    public function test_users_cannot_delete_links_they_do_not_own(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $link = Link::create(['slug' => 'abc123', 'original_url' => 'https://example.com', 'user_id' => $owner->id]);

        $response = $this->actingAs($otherUser, 'sanctum')->deleteJson("/api/links/{$link->slug}");

        $response->assertStatus(403);
        $this->assertDatabaseHas('links', ['slug' => 'abc123']);
    }

    public function test_owners_can_change_where_a_link_points(): void
    {
        $user = User::factory()->create();
        Link::create(['slug' => 'abc123', 'original_url' => 'https://example.com', 'user_id' => $user->id]);

        $this->actingAs($user, 'sanctum')->patchJson('/api/links/abc123', ['url' => 'https://example.org'])->assertStatus(200);

        $this->get('/abc123')->assertRedirect('https://example.org');
    }

    public function test_users_cannot_change_links_they_do_not_own(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        Link::create(['slug' => 'abc123', 'original_url' => 'https://example.com', 'user_id' => $owner->id]);

        $this->actingAs($otherUser, 'sanctum')->patchJson('/api/links/abc123', ['url' => 'https://evil.example'])->assertStatus(403);

        $this->assertDatabaseHas('links', ['slug' => 'abc123', 'original_url' => 'https://example.com']);
    }

    public function test_redirect_by_slug_works_without_auth(): void
    {
        $link = Link::create(['slug' => 'abc123', 'original_url' => 'https://example.com']);

        $response = $this->get("/{$link->slug}");

        $response->assertStatus(302);
        $response->assertRedirect('https://example.com');
        $this->assertDatabaseCount('clicks', 1);
    }

    public function test_redirect_truncates_ipv6_addresses(): void
    {
        Link::create(['slug' => 'abc123', 'original_url' => 'https://example.com']);

        $this->withServerVariables(['REMOTE_ADDR' => '2001:db8::1'])->get('/abc123'); // short form, '::' stands for 5 zero groups
        $this->withServerVariables(['REMOTE_ADDR' => '2001:db8:1:2:3:4:5:6'])->get('/abc123');

        $this->assertDatabaseHas('clicks', ['ip' => '2001:db8::']);
        $this->assertDatabaseHas('clicks', ['ip' => '2001:db8:1:2::']);
    }

    public function test_links_only_accept_http_urls_and_ascii_slugs(): void
    {
        $this->postJson('/api/links', ['url' => 'file:///etc/passwd'])->assertStatus(422);
        $this->postJson('/api/links', ['url' => 'https://example.com', 'slug' => 'čevapi'])->assertStatus(422);
    }

    public function test_redirect_cuts_long_referers_to_the_column_size(): void
    {
        Link::create(['slug' => 'abc123', 'original_url' => 'https://example.com']);

        $this->get('/abc123', ['Referer' => 'https://example.com/'.str_repeat('a', 300)])->assertStatus(302);

        $this->assertSame(255, mb_strlen(Click::first()->referer));
    }
}
