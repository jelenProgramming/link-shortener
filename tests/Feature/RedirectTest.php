<?php

namespace Tests\Feature;

use App\Models\Click;
use App\Models\Link;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RedirectTest extends TestCase
{
    use RefreshDatabase;

    public function test_redirect_works_without_auth_and_records_a_click(): void
    {
        $link = Link::create(['slug' => 'abc123', 'original_url' => 'https://example.com/long/path']);

        $response = $this->withHeaders(['Referer' => 'https://twitter.com', 'User-Agent' => 'TestBrowser/1.0'])->get('/abc123');

        $response->assertStatus(302);
        $response->assertRedirect('https://example.com/long/path');
        $this->assertDatabaseHas('clicks', [
            'link_id' => $link->id,
            'referer' => 'https://twitter.com',
            'user_agent' => 'TestBrowser/1.0',
        ]);
    }

    public function test_every_visit_is_a_new_click(): void
    {
        Link::create(['slug' => 'abc123', 'original_url' => 'https://example.com']);

        $this->get('/abc123');
        $this->get('/abc123');
        $this->get('/abc123');

        $this->assertDatabaseCount('clicks', 3);
        $this->getJson('/api/links/abc123')->assertJsonPath('stats.total', 3);
    }

    public function test_unknown_slug_is_404_and_records_nothing(): void
    {
        $this->get('/nope')->assertStatus(404);

        $this->assertDatabaseCount('clicks', 0);
    }

    public function test_ipv4_is_stored_without_the_last_octet(): void
    {
        Link::create(['slug' => 'abc123', 'original_url' => 'https://example.com']);

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.42'])->get('/abc123');

        $this->assertSame('203.0.113.0', Click::first()->ip);
    }

    public function test_ipv6_keeps_only_the_network_part(): void
    {
        Link::create(['slug' => 'abc123', 'original_url' => 'https://example.com']);

        $this->withServerVariables(['REMOTE_ADDR' => '2001:db8:1:2:3:4:5:6'])->get('/abc123');
        $this->withServerVariables(['REMOTE_ADDR' => '2001:db8:1:2::7'])->get('/abc123'); // the short :: form too

        $this->assertSame(['2001:db8:1:2::', '2001:db8:1:2::'], Click::pluck('ip')->all());
    }
}
