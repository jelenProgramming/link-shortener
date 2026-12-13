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
            'referer' => $this->truncate_referer($request->headers->get('referer')),
            'user_agent' => $request->userAgent(),
        ]);

        return redirect()->away($link->original_url, 302);
    }

    private function truncate_referer(?string $referer): ?string
    {
        return $referer === null ? null : mb_substr($referer, 0, 255); // varchar(255), postgres rejects longer and the redirect 500s
    }

    /**
     * Zero out the host portion of the IP so we keep enough for coarse
     * geo/analytics without storing a precise, identifying address.
     */
    private function truncateIp(?string $ip): ?string
    {
        if (! $ip) {
            return null;
        }

        if (str_contains($ip, '.')) {
            $parts = explode('.', $ip);
            $parts[3] = '0';

            return implode('.', $parts);
        }

        if (str_contains($ip, ':')) {
            $bytes = inet_pton($ip); // always 16 bytes, even for short forms like 2001:db8::1 where '::' hides the zero groups
            if ($bytes === false) {
                return null;
            }

            return inet_ntop(substr($bytes, 0, 8).str_repeat("\0", 8)); // keep the first 64 bits (the network), zero the device part
        }

        return $ip;
    }
}
