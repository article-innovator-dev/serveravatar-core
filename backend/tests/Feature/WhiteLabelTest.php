<?php

use App\Services\Central\CentralUser;
use Illuminate\Support\Facades\File;

/**
 * The panel is white-labelled, so an upstream brand must not appear in anything
 * written onto a customer's server — cron files, fail2ban config, a site's own
 * `.env`, a systemd unit. A reseller's client looking at their own box should see
 * their reseller's product, or nothing.
 *
 * This is a guard rather than a unit test because the failure mode is a single
 * hardcoded string in a template that nobody notices for a year. Nothing else in
 * the suite would catch it: the strings are comments, so every functional test
 * passes with the brand in place.
 */
it('does not stamp a product name into anything written to the server', function () {
    // config/ is exempt: `config/branding.php` is the one place for the product's name.
    $searched = [
        base_path('app'),
        base_path('resources/views/server'),
        base_path('routes'),
    ];

    $brands = ['ServerAvatar', 'serveravatar'];
    $offenders = [];

    foreach ($searched as $directory) {
        foreach (File::allFiles($directory) as $file) {
            $contents = $file->getContents();

            foreach ($brands as $brand) {
                if (str_contains($contents, $brand)) {
                    $offenders[] = $file->getRelativePathname().' contains "'.$brand.'"';
                }
            }
        }
    }

    expect($offenders)->toBe([], implode("\n", $offenders));
});

it('keeps the installer free of product names too', function () {
    // Every artifact install.sh creates — the account, paths, units, sudoers and
    // cron files — is named from PANEL_SLUG so that rebranding is one value
    // rather than a grep across a 1000-line script.
    $installer = dirname(base_path()).'/install.sh';

    if (! is_file($installer)) {
        // The backend is also installable on its own, without the mono-repo root.
        expect(true)->toBeTrue();

        return;
    }

    // The one exception is the address the code comes from: it names nothing this script creates.
    $contents = str_replace('github.com/srvrsoorg/serveravatar-core', '', (string) file_get_contents($installer));
    $contents = str_replace('raw.githubusercontent.com/srvrsoorg/serveravatar-core', '', $contents);

    expect($contents)->not->toContain('ServerAvatar');
    expect($contents)->not->toContain('serveravatar');
    expect($contents)->toContain('PANEL_SLUG');
});

/*
| The brand is resolved in one place, PanelBranding, from config/branding.php and Central's white label. A
| consumer with its own fallback once put the product name into a customer's Google Drive.
*/

it('names the central account from the one branding value', function () {
    // `BRANDING_CENTRAL_NAME` was a second config key nothing ever set, so
    // this reads the one branding value — with no suffix and no decoration.
    // What marks the account as the integration is its `central` username and
    // `is_system` flag, not a word glued onto the name.
    config(['branding.name' => 'Reseller One']);

    $name = (new ReflectionClass(CentralUser::class))->getMethod('name');
    $name->setAccessible(true);

    expect($name->invoke(app(CentralUser::class)))->toBe('Reseller One');
});
