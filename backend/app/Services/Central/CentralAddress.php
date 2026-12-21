<?php

namespace App\Services\Central;

use App\Services\Server\CentralTokenManager;

/**
 * Central's address for this panel, or an empty string while there is no Central to talk to.
 *
 * Fixed in config/central.php. `CENTRAL_URL` can name another one for our test systems, but only on
 * Central's own domain, where nobody else gets a certificate: an address anyone could choose would let
 * them answer as Central, with a name and logo of their own.
 */
class CentralAddress
{
    public function __construct(private CentralTokenManager $tokens) {}

    public function url(): string
    {
        if (! $this->tokens->connected()) {
            return '';
        }

        $override = (string) config('central.override');

        if ($override === '') {
            return (string) config('central.url');
        }

        return $this->onOurDomain($override) ? $override : '';
    }

    private function onOurDomain(string $url): bool
    {
        $domain = preg_quote((string) config('central.domain'), '~');

        return preg_match("~\Ahttps://(?:[a-z0-9-]+\.)*{$domain}(?::\d{1,5})?\z~i", $url) === 1;
    }
}
