<?php

namespace App\Services\Applications\Types;

/**
 * The Reseller Panel: a hosting panel under the owner's own brand and domain, for their customers.
 *
 * Central's type: it creates one for an account that has the add-on, with that account's licence
 * key. No clone, staging or migration (the base type's defaults): a copy would run under the same
 * licence and act on the same customers' servers.
 */
class ResellerPanelSiteType extends AbstractSiteType
{
    public const NAME = 'reseller_panel';

    public function name(): string
    {
        return self::NAME;
    }

    public function centralOnly(): bool
    {
        return true;
    }

    /**
     * @return array<int, string>
     */
    public function hiddenSettings(): array
    {
        return ['license_key', 'organization_id'];
    }

    public function method(): string
    {
        return 'one_click';
    }

    public function servingProfile(): string
    {
        return 'php';
    }

    public function category(): string
    {
        return 'business';
    }

    public function icon(): string
    {
        return 'store';
    }

    public function needsDatabase(): bool
    {
        return true;
    }

    public function fields(): array
    {
        return array_merge($this->commonFields(), [
            $this->field('admin_email', 'email', required: true, extra: ['placeholder' => __('application.placeholders.admin_email')]),
            $this->field('admin_password', 'password', required: true, extra: ['generate' => true]),
        ], $this->phpFields());
    }

    public function rules(): array
    {
        return [
            'admin_email' => ['required', 'email', 'max:255'],
            // Its login form takes no longer one.
            'admin_password' => ['required', 'string', 'min:10', 'max:32'],
            'license_key' => ['required', 'string', 'alpha_num:ascii', 'max:128'],
            'organization_id' => ['required', 'integer', 'min:1'],
        ];
    }

    /** What Laravel 13 needs, up to the version it was tested on. */
    public function supportedPhpRange(): ?array
    {
        return ['min' => '8.3', 'max' => '8.4'];
    }

    public function defaultWebRoot(): string
    {
        return '/public';
    }

    /** Any other root would publish its source and `.env`. */
    public function fixedWebRoot(): ?string
    {
        return '/public';
    }

    /**
     * The key its stored data is encrypted with.
     *
     * @return array<int, string>
     */
    public function lockedEnvironmentKeys(): array
    {
        return ['APP_KEY'];
    }

    /** Its worker (Horizon) and `.env` are the owner's to see, as a deployed application's are. */
    public function features(): array
    {
        return [...parent::features(), 'app_worker', 'app_environment'];
    }
}
