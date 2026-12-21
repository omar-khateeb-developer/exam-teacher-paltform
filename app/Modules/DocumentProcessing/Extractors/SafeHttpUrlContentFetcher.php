<?php

namespace App\Modules\DocumentProcessing\Extractors;

use App\Modules\DocumentProcessing\Contracts\UrlContentFetcherInterface;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class SafeHttpUrlContentFetcher implements UrlContentFetcherInterface
{
    public function fetch(string $url): string
    {
        $this->assertSafeExternalUrl($url);

        $response = Http::timeout(10)
            ->withoutRedirecting()
            ->withHeaders(['Accept' => 'text/html,text/plain;q=0.9'])
            ->get($url);

        if (! $response->successful()) {
            throw new RuntimeException("Failed to fetch URL (HTTP {$response->status()}).");
        }

        return $response->body();
    }

    public function assertSafeExternalUrl(string $url): void
    {
        if (! filter_var($url, FILTER_VALIDATE_URL)) {
            throw new RuntimeException('Invalid URL format.');
        }

        $parts = parse_url($url);
        $scheme = strtolower($parts['scheme'] ?? '');
        $host = $parts['host'] ?? '';

        if (! in_array($scheme, ['http', 'https'], true) || $host === '') {
            throw new RuntimeException('Only HTTP/HTTPS URLs are permitted.');
        }

        $ips = gethostbynamel($host) ?: [];
        if ($ips === []) {
            throw new RuntimeException('Unable to resolve URL host.');
        }

        foreach ($ips as $ip) {
            if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                throw new RuntimeException('Access to private or reserved network addresses is blocked.');
            }
        }
    }
}
