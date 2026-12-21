<?php

namespace App\Services\Central;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The branding Central publishes, read from its public site settings
 * (`GET {central}/api/v1/site-settings`, no login), for the panel to show ({@see PanelBranding}).
 *
 * Only while the panel is connected to Central ({@see CentralAddress}). Central is the one place a
 * reseller sets their name, logo and colour. Every value is checked before it is
 * used — a logo must be an http(s) URL, a colour a hex code — and anything
 * missing or unusable falls back to the panel's own (config/branding.php).
 * A Central that cannot be reached never breaks the panel: an answer is kept for an hour, a failure is
 * remembered for five minutes, and Central's last answer stands in for up to a week, so a white label
 * does not disappear with every short outage.
 *
 * A change in Central reaches the panel sooner than the hour: Central sends the version of the
 * branding that applies to this server (`X-Central-Branding-Version`) with the calls it already
 * makes, and {@see refreshIfChanged()} fetches again when it differs from the one stored here.
 * Central answers site-settings with the branding of the server calling it: it finds the server
 * by the caller's IP and returns its owner's white label, or Central's own branding.
 */
class CentralBranding
{
    private const CACHE_KEY = 'central.branding';

    /** Central's last answer, for when it can't be reached. */
    private const LAST_KEY = 'central.branding.last';

    // Fixed, not settings: a cache time from .env could keep a white label for good.
    private const KEEP_SECONDS = 3600;

    private const RETRY_SECONDS = 300;

    private const LAST_SECONDS = 604800;

    /** At most one refresh a minute, however many Central calls carry a new version. */
    private const REFRESH_LOCK = 'central.branding.refresh';

    public function __construct(private CentralAddress $address) {}

    /**
     * Central's values, mapped to the panel's branding keys, or null when there
     * is no Central or it did not answer.
     *
     * @return array<string, mixed>|null
     */
    public function fetch(): ?array
    {
        $url = $this->address->url();

        if ($url === '') {
            return null;
        }

        $cached = Cache::get(self::CACHE_KEY);

        if (is_array($cached)) {
            return $cached['branding'];
        }

        $branding = $this->ask($url);

        if ($branding === null) {
            $branding = Cache::get(self::LAST_KEY);
            Cache::put(self::CACHE_KEY, ['branding' => $branding], self::RETRY_SECONDS);

            return $branding;
        }

        $this->store(['branding' => $branding]);

        return $branding;
    }

    /**
     * What Central answered last, without asking it.
     *
     * @return array<string, mixed>|null
     */
    public function known(): ?array
    {
        $cached = $this->address->url() === '' ? null : Cache::get(self::CACHE_KEY);

        return is_array($cached) ? $cached['branding'] : null;
    }

    public function forget(): void
    {
        Cache::forget(self::CACHE_KEY);
        Cache::forget(self::LAST_KEY);
    }

    /** @param  array{branding: array<string, mixed>, version?: string}  $answer */
    private function store(array $answer): void
    {
        Cache::put(self::CACHE_KEY, $answer, self::KEEP_SECONDS);
        Cache::put(self::LAST_KEY, $answer['branding'], self::LAST_SECONDS);
    }

    /**
     * Fetch again when Central's version differs from the stored one; true when it did.
     *
     * Compared for equality, never order: no clock is trusted. A failed fetch keeps the branding
     * the panel has, and the lock lets the next Central call after a minute try again.
     */
    public function refreshIfChanged(string $version): bool
    {
        $url = $this->address->url();
        $cached = Cache::get(self::CACHE_KEY);

        if ($url === '' || (is_array($cached) && ($cached['version'] ?? null) === $version)) {
            return false;
        }

        if (! Cache::add(self::REFRESH_LOCK, true, 60)) {
            return false;
        }

        $branding = $this->ask($url);

        if ($branding === null) {
            return false;
        }

        $this->store(['branding' => $branding, 'version' => $version]);

        return true;
    }

    /** @return array<string, mixed>|null */
    private function ask(string $url): ?array
    {
        try {
            $response = Http::acceptJson()->timeout(5)->connectTimeout(3)->get($url.'/api/v1/site-settings');
        } catch (Throwable $e) {
            Log::warning('central branding unreachable', ['detail' => $e->getMessage()]);

            return null;
        }

        // A Laravel resource: the settings sit under `data`.
        $settings = $response->successful() ? $response->json('data') : null;

        if (! is_array($settings)) {
            return null;
        }

        return array_filter([
            'name' => $this->text($settings['name'] ?? null, 80),
            'tag_line' => $this->text($settings['tag_line'] ?? null, 200),
            'logo' => $this->link($settings['logo_url'] ?? null),
            'icon' => $this->link($settings['icon_url'] ?? null),
            'logo_dark' => $this->link($settings['logo_dark_url'] ?? null),
            'icon_dark' => $this->link($settings['icon_dark_url'] ?? null),
            'favicon' => $this->link($settings['favicon_url'] ?? null),
            'primary_color' => $this->colour($settings['color_code'] ?? null),
            'links' => array_filter([
                'privacy_policy' => $this->link($settings['privacy_policy_link'] ?? null),
                'terms' => $this->link($settings['terms_link'] ?? null),
                'refund_policy' => $this->link($settings['refund_policy_link'] ?? null),
                'gdpr' => $this->link($settings['gdpr_link'] ?? null),
            ]) ?: null,
            'display_message' => $this->text($settings['display_message'] ?? null, 500),
        ], fn ($value) => $value !== null);
    }

    private function text(mixed $value, int $max): ?string
    {
        return is_string($value) && trim($value) !== '' ? mb_substr(trim($value), 0, $max) : null;
    }

    /** http(s) only: a `javascript:` logo would otherwise reach an <img> or <a>. */
    private function link(mixed $value): ?string
    {
        return is_string($value) && preg_match('#\Ahttps?://[^\s"\'<>]+\z#i', $value) === 1 && strlen($value) <= 2048 ? $value : null;
    }

    /** Central stores it without the `#` (`35b87a`); the panel sends `#35b87a`. */
    private function colour(mixed $value): ?string
    {
        if (! is_string($value) || preg_match('/\A#?([0-9a-f]{3}|[0-9a-f]{6})\z/i', trim($value), $m) !== 1) {
            return null;
        }

        return '#'.strtolower($m[1]);
    }
}
