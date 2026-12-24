<?php

namespace App\Services\Server\Applications\Installers;

use App\Actions\Server\Application\CreateWorker;
use App\Contracts\ApplicationUpdater;
use App\Exceptions\Server\Application\ProvisioningFailedException;
use App\Models\Application;
use App\Models\SystemUser;
use App\Models\Worker;
use App\Services\Applications\Types\ResellerPanelSiteType;
use App\Services\Central\CentralAddress;
use App\Services\Server\Applications\ApplicationRedisUser;
use App\Services\Server\Applications\Installers\Concerns\ResolvesUpdates;
use App\Services\Server\Applications\WorkerSupervisor;
use App\Services\Server\Runtimes\NodeRuntime;
use Illuminate\Support\Str;
use Throwable;

/**
 * The Reseller Panel: a Laravel and Vue project from its own repository, built on this server.
 *
 * Its `panel:setup` command does the first setup (tables, licence, administrator) and may run
 * again. The administrator's password and the licence key reach it on stdin.
 */
class ResellerPanelInstaller extends AbstractPhpInstaller implements ApplicationUpdater
{
    use ResolvesUpdates;

    /** What its frontend builds on (Vite 5). */
    private const NODE_MIN = '20';

    public function siteType(): string
    {
        return ResellerPanelSiteType::NAME;
    }

    /**
     * @param  array<string, mixed>  $context
     */
    public function install(Application $application, string $documentRoot, array $context): void
    {
        $projectRoot = dirname($documentRoot);

        if (! $this->progress->installed()) {
            $this->fetch($application, $projectRoot, $documentRoot);
            $this->writeEnvironment($application, $projectRoot, $context);
            $this->build($application, $projectRoot);
            $this->setUp($application, $projectRoot);
        }

        $this->scheduleCron($application, $projectRoot, 'artisan schedule:run', '* * * * *', 'scheduler');
        $this->startHorizon($application, $projectRoot);
    }

    private function fetch(Application $application, string $projectRoot, string $documentRoot): void
    {
        $branch = trim((string) $this->setting('branch'));
        $release = $this->highestInLine($this->releases(), '8.0.0');

        if ($release === null && $branch === '') {
            throw new ProvisioningFailedException('download', (string) Str::uuid(), 'release_not_found');
        }

        // The provisioner's placeholder page: the repository's own index.php replaces only one of them.
        $this->run('extract', ['rm', '-f', $documentRoot.'/index.html', $documentRoot.'/index.php'], $application);
        $this->cloneInto($application, (string) $this->setting('repository'), $release === null ? $branch : 'v'.$release, $projectRoot);
    }

    /**
     * Its `.env`: the example file with this server's values, or the one an earlier attempt wrote
     * (it holds the APP_KEY).
     *
     * @param  array<string, mixed>  $context
     */
    private function writeEnvironment(Application $application, string $projectRoot, array $context): void
    {
        $redis = app(ApplicationRedisUser::class)->create($application);
        $this->progress->record('redis_access');

        $contents = $this->readSiteFile($application, $projectRoot.'/.env')
            ?? $this->readSiteFile($application, $projectRoot.'/.env.example')
            ?? '';

        foreach ([
            'APP_ENV' => 'production',
            'APP_DEBUG' => 'false',
            'APP_URL' => $application->url(),
            'SERVERAVATAR_URL' => app(CentralAddress::class)->url(),
            'DB_CONNECTION' => 'mysql',
            'DB_HOST' => (string) ($context['db_host'] ?? '127.0.0.1'),
            'DB_PORT' => (string) ($context['db_port'] ?? 3306),
            'DB_DATABASE' => (string) $context['database'],
            'DB_USERNAME' => (string) $context['db_user'],
            'DB_PASSWORD' => (string) $context['db_password'],
            'QUEUE_CONNECTION' => 'redis',
            // Not Redis: clearing it needs FLUSHDB, which would take everybody's keys.
            'CACHE_DRIVER' => 'file',
            'REDIS_HOST' => $redis['host'],
            'REDIS_PORT' => (string) $redis['port'],
            'REDIS_USERNAME' => $redis['username'],
            'REDIS_PASSWORD' => $redis['password'],
            'REDIS_PREFIX' => $redis['prefix'],
            'HORIZON_PREFIX' => $redis['prefix'].'horizon:',
        ] as $key => $value) {
            $contents = $this->withValue($contents, $key, $value);
        }

        $this->writeSecretFile($application, $projectRoot.'/.env', $contents);
    }

    private function withValue(string $contents, string $key, string $value): string
    {
        $line = $key.'="'.addcslashes($value, '"\\$').'"';
        $updated = (string) preg_replace_callback('/^'.preg_quote($key, '/').'=.*$/m', fn (): string => $line, $contents, 1, $count);

        return $count === 1 ? $updated : rtrim($contents, "\n")."\n{$line}\n";
    }

    /** Its PHP packages, its APP_KEY when it has none, and its frontend. */
    private function build(Application $application, string $projectRoot): void
    {
        $this->composerInstall($application, $projectRoot, 'dependencies');

        if (preg_match('/^APP_KEY="?base64:/m', (string) $this->readSiteFile($application, $projectRoot.'/.env')) !== 1) {
            $this->artisan('configure', $application, $projectRoot, ['key:generate', '--force']);
        }

        $this->buildFrontend($application, $projectRoot, 'build');
    }

    private function composerInstall(Application $application, string $projectRoot, string $step): void
    {
        // Under the site's PHP, not the server's (see composerCreateProject()).
        $this->runAsSiteUser($step, $application, [
            ...$this->shim->envPrefixFor($application),
            (string) config('server.composer_binary', 'composer'),
            'install', '--no-dev', '--no-interaction', '--no-progress', '--optimize-autoloader',
        ], null, $projectRoot);
    }

    private function buildFrontend(Application $application, string $projectRoot, string $step): void
    {
        $node = app(NodeRuntime::class);
        $version = $node->bestFit(self::NODE_MIN, null);

        if ($version === null) {
            throw new ProvisioningFailedException($step, (string) Str::uuid(), 'node_missing_for_build');
        }

        /** @var SystemUser $owner */
        $owner = $application->systemUser;
        $environment = [
            'env',
            'PATH='.dirname($node->binaryPath($version)).':/usr/local/bin:/usr/bin:/bin',
            'HOME='.$owner->home_path,
        ];

        $this->runAsSiteUser($step, $application, [...$environment, 'npm', 'ci', '--no-audit', '--no-fund'], null, $projectRoot);
        $this->runAsSiteUser($step, $application, [...$environment, 'npm', 'run', 'build'], null, $projectRoot);
        // Only the build reads it.
        $this->runAsSiteUser($step, $application, ['rm', '-rf', $projectRoot.'/node_modules']);
    }

    private function setUp(Application $application, string $projectRoot): void
    {
        $settings = $application->installSettings();

        $this->artisan('install_app', $application, $projectRoot, ['panel:setup', '--no-interaction'], json_encode([
            'email' => (string) ($settings['admin_email'] ?? ''),
            'password' => (string) ($settings['admin_password'] ?? ''),
            'license_key' => (string) ($settings['license_key'] ?? ''),
            'organization_id' => (int) ($settings['organization_id'] ?? 0),
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /**
     * Its queue worker, on the Workers screen like any other. Only when the site has none, so a
     * retry adds no second one and a worker the owner changed stays as it is.
     */
    private function startHorizon(Application $application, string $projectRoot): void
    {
        if (Worker::query()->where('application_id', $application->id)->exists()) {
            return;
        }

        $this->ensureSupervisor($application);

        try {
            app(CreateWorker::class)->execute(new Worker([
                'application_id' => $application->id,
                'name' => 'Horizon',
                'kind' => Worker::KIND_HORIZON,
                'command' => 'php'.$this->phpVersion($application).' artisan horizon',
                'directory' => $projectRoot,
                'restart_on_deploy' => true,
            ]));
        } catch (ProvisioningFailedException $e) {
            throw $e;
        } catch (Throwable $e) {
            report($e);

            throw new ProvisioningFailedException('worker', (string) ($e->reference ?? Str::uuid()));
        }

        $this->progress->record('start_worker');
    }

    /** Not on every server: the installer leaves it out, and the Workers screen adds it on demand. */
    private function ensureSupervisor(Application $application): void
    {
        $supervisor = app(WorkerSupervisor::class);

        if ($supervisor->installed()) {
            return;
        }

        $result = $this->serverOps->apt(
            ['apt-get', 'install', '-y', '--no-install-recommends', 'supervisor'],
            ['feature' => 'application', 'op' => 'supervisor_install', 'application' => $application->id],
            timeout: 600,
        );

        if ($result->failed()) {
            throw ProvisioningFailedException::fromResult('worker', $result);
        }
    }

    /**
     * @param  array<int, string>  $arguments
     */
    private function artisan(string $step, Application $application, string $projectRoot, array $arguments, ?string $input = null): void
    {
        $this->runAsSiteUser($step, $application, [...$this->phpCommand($application), 'artisan', ...$arguments], $input, $projectRoot);
    }

    /** Its emails, payment returns and webhooks are built from APP_URL. */
    public function syncUrl(Application $application, string $url): void
    {
        if (! $this->setEnvValue($application, $application->envPath(), 'APP_URL', '"'.rtrim($url, '/').'"')) {
            return;
        }

        // Horizon keeps the old address until it restarts. Best effort, as Akaunting: a failure here
        // would undo a certificate or a domain change over a cache.
        foreach (['config:clear', 'horizon:terminate'] as $command) {
            try {
                $this->artisan('sync_url', $application, $application->codePath(), [$command]);
            } catch (ProvisioningFailedException $e) {
                report($e);
            }
        }
    }

    // ---- One-click update (ApplicationUpdater) ---------------------------

    /** Its own `VERSION` file, one line. */
    public function installedVersion(Application $application): ?string
    {
        $version = trim((string) $this->readSiteFile($application, $application->codePath().'/VERSION'));

        return $this->isStable($version) ? $this->normalizeVersion($version) : null;
    }

    public function availableVersions(Application $application, string $installed): array
    {
        $versions = $this->releases();

        return ['latest' => $this->highestInLine($versions, $installed), 'newest' => $this->highest($versions)];
    }

    /**
     * The release over the install's own clone. `.env`, `storage/` and uploads are not in the
     * repository, so they stay. Maintenance mode only around the tables: the build takes minutes.
     */
    public function update(Application $application, string $from, string $to): void
    {
        $projectRoot = $application->codePath();
        $tag = 'v'.$to;

        $this->runAsSiteUser('download', $application, ['git', 'fetch', '--depth', '1', 'origin', "refs/tags/{$tag}:refs/tags/{$tag}"], null, $projectRoot);
        $this->runAsSiteUser('extract', $application, ['git', 'checkout', '--force', $tag], null, $projectRoot);
        $this->composerInstall($application, $projectRoot, 'update_app');
        $this->buildFrontend($application, $projectRoot, 'install_app');

        $this->artisan('maintenance_on', $application, $projectRoot, ['down', '--retry=30']);

        try {
            $this->artisan('migrate', $application, $projectRoot, ['migrate', '--force']);
            $this->artisan('clear_cache', $application, $projectRoot, ['optimize:clear']);
        } finally {
            $this->artisan('cleanup', $application, $projectRoot, ['up']);
        }

        // Supervisor starts it again, on the new code.
        $this->artisan('restart', $application, $projectRoot, ['horizon:terminate']);
    }

    /** @return array<int, string> */
    private function releases(): array
    {
        $endpoint = trim((string) $this->setting('releases_api'));

        return $endpoint === '' ? [] : array_map(
            fn (array $release): string => $this->normalizeVersion($release['tag_name']),
            $this->githubReleases($endpoint),
        );
    }

    private function setting(string $key): mixed
    {
        return config('server.installers.'.$this->siteType().'.'.$key);
    }
}
