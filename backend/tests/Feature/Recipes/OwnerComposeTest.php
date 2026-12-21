<?php

use App\Actions\Server\Application\ApplyVhost;
use App\Actions\Server\Application\ChangePrimaryDomain;
use App\Enums\CertificateStatus;
use App\Enums\CertificateType;
use App\Enums\DomainType;
use App\Exceptions\Server\Application\ProvisioningFailedException;
use App\Models\Application;
use App\Models\ApplicationDomain;
use App\Models\Certificate;
use App\Services\Server\Applications\ContainerSupervisor;
use App\Services\Server\Applications\Installers\DockerAppInstaller;
use App\Services\Server\ManagedFile;
use App\Services\Server\ServerOpsResult;
use Illuminate\Support\Facades\Process;

require_once __DIR__.'/../../Support/Recipes/RecipeApiTestSupport.php';

/*
 * The Compose File screen promises that the text in its editor is what runs. A panel update, a certificate and
 * a new main domain all write the file again, so each of them has to keep what the owner changed.
 */

beforeEach(function () {
    recipeApiSetup();
    $this->published = [];
});
afterEach(fn () => recipeApiCleanup());

/** An active Ghost whose owner added mail settings and a newer version in the Compose editor. */
function ownerSite(string $address = 'https://example.test'): Application
{
    $site = recipeInstall(recipeSite('ghost', ['docker_secrets' => null]));
    ApplicationDomain::create(['application_id' => $site->id, 'domain' => $site->domain, 'type' => DomainType::Primary]);
    $text = str_replace(['https://example.test', 'NODE_ENV: production'], [$address, implode("\n      ", [
        'NODE_ENV: production',
        'mail__from: me@example.test',
        'mail__options__host: mail.example.test',
        'privacy__useGravatar: "https://example.test.other.org/example.test/"',
        'admin__url: "'.$address.'/ghost"',
        'live__socket: wss://example.test/live',
        'allowed__hosts: "example.test, second.test"',
    ])], (string) $site->compose);
    $text = preg_replace('/image: ghost:\S+/', 'image: ghost:99-alpine', $text);
    $site->update(['status' => 'active', 'compose' => $text]);
    ownerDisk($text);

    return $site->fresh();
}

function ownerDisk(string $text): void
{
    $files = Mockery::mock(ManagedFile::class);
    $files->shouldReceive('get')->andReturnUsing(fn () => new ServerOpsResult(true, 'disk', Process::result(output: last(test()->published) ?: $text), answered: true));
    app()->instance(ManagedFile::class, $files);
    $containers = Mockery::mock(ContainerSupervisor::class)->makePartial();
    $containers->shouldReceive('apply')->andReturnUsing(function (Application $application) {
        test()->published = [...test()->published, (string) $application->compose];
    });
    app()->instance(ContainerSupervisor::class, $containers);
}

it('leaves the owner\'s file alone on a panel update', function () {
    $site = ownerSite();
    $before = $site->compose;

    // What `sites:resync` does for every site. The certificate is not there yet, the file says https already.
    app(DockerAppInstaller::class)->syncUrl($site, $site->url());

    expect($site->fresh()->compose)->toBe($before)->toContain('ghost:99-alpine')->and($this->published)->toBe([]);
});

it('leaves a file from an earlier recipe on its version on a panel update', function () {
    $site = recipeInstall(recipeSite('ghost', ['docker_secrets' => null]));
    $older = (string) preg_replace('/image: ghost:\S+/', 'image: ghost:1-alpine', (string) $site->compose);
    $site->update(['status' => 'active', 'compose' => $older]);
    ownerDisk($older);

    app(DockerAppInstaller::class)->syncUrl($site->fresh(), 'http://example.test');

    expect($site->fresh()->compose)->toBe($older)->and($this->published)->toBe([]);
});

it('changes only the site\'s own address in the owner\'s file when the main domain changes', function () {
    $site = ownerSite();

    app(DockerAppInstaller::class)->syncUrl($site, 'https://second.test');

    $text = $site->fresh()->compose;
    expect($this->published)->toBe([$text])
        ->and($text)->toContain('image: ghost:99-alpine')
        ->toContain("\n      url: https://second.test\n")
        ->toContain('admin__url: "https://second.test/ghost"')
        ->toContain('live__socket: wss://second.test/live')
        // Not the site: a mailbox, a mail server and somebody else's address.
        ->toContain('mail__from: me@example.test')
        ->toContain('mail__options__host: mail.example.test')
        ->toContain('"https://example.test.other.org/example.test/"')
        // Both names were already there: the owner prepared this line.
        ->toContain('allowed__hosts: "example.test, second.test"');
});

it('switches the owner\'s file to https with the certificate, and back', function () {
    $site = ownerSite('http://example.test');

    app(DockerAppInstaller::class)->syncUrl($site, 'https://example.test');

    expect($site->fresh()->compose)->toContain("\n      url: https://example.test\n")
        ->toContain('admin__url: "https://example.test/ghost"')->not->toContain('http://example.test')
        ->toContain('image: ghost:99-alpine');

    Certificate::create([
        'application_id' => $site->id, 'type' => CertificateType::SelfSigned, 'status' => CertificateStatus::Active,
        'domains' => ['example.test'], 'certificate_path' => '/etc/ssl/certs/site.crt',
        'private_key_path' => '/etc/ssl/private/site.key', 'expires_at' => now()->addYear(),
    ]);
    $site = $site->fresh();
    expect($site->url())->toBe('https://example.test');

    app(DockerAppInstaller::class)->syncUrl($site, 'http://example.test');

    expect($site->fresh()->compose)->toContain("\n      url: http://example.test\n")
        ->not->toContain('https://example.test/ghost')->toContain('image: ghost:99-alpine');
});

it('repairs a file that still has the old name on the next panel update', function () {
    // Homepage before the fix: the main domain changed, its list of allowed hosts did not.
    $site = recipeInstall(recipeSite('homepage', ['docker_secrets' => null]));
    ApplicationDomain::create(['application_id' => $site->id, 'domain' => 'example.test', 'type' => DomainType::Alias]);
    ApplicationDomain::create(['application_id' => $site->id, 'domain' => 'second.test', 'type' => DomainType::Primary]);
    $site->update(['status' => 'active', 'domain' => 'second.test']);
    ownerDisk((string) $site->compose);

    app(DockerAppInstaller::class)->syncUrl($site->fresh(), $site->fresh()->url());

    expect($site->fresh()->compose)->toContain('HOMEPAGE_ALLOWED_HOSTS: "second.test"')
        ->and($this->published)->toBe([$site->fresh()->compose]);
});

it('puts the owner\'s file back when the new main domain cannot be served', function () {
    $site = ownerSite();
    $before = $site->compose;
    $alias = ApplicationDomain::create(['application_id' => $site->id, 'domain' => 'second.test', 'type' => DomainType::Alias]);
    $vhost = Mockery::mock(ApplyVhost::class);
    $vhost->shouldReceive('execute')->once()->andThrow(new ProvisioningFailedException('test_config', 'vhost-reference'));
    $vhost->shouldReceive('execute')->once();
    app()->instance(ApplyVhost::class, $vhost);

    expect(fn () => app(ChangePrimaryDomain::class)->execute($site, $alias))->toThrow(ProvisioningFailedException::class);

    expect($site->fresh()->domain)->toBe('example.test')
        ->and($site->fresh()->compose)->toBe($before)
        ->and($this->published)->toHaveCount(2)
        ->and($this->published[0])->toContain('url: https://second.test')
        ->and($this->published[1])->toBe($before);
});
