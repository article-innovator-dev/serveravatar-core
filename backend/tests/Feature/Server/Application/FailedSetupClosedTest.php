<?php

use App\Contracts\SiteInstaller;
use App\Enums\ApplicationStatus;
use App\Exceptions\Server\Application\ProvisioningFailedException;
use App\Jobs\ProvisionApplication;
use App\Models\Application;
use App\Models\Database;
use App\Models\ServerCapability;
use App\Models\SystemUser;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\Server\Applications\ApplicationProvisioner;
use App\Services\Server\Applications\StrandedProvisioning;
use App\Services\Server\WebServers\WebServerManager;
use Database\Seeders\PermissionSeeder;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Queue;

/*
 * A one-click PHP site is public while its installer runs. When the setup failed halfway, the
 * application's own install page stayed open: a stopped database was enough for a visitor to get
 * "WordPress › Installation" with the database details already filled in, and whoever sent it became
 * the administrator. Such a site now answers "unavailable" until Retry setup.
 */
beforeEach(function () {
    $this->seed(PermissionSeeder::class);
    ServerCapability::create([
        'stack' => 'lemp', 'web_server' => 'nginx', 'capabilities' => ['php' => true, 'node' => true],
        'source' => 'installer', 'verified_at' => now(),
    ]);
    config([
        'server.web_server_drivers.nginx.sites_dir' => '/etc/nginx/sites-enabled',
        'server.web_server_drivers.nginx.sites_available_dir' => '/etc/nginx/sites-available',
    ]);

    $owner = SystemUser::create(['username' => 'shopowner', 'home_path' => '/home/shopowner']);
    $this->site = fn (array $overrides = []): Application => Application::forceCreate([
        'system_user_id' => $owner->id, 'name' => 'Shop', 'slug' => 'shop', 'domain' => 'shop.example.com',
        'site_type' => 'wordpress', 'serving_profile' => 'php', 'php_version' => '8.4', 'web_root' => '/',
        'status' => 'failed', ...$overrides,
    ]);

    // What the server is asked to do, in order. `$fails` picks the commands that fail.
    $this->server = function (?Closure $fails = null): ArrayObject {
        $ran = new ArrayObject;
        Process::fake(function ($process) use ($ran, $fails) {
            $command = $process->command[0] === 'sudo' ? array_slice($process->command, 2) : $process->command;
            $ran[] = ['command' => implode(' ', $command), 'input' => (string) $process->input];

            return fakeDatabaseAnswer($process) ?? Process::result(exitCode: $fails !== null && $fails($command) ? 1 : 0);
        });

        return $ran;
    };

    // The configs written for the site, oldest first.
    $this->configs = fn (ArrayObject $ran): array => array_values(array_column(array_filter(
        $ran->getArrayCopy(),
        fn (array $run): bool => str_contains($run['input'], 'server_name shop.example.com') && str_contains($run['input'], 'listen 80'),
    ), 'input'));

    $this->runSetup = function (Application $site): void {
        (new ProvisionApplication($site->id))->handle(app(ApplicationProvisioner::class), app(ActivityLogger::class));
    };

    // A site of a type whose real installer runs, with the database its first attempt created.
    $this->oneClick = function (string $type, array $overrides = []): Application {
        config(["server.installers.{$type}.download_url" => 'https://example.com/app.zip']);
        $site = ($this->site)(['site_type' => $type, ...$overrides]);
        Database::create(['name' => 'shop', 'engine' => 'mysql', 'application_id' => $site->id])
            ->users()->create(['username' => 'shop', 'password' => 'secret', 'connection_preference' => 'localhost', 'host' => 'localhost']);

        return $site;
    };

    $this->setupFails = function (): void {
        $installer = Mockery::mock(SiteInstaller::class);
        $installer->shouldReceive('needsDatabase')->andReturnFalse();
        $installer->shouldReceive('install')->andThrow(new ProvisioningFailedException('install_app', 'ref'));
        app()->instance(config('server.installers.wordpress.driver'), $installer);
    };
});

it('serves the unavailable page instead of the install page on every web server', function (string $server, string $php) {
    ServerCapability::query()->update(['web_server' => $server]);
    $render = fn (Application $site): string => app(WebServerManager::class)->driver($server)
        ->renderConfig($site, app(ApplicationProvisioner::class)->documentRoot($site));

    $failed = $render(($this->site)());

    expect($failed)->toContain(config('server.disabled_page_root'))->toContain('503')->not->toContain($php);

    // While it is being set up, and once it works, the application itself is served.
    foreach (['provisioning', 'active'] as $i => $status) {
        expect($render(($this->site)(['status' => $status, 'name' => "Shop {$i}", 'slug' => "shop{$i}"])))
            ->toContain($php)->not->toContain(config('server.disabled_page_root'));
    }
})->with([
    'nginx' => ['nginx', 'fastcgi_pass'],
    'Apache' => ['apache', 'proxy:unix:'],
    'OpenLiteSpeed' => ['openlitespeed', 'lsphp'],
]);

it('closes only sites whose application was never installed', function (array $site) {
    expect(($this->site)($site)->setupLeftOpen())->toBeFalse();
})->with([
    'a working site' => [['status' => 'active']],
    'one still being set up' => [['status' => 'provisioning']],
    'an application that had finished installing' => [['steps' => ['create_database', 'extract', 'install_app'], 'failed_step' => 'worker']],
    'blank PHP' => [['site_type' => 'php']],
    'code from git' => [['site_type' => 'git']],
    'a Node app' => [['site_type' => 'nodered', 'serving_profile' => 'node']],
    'a container' => [['site_type' => 'memos', 'serving_profile' => 'docker']],
]);

it('closes a site whose installer only claimed to have finished, and installs it again', function (string $type, string $check, string $install) {
    $site = ($this->oneClick)($type, ['status' => 'pending']);

    foreach (['first attempt', 'retry'] as $attempt) {
        $ran = ($this->server)(fn (array $command): bool => str_contains(implode(' ', $command), $check));
        ($this->runSetup)($site);

        $configs = ($this->configs)($ran);
        expect($site->fresh()->steps)->not->toContain('install_app')
            ->and(implode("\n", array_column($ran->getArrayCopy(), 'command')))->toContain($install)
            ->and(end($configs))->toContain('return 503;');
    }
})->with([
    'PrestaShop' => ['prestashop', 'test -f', 'install/index_cli.php'],
    'Mautic' => ['mautic', 'doctrine:query:sql', 'mautic:install'],
]);

it('never installs an application twice', function (string $type, string $install) {
    $site = ($this->oneClick)($type, ['steps' => ['extract', 'install_app'], 'failed_step' => 'worker']);
    $ran = ($this->server)();

    ($this->runSetup)($site);

    expect($site->fresh()->status)->toBe(ApplicationStatus::Active)
        ->and(array_count_values($site->fresh()->steps)['install_app'])->toBe(1)
        ->and(implode("\n", array_column($ran->getArrayCopy(), 'command')))
        ->not->toContain($install)
        // Nor are the files of a working site replaced, not even by the "site is ready" page.
        ->not->toContain('https://example.com/app.zip')
        ->not->toContain('tee /home/shopowner/shop/public_html/index.php');
})->with([
    'Akaunting' => ['akaunting', 'artisan install'],
    'Joomla' => ['joomla', 'installation/joomla.php'],
    'Mautic' => ['mautic', 'mautic:install'],
    'Moodle' => ['moodle', 'install_database.php'],
    'Nextcloud' => ['nextcloud', 'maintenance:install'],
    'PrestaShop' => ['prestashop', 'install/index_cli.php'],
]);

it('installs the application again when its database is gone', function () {
    $site = ($this->oneClick)('moodle', ['steps' => ['extract', 'install_app'], 'failed_step' => 'worker']);
    $site->databases()->delete();
    $ran = ($this->server)(fn (array $command): bool => str_contains(implode(' ', $command), 'install_database.php'));

    ($this->runSetup)($site);

    // Empty again, so Moodle's own public installer would be waiting for whoever comes first.
    $configs = ($this->configs)($ran);
    expect($site->fresh())->status->toBe(ApplicationStatus::Failed)->failed_step->toBe('install_app')
        ->and(end($configs))->toContain('return 503;');
});

it('leaves an installed site online when a retry fails', function () {
    ($this->setupFails)();
    $site = ($this->site)(['steps' => ['extract', 'install_app'], 'failed_step' => 'worker']);
    $ran = ($this->server)();

    ($this->runSetup)($site);

    $configs = ($this->configs)($ran);
    expect($site->fresh())->status->toBe(ApplicationStatus::Failed)->steps->toContain('install_app')
        ->and(end($configs))->toContain('fastcgi_pass')->not->toContain('return 503;');
});

it('closes the site when its setup fails, and opens it again for the retry', function () {
    ($this->setupFails)();
    $site = ($this->site)(['status' => 'pending']);
    $ran = ($this->server)();

    ($this->runSetup)($site);

    $configs = ($this->configs)($ran);
    $commands = array_column($ran->getArrayCopy(), 'command');

    expect($site->fresh())->status->toBe(ApplicationStatus::Failed)->failed_step->toBe('install_app')
        // Open for the installer, which needs the site served; closed after it.
        ->and($configs[0])->toContain('fastcgi_pass')
        ->and(end($configs))->toContain('return 503;')->not->toContain('fastcgi_pass')
        // Nothing is closed until the web server has read the new config.
        ->and(array_search(end($configs), array_column($ran->getArrayCopy(), 'input'), true))
        ->toBeLessThan(array_key_last(array_filter($commands, fn (string $c): bool => str_contains($c, 'reload'))));

    $retry = ($this->server)();
    ($this->runSetup)($site);

    expect(($this->configs)($retry)[0])->toContain('fastcgi_pass');
});

it('closes the site when the worker died in the middle of the setup', function (Closure $died) {
    $site = ($this->site)(['status' => 'provisioning', 'provisioning_started_at' => now()->subDay()]);
    $ran = ($this->server)();

    $died($site);

    $configs = ($this->configs)($ran);
    expect($site->fresh()->status)->toBe(ApplicationStatus::Failed)
        ->and($configs)->toHaveCount(1)
        ->and($configs[0])->toContain('return 503;');
})->with([
    'killed by the queue' => [fn (Application $site) => (new ProvisionApplication($site->id))->failed(null)],
    'gone without a word' => [fn (Application $site) => app(StrandedProvisioning::class)->close($site)],
]);

it('closes the site even when recording the failure goes wrong', function () {
    ($this->setupFails)();
    $site = ($this->site)(['status' => 'pending']);
    $ran = ($this->server)();
    $activity = Mockery::mock(ActivityLogger::class);
    $activity->shouldReceive('log')->andThrow(new RuntimeException('database is locked'));

    expect(fn () => (new ProvisionApplication($site->id))->handle(app(ApplicationProvisioner::class), $activity))
        ->toThrow(RuntimeException::class);

    $configs = ($this->configs)($ran);
    expect(end($configs))->toContain('return 503;');

    // And the queue's own hook closes one that was marked failed before its worker died.
    $again = ($this->server)();
    (new ProvisionApplication($site->id))->failed(null);
    expect(($this->configs)($again)[0])->toContain('return 503;');
});

it('does not set up a working site again', function () {
    Queue::fake();
    $site = ($this->site)(['status' => 'active']);

    $this->actingAs(User::factory()->admin()->create())
        ->postJson("/api/applications/{$site->id}/provision")
        ->assertStatus(202)->assertJsonPath('application.status', 'active');

    Queue::assertNothingPushed();
});

it('writes nothing for a site that was never served', function () {
    $ran = ($this->server)(fn (array $command): bool => $command[0] === 'test');

    app(ApplicationProvisioner::class)->closeFailedSetup(($this->site)());

    expect(($this->configs)($ran))->toBe([]);
});

it('takes the config out when the web server refuses the closed one', function () {
    $ran = ($this->server)(fn (array $command): bool => $command === ['nginx', '-t']);

    app(ApplicationProvisioner::class)->closeFailedSetup(($this->site)());

    $commands = implode("\n", array_column($ran->getArrayCopy(), 'command'));
    expect($commands)->toMatch('#rm -f [^\n]*/etc/nginx/sites-enabled/shop#')
        // Still refused without it, so another site's config is broken: no reload that puts the rest at risk.
        ->not->toContain('reload');
});

it('never hides the setup\'s own error behind one of its own', function () {
    Exceptions::fake();
    $this->mock(WebServerManager::class)->shouldReceive('driver')->andThrow(new RuntimeException('no web server'));

    app(ApplicationProvisioner::class)->closeFailedSetup(($this->site)());

    Exceptions::assertReported(fn (RuntimeException $e): bool => $e->getMessage() === 'no web server');
});
