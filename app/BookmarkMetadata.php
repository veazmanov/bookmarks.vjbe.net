<?php

namespace App;

use DOMDocument;
use Illuminate\Support\Facades\Http;
use Throwable;

class BookmarkMetadata
{
    public function description(string $url): ?string
    {
        $parts = parse_url($url);
        $host = strtolower($parts['host'] ?? '');
        $port = match (strtolower($parts['scheme'] ?? '')) {
            'https' => 443,
            'http' => 80,
            default => null,
        };

        if (! $port || ($parts['port'] ?? $port) !== $port || isset($parts['user'])
            || ! extension_loaded('curl') || ! filter_var($url, FILTER_VALIDATE_URL)
            || ! preg_match('/^[a-z0-9.-]+$/D', $host)) {
            return null;
        }

        // Pin the checked IPv4 address and never follow a redirect to an unchecked host.
        $ip = gethostbyname($host);
        if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_GLOBAL_RANGE)) {
            return null;
        }

        try {
            $response = Http::withoutRedirecting()->connectTimeout(2)->timeout(4)
                ->withOptions([
                    'proxy' => '',
                    'force_ip_resolve' => 'v4',
                    'curl' => [
                        CURLOPT_RESOLVE => ["$host:$port:$ip"],
                    ],
                    'progress' => static function ($total, $received): void {
                        if ($received > 524288) {
                            throw new \LengthException;
                        }
                    },
                ])->get($url);

            if (! $response->successful() || ! trim($response->body())) {
                return null;
            }

            $doc = new DOMDocument;
            $doc->loadHTML('<?xml encoding="UTF-8">'.$response->body(), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
            $values = [];
            foreach ($doc->getElementsByTagName('meta') as $meta) {
                $key = strtolower($meta->getAttribute('property') ?: $meta->getAttribute('name'));
                $content = trim($meta->getAttribute('content'));
                if ($content !== '') {
                    $values[$key] = $content;
                }
            }

            $description = $values['og:description'] ?? $values['description'] ?? $values['og:title']
                ?? trim($doc->getElementsByTagName('title')->item(0)?->textContent ?? '');

            return $description === '' ? null : mb_substr($description, 0, 255);
        } catch (Throwable) {
            return null;
        }
    }
}
