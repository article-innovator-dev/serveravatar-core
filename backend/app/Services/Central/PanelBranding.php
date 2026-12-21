<?php

namespace App\Services\Central;

/**
 * The branding this panel shows: Central's where it has a usable value, the panel's own
 * (config/branding.php) for the rest.
 *
 * The one place to ask for the name or a colour, also for what the panel writes outside its own
 * interface: a white label must not stop halfway.
 */
class PanelBranding
{
    public function __construct(private CentralBranding $central) {}

    /**
     * Dark mode: Central's own dark logo / icon when it sends one; otherwise its light one stands in,
     * rather than pairing a reseller's light logo with ours in dark mode. Neither set: the panel's own pair.
     *
     * @return array<string, mixed>
     */
    public function all(): array
    {
        return $this->merge($this->central->fetch());
    }

    /** Whether Central's answer is there, so {@see knownName()} is not only the panel's own name. */
    public function known(): bool
    {
        return $this->central->known() !== null;
    }

    /**
     * The name without asking Central, for Central's own calls: those must never wait for it.
     */
    public function knownName(): string
    {
        return $this->merge($this->central->known())['name'];
    }

    public function name(): string
    {
        return $this->all()['name'];
    }

    public function primaryColor(): string
    {
        return (string) $this->all()['primary_color'];
    }

    /**
     * @param  array<string, mixed>|null  $fromCentral
     * @return array<string, mixed>
     */
    private function merge(?array $fromCentral): array
    {
        $branding = config('branding');

        foreach (['name', 'logo', 'icon', 'favicon', 'primary_color'] as $key) {
            if (isset($fromCentral[$key])) {
                $branding[$key] = $fromCentral[$key];
            }
        }

        foreach (['logo', 'icon'] as $key) {
            $dark = $fromCentral[$key.'_dark'] ?? $fromCentral[$key] ?? null;

            if ($dark !== null) {
                $branding[$key.'_dark'] = $dark;
            }
        }

        return [
            ...$branding,
            'tag_line' => $fromCentral['tag_line'] ?? null,
            'links' => $fromCentral['links'] ?? null,
            'display_message' => $fromCentral['display_message'] ?? null,
            'source' => $fromCentral === null ? 'panel' : 'central',
        ];
    }
}
