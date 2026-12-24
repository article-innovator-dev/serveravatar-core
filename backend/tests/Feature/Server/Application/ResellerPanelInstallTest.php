<?php

use App\Actions\Server\Application\DeprovisionApplication;
use App\Exceptions\Server\Application\ProvisioningFailedException;
use App\Models\Application;
use App\Models\Cronjob;
use App\Models\Database;
use App\Models\SiteMigration;
use App\Models\SystemUser;
use App\Models\User;
use App\Models\Worker;
use App\Services\Server\Applications\ApplicationProvisioner;
use App\Services\Server\Applications\ApplicationRedisUser;
use App\Services\Server\Applications\Installers\ResellerPanelInstaller;
use App\Services\Server\Applications\WorkerSupervisor;
use App\Services\Server\CentralTokenManager;
use App\Services\Server\Migrations\SourceFacts;
use App\Services\Server\Runtimes\NodeRuntime;
use Database\Seeders\PermissionSeeder;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

/*
| The Reseller Panel: Central's own application type. Who may see and create it, what its install
| does on the server, and that its secrets and its Redis access stay its own.
*/

const RESELLER_KEY = 'LicenceKey0123456789LicenceKey0123456789LicenceKey0123456789abcd';

beforeEach(function () {
    $this->seed(PermissionSeeder::class);
    $this->admin = User::factory()->admin()->create();
    $this->token = app(CentralTokenManager::class)->enable()['central_token'];

    $this->home = sys_get_temp_dir().'/sv-oss-rp-'.getmypid();
    config([
        'server.installer_work_dir' => $this->home,
        'server.web_server_drivers.nginx.sites_dir' => $this->home.'/sites',
        'database.redis.default' => ['host' => '127.0.0.1', 'port' => '6379', 'password' => 'server-redis-password'],
    ]);

    $this->owner = SystemUser::create(['username' => 'reseller', 'home_path' => $this->home, 'shell' => '/bin/bash', 'sudo' => false]);
});

function resellerApp(array $attributes = []): Application
{
    return Application::forceCreate($attributes + [
        'system_user_id' => test()->owner->id, 'name' => 'Hosting', 'slug' => 'hosting', 'domain' => 'panel.example.com',
        'site_type' => 'reseller_panel', 'serving_profile' => 'php', 'php_version' => '8.4', 'web_root' => '/public', 'status' => 'pending',
        'settings' => ['admin_email' => 'owner@example.com', 'organization_id' => 12],
        'install_secrets' => ['admin_password' => 'S3cret!$1pass', 'license_key' => RESELLER_KEY],
    ]);
}

/**
 * @param  array<string, string>  $files  what `cat` finds, by the end of the path
 * @param  Closure|null  $answer  (command, input) => result, before the defaults
 * @return ArrayObject<int, array{command: list<string>, input: string, env: array<string, string>, path: ?string}>
 */
function resellerProcesses(array $files = [], ?Closure $answer = null): ArrayObject
{
    $runs = new ArrayObject;
    Process::fake(function ($process) use ($runs, $files, $answer) {
        $command = array_values((array) $process->command);
        $runs[] = ['command' => $command, 'input' => (string) $process->input, 'env' => (array) $process->environment, 'path' => $process->path];

        if ($answer !== null && ($result = $answer($command, (string) $process->input)) !== null) {
            return $result;
        }
        if (in_array('cat', $command, true)) {
            foreach ($files as $end => $contents) {
                if (str_ends_with((string) end($command), $end)) {
                    return Process::result(output: $contents);
                }
            }

            return Process::result(exitCode: 1);
        }

        return fakeDatabaseAnswer($process) ?? Process::result(exitCode: 0);
    });

    return $runs;
}

/** @return ArrayObject<int, array{command: list<string>, input: string, env: array<string, string>, path: ?string}> */
function installReseller(?Application $application = null, array $files = [], array $releases = [], ?Closure $answer = null, bool $supervisor = true, ?string $node = '24.1.0'): ArrayObject
{
    Http::fake(['api.github.com/*' => Http::response($releases)]);
    test()->partialMock(NodeRuntime::class, function ($mock) use ($node) {
        $mock->shouldReceive('bestFit')->andReturn($node);
    });
    test()->partialMock(WorkerSupervisor::class, function ($mock) use ($supervisor) {
        $mock->shouldReceive('installed')->andReturn($supervisor);
        $mock->shouldReceive('applySaved')->andReturnNull();
    });
    $runs = resellerProcesses($files + ['/.env.example' => "APP_NAME=SelfHosted\nAPP_KEY=\nDB_PASSWORD=\nREDIS_PASSWORD=null\nCACHE_DRIVER=redis\n"], $answer);
    app(ApplicationProvisioner::class)->provision($application ?? resellerApp());

    return $runs;
}

function resellerRun(ArrayObject $runs, string ...$words): ?array
{
    return collect($runs)->first(fn (array $run): bool => array_diff($words, $run['command']) === []);
}

/** The `.env` it wrote. */
function resellerEnv(ArrayObject $runs): string
{
    return collect($runs)->first(fn (array $run): bool => in_array('tee', $run['command'], true) && str_ends_with((string) end($run['command']), '/public_html/.env'))['input'];
}

function resellerBody(array $overrides = []): array
{
    return $overrides + ['name' => 'Hosting', 'domain' => 'panel.example.com', 'site_type' => 'reseller_panel', 'system_user_id' => test()->owner->id,
        'admin_email' => 'owner@example.com', 'admin_password' => 'S3cret!password', 'license_key' => RESELLER_KEY, 'organization_id' => 12];
}

describe('for Central only', function () {
    it('is in the catalog for Central and for nobody else', function () {
        $names = fn (array $headers) => collect($this->getJson('/api/site-types', $headers)->assertOk()->json('site_types'))->pluck('name');

        expect($names(['Authorization' => 'Bearer '.$this->token]))->toContain('reseller_panel');
        app('auth')->forgetGuards();
        $admin = $names(['Authorization' => 'Bearer '.$this->admin->createToken('t')->plainTextToken]);
        expect($admin)->not->toContain('reseller_panel')->toContain('wordpress');
    });

    it('never puts the licence key or organization on the form', function () {
        $type = collect($this->getJson('/api/site-types', ['Authorization' => 'Bearer '.$this->token])->json('site_types'))->firstWhere('name', 'reseller_panel');

        expect(collect($type['fields'])->pluck('name')->all())->toBe(['name', 'domain', 'system_user_id', 'admin_email', 'admin_password', 'php_version', 'web_root']);
    });

    it('answers an administrator as for an unknown type', function () {
        Queue::fake();
        // The server could run it: only who asks is in the way.
        resellerProcesses();
        $ask = fn (string $type) => $this->withHeaders(['Authorization' => 'Bearer '.$this->admin->createToken('t')->plainTextToken])
            ->postJson('/api/applications', ['site_type' => $type] + resellerBody())->assertUnprocessable()->json('errors');

        expect($ask('reseller_panel'))->toBe($ask('no_such_type'))->toHaveKeys(['site_type']);
        expect(Application::query()->count())->toBe(0);
    });

    it('is created by Central, with the passwords and the licence key encrypted and never returned', function () {
        Queue::fake();
        resellerProcesses();
        $response = $this->withHeaders(['Authorization' => 'Bearer '.$this->token])->postJson('/api/applications', resellerBody())->assertSuccessful();

        $application = Application::query()->sole();
        expect($application->web_root)->toBe('/public')
            ->and($application->settings)->toMatchArray(['admin_email' => 'owner@example.com', 'organization_id' => 12])
            ->and($application->settings)->not->toHaveKeys(['license_key', 'admin_password'])
            ->and($application->install_secrets)->toBe(['admin_password' => 'S3cret!password', 'license_key' => RESELLER_KEY])
            ->and($application->getRawOriginal('install_secrets'))->not->toContain(RESELLER_KEY)
            ->and($response->getContent())->not->toContain(RESELLER_KEY)->not->toContain('S3cret!password');
    });

    it('needs the values only Central has', function (string $field) {
        $this->withHeaders(['Authorization' => 'Bearer '.$this->token])
            ->postJson('/api/applications', array_diff_key(resellerBody(), [$field => 1]))->assertUnprocessable()->assertJsonValidationErrors($field);
    })->with(['license_key', 'organization_id', 'admin_email', 'admin_password']);

    it('refuses a password the panel could not sign in with', function () {
        $this->withHeaders(['Authorization' => 'Bearer '.$this->token])
            ->postJson('/api/applications', resellerBody(['admin_password' => str_repeat('Aa1!', 9)]))->assertUnprocessable()->assertJsonValidationErrors('admin_password');
    });

    it('cannot be served from another folder', function () {
        $this->withHeaders(['Authorization' => 'Bearer '.$this->token])
            ->postJson('/api/applications', resellerBody(['web_root' => '/']))->assertUnprocessable()->assertJsonValidationErrors('web_root');
    });
});

it('has no clone, staging or migration', function () {
    resellerProcesses();
    $application = resellerApp(['status' => 'active']);
    $headers = ['Authorization' => 'Bearer '.$this->token];

    expect($application->supports('app_clone'))->toBeFalse()->and($application->supports('app_staging'))->toBeFalse()
        ->and($application->supports('app_worker'))->toBeTrue()->and($application->supports('app_environment'))->toBeTrue();
    expect($this->postJson("/api/applications/{$application->id}/clone", ['name' => 'Copy', 'domain' => 'copy.example.com'], $headers)->status())->toBeGreaterThanOrEqual(400);
    expect($this->postJson("/api/applications/{$application->id}/staging", ['domain' => 'staging.example.com'], $headers)->status())->toBeGreaterThanOrEqual(400);
    expect(Application::query()->count())->toBe(1);
    expect(collect(app(SourceFacts::class)->of($application)['blockers'])->pluck('code'))->toContain('site_type_unsupported');

    // Not even the temporary read access a move starts with.
    $this->postJson("/api/central/migrations/source/sites/{$application->id}/authorize", [
        'migration_id' => (string) Str::uuid(), 'allow_from' => ['203.0.113.9'],
        'public_key' => 'ssh-ed25519 '.base64_encode(pack('N', 11).'ssh-ed25519'.pack('N', 32).random_bytes(32)),
    ], $headers)->assertUnprocessable()->assertJsonPath('code', 'site_type_unsupported')->assertJsonPath('message', 'Reseller Panel sites can\'t be moved yet. Only WordPress and PHP sites can.');
    expect(SiteMigration::query()->count())->toBe(0);
});

describe('install', function () {
    it('fetches, builds and sets it up, as the site user', function () {
        $runs = installReseller();

        expect(resellerRun($runs, 'git', 'clone')['command'])->toContain('--branch', 'v8', 'https://github.com/srvrsoorg/whitelabel.git');
        foreach ([['composer', 'install', '--no-dev'], ['artisan', 'key:generate'], ['npm', 'ci'], ['npm', 'run', 'build'], ['artisan', 'panel:setup']] as $step) {
            $run = resellerRun($runs, ...$step);
            expect(array_slice($run['command'], 0, 4))->toBe(['runuser', '-u', 'reseller', '--'])->and($run['path'])->toEndWith('/hosting/public_html');
        }
        $order = collect($runs)->map(fn (array $run): string => implode(' ', $run['command']));
        $at = fn (string $text): int => $order->search(fn (string $line): bool => str_contains($line, $text));
        expect($at('composer install'))->toBeLessThan($at('npm ci'))->and($at('npm run build'))->toBeLessThan($at('panel:setup'));
    });

    it('gives the setup its secrets on stdin, and shows none on a command line', function () {
        $runs = installReseller();
        $setup = resellerRun($runs, 'artisan', 'panel:setup');

        expect(json_decode($setup['input'], true))->toBe(['email' => 'owner@example.com', 'password' => 'S3cret!$1pass', 'license_key' => RESELLER_KEY, 'organization_id' => 12]);
        $lines = collect($runs)->map(fn (array $run): string => implode(' ', $run['command']))->implode("\n");
        preg_match('/^REDIS_PASSWORD="([^"]+)"$/m', resellerEnv($runs), $redis);
        foreach ([RESELLER_KEY, 'S3cret!$1pass', 'server-redis-password', $redis[1], Database::query()->sole()->users()->sole()->password] as $secret) {
            expect($lines)->not->toContain($secret);
        }
    });

    it('writes its .env with its own Redis user, never the server\'s password', function () {
        config(['central.url' => 'https://api.serveravatar.ai', 'central.override' => '']);
        $env = resellerEnv(installReseller());
        $id = Application::query()->sole()->id;

        expect($env)->toContain('APP_NAME=SelfHosted')->toContain('APP_ENV="production"')->toContain('APP_DEBUG="false"')
            ->toContain('APP_URL="http://panel.example.com"')->toContain('SERVERAVATAR_URL="https://api.serveravatar.ai"')
            ->toContain('DB_DATABASE="'.Database::query()->sole()->name.'"')
            ->toContain('QUEUE_CONNECTION="redis"')->toContain('CACHE_DRIVER="file"')
            ->toContain('REDIS_USERNAME="site_app'.$id.'"')->toContain('REDIS_PREFIX="site_app'.$id.':"')->toContain('HORIZON_PREFIX="site_app'.$id.':horizon:"')
            ->not->toContain('server-redis-password');
        expect(substr_count($env, 'REDIS_PASSWORD='))->toBe(1);
    });

    it('adds the scheduler and one Horizon worker', function () {
        installReseller();

        $worker = Worker::query()->sole();
        expect($worker->kind)->toBe(Worker::KIND_HORIZON)->and($worker->command)->toBe('php8.4 artisan horizon')->and($worker->directory)->toEndWith('/hosting/public_html');
        expect(Cronjob::query()->sole()->command)->toEndWith('/hosting/public_html/artisan schedule:run');
    });

    it('installs supervisor when the server has none', function () {
        expect(resellerRun(installReseller(supervisor: false), 'apt-get', 'install', 'supervisor'))->not->toBeNull();
    });

    it('takes the newest v8 release once there is one', function () {
        $release = fn (string $tag, bool $pre = false): array => ['tag_name' => $tag, 'draft' => false, 'prerelease' => $pre];
        $runs = installReseller(releases: [$release('v8.0.2'), $release('v8.1.0'), $release('v9.0.0'), $release('v8.2.0', true), $release('v3.0.0')]);

        expect(resellerRun($runs, 'git', 'clone')['command'])->toContain('v8.1.0');
    });

    it('says what is missing', function (Closure $install, string $step, string $reason) {
        expect(fn () => $install())->toThrow(function (ProvisioningFailedException $e) use ($step, $reason) {
            expect($e->step)->toBe($step)->and($e->reason)->toBe($reason);
        });
        foreach (['en', 'de', 'es', 'fr', 'hi', 'ja', 'pt', 'ru'] as $locale) {
            expect(__('application.failure_reason.'.$reason, [], $locale))->not->toContain('failure_reason.');
        }
        expect(Worker::query()->count())->toBe(0);
    })->with([
        'Node.js' => [fn () => installReseller(node: null), 'build', 'node_missing_for_build'],
        'Redis' => [fn () => installReseller(answer: fn (array $command) => in_array('SETUSER', $command, true) ? Process::result(output: 'NOAUTH Authentication required.') : null), 'redis_access', 'redis_unavailable'],
    ]);

    it('keeps its APP_KEY and adds nothing twice on Retry setup', function () {
        $application = resellerApp();
        $fail = fn (array $command) => in_array('panel:setup', $command, true) ? Process::result(exitCode: 1) : null;
        expect(fn () => installReseller($application, answer: $fail))->toThrow(ProvisioningFailedException::class);
        expect($application->fresh()->install_secrets['license_key'])->toBe(RESELLER_KEY);

        $runs = installReseller($application->fresh(), files: ['/public_html/.env' => "APP_KEY=base64:kept\nDB_PASSWORD=\"old\"\n"]);
        expect(resellerEnv($runs))->toContain('APP_KEY=base64:kept')->and(resellerRun($runs, 'artisan', 'key:generate'))->toBeNull();

        // Installed: a third run only checks the scheduler and the worker.
        $runs = installReseller($application->fresh());
        expect(resellerRun($runs, 'artisan', 'panel:setup'))->toBeNull()->and(resellerRun($runs, 'git', 'clone'))->toBeNull();
        expect(Worker::query()->count())->toBe(1)->and(Cronjob::query()->count())->toBe(1)->and(Database::query()->count())->toBe(1);
    });
});

describe('its Redis user', function () {
    it('reaches only its own prefix and may not list, flush or configure', function () {
        $runs = resellerProcesses();
        $application = resellerApp();
        $access = app(ApplicationRedisUser::class)->create($application);
        $set = resellerRun($runs, 'ACL', 'SETUSER');

        expect($set['command'])->toContain('reset', '~site_app'.$application->id.':*', '&site_app'.$application->id.':*', '-@admin', '-@dangerous', '-scan', '-x')
            ->and($set['command'])->not->toContain('~*')->not->toContain('allkeys')
            ->and($set['input'])->toBe('>'.$access['password'])
            ->and($set['env'])->toBe(['REDISCLI_AUTH' => 'server-redis-password']);
    });

    it('works on a Redis without channel rules, and is kept over a restart', function () {
        $runs = resellerProcesses(answer: fn (array $command) => match (true) {
            // Redis 6.0.16's own words.
            in_array('resetchannels', $command, true) => Process::result(output: "ERR Error in ACL SETUSER modifier 'resetchannels': Syntax error"),
            in_array('SAVE', $command, true) => Process::result(output: 'ERR This Redis instance is not configured to use an ACL file.'),
            default => null,
        });
        app(ApplicationRedisUser::class)->create(resellerApp());

        $sets = collect($runs)->filter(fn (array $run): bool => in_array('SETUSER', $run['command'], true))->values();
        expect($sets)->toHaveCount(2)->and(preg_grep('/^&|channels/', $sets[1]['command']))->toBe([]);
        expect(resellerRun($runs, 'CONFIG', 'REWRITE'))->not->toBeNull();
    });

    it('goes with the application, and no other application touches Redis', function () {
        $runs = resellerProcesses();
        $application = resellerApp(['status' => 'active']);
        app(DeprovisionApplication::class)->execute($application);
        expect(resellerRun($runs, 'ACL', 'DELUSER', 'site_app'.$application->id))->not->toBeNull()
            ->and(resellerRun($runs, 'EVAL', 'site_app'.$application->id.':*'))->not->toBeNull();

        $runs = resellerProcesses();
        app(DeprovisionApplication::class)->execute(resellerApp(['name' => 'Php', 'slug' => 'php', 'domain' => 'php.example.com', 'site_type' => 'php', 'web_root' => '/', 'status' => 'active']));
        expect(resellerRun($runs, 'ACL', 'DELUSER'))->toBeNull();
    });
});

describe('later', function () {
    it('follows a new domain and restarts Horizon', function () {
        $runs = resellerProcesses(['/public_html/.env' => "APP_URL=\"http://panel.example.com\"\n"]);
        app(ResellerPanelInstaller::class)->syncUrl(resellerApp(['status' => 'active'])->load('systemUser'), 'https://new.example.com/');

        expect(collect($runs)->pluck('input')->implode("\n"))->toContain('APP_URL="https://new.example.com"');
        expect(resellerRun($runs, 'artisan', 'config:clear'))->not->toBeNull()->and(resellerRun($runs, 'artisan', 'horizon:terminate'))->not->toBeNull();
    });

    it('reads its version from its own file', function (string $file, ?string $version) {
        resellerProcesses(['/public_html/VERSION' => $file]);
        expect(app(ResellerPanelInstaller::class)->installedVersion(resellerApp(['status' => 'active'])))->toBe($version);
    })->with([["8.0.1\n", '8.0.1'], ['', null], ['v8', null]]);

    it('updates to a release and leaves maintenance mode even when the tables fail', function (bool $fails) {
        test()->partialMock(NodeRuntime::class, fn ($mock) => $mock->shouldReceive('bestFit')->andReturn('24.1.0'));
        $runs = resellerProcesses(answer: fn (array $command) => $fails && in_array('migrate', $command, true) ? Process::result(exitCode: 1) : null);
        $update = fn () => app(ResellerPanelInstaller::class)->update(resellerApp(['status' => 'active'])->load('systemUser'), '8.0.0', '8.1.0');

        $fails ? expect($update)->toThrow(ProvisioningFailedException::class) : $update();
        expect(resellerRun($runs, 'git', 'checkout')['command'])->toContain('v8.1.0');
        $order = collect($runs)->map(fn (array $run): string => implode(' ', $run['command']));
        $at = fn (string $text): int|false => $order->search(fn (string $line): bool => str_contains($line, $text));
        expect($at('npm run build'))->toBeLessThan($at('artisan down'))->and($at('artisan up'))->toBeGreaterThan($at('artisan migrate'));
        expect(resellerRun($runs, 'artisan', 'horizon:terminate') === null)->toBe($fails);
    })->with([false, true]);
});
