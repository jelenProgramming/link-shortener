<?php

namespace App\Http\Controllers;

use App\Models\Link;
use Illuminate\Http\Request;

class RedirectController extends Controller
{
    public function __invoke(Request $request, string $slug)
    {
        $link = Link::where('slug', $slug)->first();
        if (! $link) {
            return response()->json(['error' => 'Short link not found'], 404);
        }

        $link->clicks()->create([
            'ip' => $this->truncateIp($request->ip()),
            'referer' => $request->headers->get('referer'),
            'user_agent' => $request->userAgent(),
        ]);

        return redirect()->away($link->original_url, 302); // 302 not 301, otherwise the browser caches it and we miss the next clicks
    }

    // I don't want to store exact visitor IPs, the network part is enough for rough analytics
    private function truncateIp(?string $ip): ?string
    {
        if (! $ip) {
            return null;
        }

        $bytes = inet_pton($ip);
        if ($bytes === false) {
            return null;
        }

        $keep = 8; // ipv6: keep the first 64 bits (the network), zero the device part
        if (strlen($bytes) === 4) {
            $keep = 3; // ipv4: zero the last octet, 1.2.3.4 -> 1.2.3.0
        }

        $bytes = substr($bytes, 0, $keep).str_repeat("\0", strlen($bytes) - $keep);

        return inet_ntop($bytes);
    }
}
