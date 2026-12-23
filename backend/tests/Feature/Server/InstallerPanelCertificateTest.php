<?php

/*
 * The panel's own certificate, for an install without --domain.
 *
 * Every install on one address asked Let's Encrypt for the same two names, panel.<ip>.nip.io and
 * api.<ip>.nip.io. It issues the same set of names five times a week, counted for everyone, so on an
 * address with that many installs behind it the panel got a self-signed certificate, and with that
 * nobody could sign in: the browser asks about the panel's address, but silently blocks the API's.
 *
 *  - each install adds one name of its own, so its set of names is always new;
 *  - when nip.io itself has none left, the panel takes sslip.io names;
 *  - a request that failed on the way is made again.
 *
 * The installer's own functions, run for real under bash with the commands they call stubbed.
 */

/** @return array{code: int, out: string} */
function panelCertBash(string $script): array
{
    exec('bash -c '.escapeshellarg('set -Eeuo pipefail
        trap '.escapeshellarg('echo "ERR-TRAP line $LINENO: $BASH_COMMAND"').' ERR
        BOLD=""; DIM=""; RED=""; GREEN=""; YELLOW=""; RESET=""; DRY_RUN=0
        say() { printf "%s\n" "$*"; }; die() { echo "DIE: $*"; exit 1; }
        ok() { echo "ok: $*"; }; skip() { echo "skip: $*"; }; warn() { echo "warn: $*"; }; step() { echo "step: $*"; }
        run() { "$@"; }
        '.$script).' 2>&1', $out, $code);

    return ['code' => $code, 'out' => implode("\n", $out)];
}

/** A scratch root, removed after the test. */
function panelCertRoot(): string
{
    $root = sys_get_temp_dir().'/installer-certificate-'.bin2hex(random_bytes(4));
    mkdir($root.'/panel/backend', 0777, true);
    register_shutdown_function(fn () => exec('rm -rf '.escapeshellarg($root)));

    return $root;
}

/** install.sh from the function $name up to the function $next (some bodies have a `}` line of their own). */
function panelCertSource(string $name, string $next): string
{
    $source = installerSource();
    $start = strpos($source, "\n{$name}() {\n");
    $end = strpos($source, "\n{$next}() {\n", (int) $start);

    expect($start)->toBeInt("install.sh has no {$name}()")->and($end)->toBeInt("install.sh has no {$next}() after {$name}()");

    $chunk = substr($source, $start + 1, $end - $start);

    return substr($chunk, 0, (int) strrpos($chunk, "\n}\n") + 3);
}

/** A certificate for $names where certbot keeps the one of the panel's first name. */
function panelCertIssued(string $root, string ...$names): void
{
    $live = $root.'/etc/letsencrypt/live/'.$names[0];
    mkdir($live, 0777, true);
    exec('openssl req -x509 -nodes -newkey rsa:2048 -days 90 -keyout '.escapeshellarg($live.'/privkey.pem')
        .' -out '.escapeshellarg($live.'/cert.pem').' -subj /CN='.escapeshellarg($names[0])
        .' -addext '.escapeshellarg('subjectAltName='.implode(',', array_map(fn (string $n) => 'DNS:'.$n, $names))).' 2>&1', $out, $code);

    expect($code)->toBe(0, implode("\n", $out));
}

const PANEL_CERT_REFUSED_SET = 'too many certificates (5) already issued for this exact set of identifiers in the last 168h0m0s, retry after 2026-12-23 19:09:12 UTC: see https://letsencrypt.org/docs/rate-limits/#new-certificates-per-exact-set-of-identifiers';
const PANEL_CERT_REFUSED_NIP_IO = 'too many certificates (250000) already issued for "nip.io" in the last 168h0m0s, retry after 2026-12-23 19:09:12 UTC: see https://letsencrypt.org/docs/rate-limits/#new-certificates-per-registered-domain';
const PANEL_CERT_TIMEOUT = "Certbot failed to authenticate some domains (authenticator: nginx). The Certificate Authority reported these problems:\n  Domain: api.203-0-113-5.nip.io\n  Type:   connection\n  Detail: 203.0.113.5: Fetching http://api.203-0-113-5.nip.io/.well-known/acme-challenge/x: Timeout during connect (likely firewall problem)";

describe('the names of a panel without its own domain', function () {
    /** resolve_hostnames() on 203.0.113.5, and the names it settled on. */
    function panelCertNames(string $root, string $before = ''): array
    {
        $functions = str_replace('/etc/letsencrypt/', $root.'/etc/letsencrypt/', installerFunctions(
            'wildcard_dns_names', 'extra_certificate_name', 'saved_panel_host', 'resolve_hostnames',
        ));

        return panelCertBash($functions.'
            lookup_public_ip() { echo 203.0.113.5; }
            DOMAIN=""; EXTRA_HOST=""; WANT_SSL=1; APP_DIR='.escapeshellarg($root.'/panel').'
            '.$before.'
            resolve_hostnames
            echo "NAMES $PANEL_HOST $API_HOST $COOKIE_DOMAIN [$EXTRA_HOST]"');
    }

    it('adds one name of its own, a new one on every install', function () {
        $names = [];
        foreach ([1, 2] as $install) {
            $run = panelCertNames(panelCertRoot());

            expect($run['code'])->toBe(0, $run['out'])
                ->and($run['out'])->toMatch('/^NAMES panel\.203-0-113-5\.nip\.io api\.203-0-113-5\.nip\.io 203-0-113-5\.nip\.io \[x[0-9a-f]{8}\.203-0-113-5\.nip\.io\]$/m');
            preg_match('/\[(.+)\]/', $run['out'], $m);
            $names[] = $m[1];
        }

        expect($names[0])->not->toBe($names[1]);
    });

    it('keeps the names of the certificate the panel has, so a re-run asks for nothing new', function () {
        $root = panelCertRoot();
        panelCertIssued($root, 'panel.203-0-113-5.nip.io', 'api.203-0-113-5.nip.io', 'x0a1b2c3d.203-0-113-5.nip.io');

        expect(panelCertNames($root)['out'])->toContain('[x0a1b2c3d.203-0-113-5.nip.io]');
    });

    it('adds none to a certificate from before this name existed', function () {
        $root = panelCertRoot();
        panelCertIssued($root, 'panel.203-0-113-5.nip.io', 'api.203-0-113-5.nip.io');
        $run = panelCertNames($root);

        expect($run['code'])->toBe(0, $run['out'])
            ->and($run['out'])->toContain('NAMES panel.203-0-113-5.nip.io api.203-0-113-5.nip.io 203-0-113-5.nip.io []')
            ->and($run['out'])->not->toContain('ERR-TRAP');
    });

    it('leaves a panel on sslip.io there on a re-run', function (string $line) {
        $root = panelCertRoot();
        file_put_contents($root.'/panel/backend/.env', "APP_ENV=production\n{$line}\nSESSION_DRIVER=redis\n");

        expect(panelCertNames($root)['out'])
            ->toMatch('/^NAMES panel\.203-0-113-5\.sslip\.io api\.203-0-113-5\.sslip\.io 203-0-113-5\.sslip\.io \[x[0-9a-f]{8}\.203-0-113-5\.sslip\.io\]$/m');
    })->with([
        'plain' => ['FRONTEND_URL=https://panel.203-0-113-5.sslip.io'],
        'quoted' => ['FRONTEND_URL="https://panel.203-0-113-5.sslip.io"'],
    ]);

    it('starts with nip.io when the server has a new address since', function () {
        $root = panelCertRoot();
        file_put_contents($root.'/panel/backend/.env', "FRONTEND_URL=https://panel.198-51-100-7.sslip.io\n");

        expect(panelCertNames($root)['out'])->toContain('NAMES panel.203-0-113-5.nip.io');
    });

    it('adds none with a domain of your own, or without HTTPS', function (string $before) {
        $run = panelCertNames(panelCertRoot(), $before);

        expect($run['code'])->toBe(0, $run['out'])->and($run['out'])->toContain('[]');
    })->with(['--domain' => ['DOMAIN=panel.example.com'], '--no-ssl' => ['WANT_SSL=0']]);
});

describe('the extra name is answered by the web server', function () {
    it('is on the panel\'s Apache site, and only there', function () {
        $root = panelCertRoot();
        mkdir($root.'/etc/apache2/sites-available', 0777, true);

        $site = function (string $extra) use ($root): string {
            $functions = str_replace('/etc/apache2/', $root.'/etc/apache2/', panelCertSource('write_apache_panel_site', 'write_frontend_secret'));
            $run = panelCertBash($functions.'
                PANEL_SLUG=panel; APP_DIR=/var/www/panel; FRONTEND_PORT=3100; SINGLE_HOST=0
                PANEL_HOST=panel.203-0-113-5.nip.io; API_HOST=api.203-0-113-5.nip.io; EXTRA_HOST='.$extra.'
                write_apache_panel_site');
            expect($run['code'])->toBe(0, $run['out']);

            return (string) file_get_contents($root.'/etc/apache2/sites-available/panel.conf');
        };

        expect($site('x0a1b2c3d.203-0-113-5.nip.io'))
            ->toContain("    ServerName panel.203-0-113-5.nip.io\n    ServerAlias x0a1b2c3d.203-0-113-5.nip.io\n    DocumentRoot /var/www/panel/frontend\n")
            ->toContain("    ServerName api.203-0-113-5.nip.io\n\n")
            ->and($site(''))->toContain("    ServerName panel.203-0-113-5.nip.io\n    DocumentRoot /var/www/panel/frontend\n")
            ->not->toContain('ServerAlias');
    });

    it('is in OpenLiteSpeed\'s map for the panel', function () {
        $maps = fn (string $extra, int $single) => panelCertBash(installerFn('ols_listener_maps').'
            PANEL_SLUG=panel; PANEL_HOST=panel.example.com; API_HOST=api.example.com; SINGLE_HOST='.$single.'; EXTRA_HOST='.$extra.'
            ols_listener_maps')['out'];

        expect($maps('x1.example.com', 0))->toMatch('/^  map +panel panel\.example\.com, x1\.example\.com\n  map +panel-api api\.example\.com$/')
            ->and($maps('', 0))->toMatch('/^  map +panel panel\.example\.com\n  map +panel-api api\.example\.com$/')
            ->and($maps('', 1))->toMatch('/^  map +panel panel\.example\.com$/');
    });

    it('replaces the panel\'s names in both OpenLiteSpeed listeners on a re-run, and nothing else', function () {
        $root = panelCertRoot();
        $conf = $root.'/httpd_config.conf';
        $before = <<<'CONF'
        virtualHost panel {
          configFile              /usr/local/lsws/conf/vhosts/panel/vhconf.conf
        }
        listener Default{
            address                  *:80
          map                     panel panel.203-0-113-5.nip.io
          map                     panel-api api.203-0-113-5.nip.io
          ### BEGIN panel-managed maps — do not edit between these markers
          map                     shop shop.example.com, www.shop.example.com
          map                     panel-shop panel-shop.example.com
          ### END panel-managed maps
        }
        listener Defaultssl {
          address                 *:443
          map                     panel panel.203-0-113-5.nip.io
          map                     panel-api api.203-0-113-5.nip.io
          map                     shop shop.example.com, www.shop.example.com
        }

        CONF;
        file_put_contents($conf, $before);
        chmod($conf, 0640);

        $run = panelCertBash(installerFunctions('ols_listener_maps', 'update_ols_panel_maps').'
            chown() { :; }
            PANEL_SLUG=panel; PANEL_HOST=panel.203-0-113-5.sslip.io; API_HOST=api.203-0-113-5.sslip.io; SINGLE_HOST=0
            EXTRA_HOST=x0a1b2c3d.203-0-113-5.sslip.io
            update_ols_panel_maps '.escapeshellarg($conf));

        expect($run['code'])->toBe(0, $run['out'])
            ->and(file_get_contents($conf))->toBe(str_replace(
                ['panel panel.203-0-113-5.nip.io', 'api.203-0-113-5.nip.io'],
                ['panel panel.203-0-113-5.sslip.io, x0a1b2c3d.203-0-113-5.sslip.io', 'api.203-0-113-5.sslip.io'],
                $before,
            ))
            ->and(fileperms($conf) & 0777)->toBe(0640)
            ->and(glob($root.'/*.panel-tmp') ?: [])->toBe([]);

        expect(installerFn('register_ols_panel_vhost'))->toMatch('/already registered|update_ols_panel_maps/')
            ->and(strpos(installerSource(), 'update_ols_panel_maps "$conf"'))->toBeLessThan((int) strpos(installerSource(), 'skip "panel vhost already registered'));
    });
});

describe('the request', function () {
    /**
     * configure_tls() or configure_tls_ols() with a certbot that answers $answers in turn: '' for a
     * certificate, any other text for a failure with that output. $set overrides the shell's variables.
     */
    function panelCertRequest(string $webServer, array $answers, string $set = ''): array
    {
        $root = panelCertRoot();
        foreach (['/etc/nginx/sites-available', '/etc/nginx/sites-enabled', '/etc/apache2/sites-available', '/etc/apache2/sites-enabled', '/etc/ssl', '/answers'] as $dir) {
            mkdir($root.$dir, 0777, true);
        }
        file_put_contents($root.'/etc/nginx/sites-available/panel.conf', "server {\n    listen 80;\n}\n");
        foreach ($answers as $i => $answer) {
            file_put_contents($root.'/answers/'.($i + 1), $answer);
        }

        $functions = installerFunctions('wildcard_dns_names', 'extra_certificate_name', 'configure_tls_ols')."\n"
            .panelCertSource('configure_tls', 'install_step_total');
        foreach (['/etc/letsencrypt/', '/etc/nginx/', '/etc/apache2/', '/etc/ssl/'] as $path) {
            $functions = str_replace($path, $root.$path, $functions);
        }

        return panelCertBash($functions.'
            exec 9>&1
            certbot() {
                echo "CERTBOT $*" >&9
                [[ "$1" != install ]] || return "${INSTALL_FAILS:-0}"
                echo x >>'.escapeshellarg($root.'/asked').'
                local answer; answer="$(cat '.escapeshellarg($root.'/answers').'/"$(wc -l <'.escapeshellarg($root.'/asked').')" 2>/dev/null)" || answer="no answer left"
                [[ -n "$answer" ]] || return 0
                printf "%s\n" "$answer"; return 1
            }
            sleep() { echo "SLEPT $1"; }
            package_manager_busy() { return 1; }; progress_start() { :; }; progress_stop() { :; }
            configure_web_server() { echo "WEB SERVER $PANEL_HOST $API_HOST [$EXTRA_HOST]"; }
            wait_for_ols_serving() { :; }; install_ols_certificate() { echo "OLS CERTIFICATE $3"; }
            self_signed_apache() { TLS_STATE=self-signed; SCHEME=https; }; make_self_signed_certificate() { :; }
            nginx() { :; }; systemctl() { :; }; a2dissite() { :; }; panel_listen_http2() { :; }; nginx_without_ipv6() { :; }
            WANT_SSL=1; DOMAIN=""; ADMIN_EMAIL=""; LOG_FILE='.escapeshellarg($root.'/install.log').'; PANEL_SLUG=panel; APP_DIR=/var/www/panel
            DASHED_IP=203-0-113-5; SINGLE_HOST=0; SAVED_PANEL_HOST=""; WEB_SERVER='.$webServer.'
            wildcard_dns_names nip.io
            EXTRA_HOST=x0a1b2c3d.203-0-113-5.nip.io
            '.$set.'
            '.($webServer === 'openlitespeed' ? 'configure_tls_ols' : 'configure_tls').'
            echo "END $TLS_STATE $SCHEME $PANEL_HOST"');
    }

    it('issues for all three names and installs for the two real ones', function (string $webServer, string $plugin) {
        $run = panelCertRequest($webServer, ['']);
        $names = '--cert-name panel.203-0-113-5.nip.io -d panel.203-0-113-5.nip.io -d api.203-0-113-5.nip.io';

        expect($run['code'])->toBe(0, $run['out'])
            ->and($run['out'])->toContain("CERTBOT certonly {$plugin} --non-interactive --agree-tos {$names} -d x0a1b2c3d.203-0-113-5.nip.io --register-unsafely-without-email")
            ->and($run['out'])->toContain("CERTBOT install {$plugin} --non-interactive --redirect {$names}\n")
            ->and($run['out'])->toContain('END letsencrypt https panel.203-0-113-5.nip.io');
    })->with(['nginx' => ['nginx', '--nginx'], 'Apache' => ['apache', '--apache']]);

    it('issues for all three names on OpenLiteSpeed', function () {
        $run = panelCertRequest('openlitespeed', ['']);

        expect($run['code'])->toBe(0, $run['out'])
            ->and($run['out'])->toContain('CERTBOT certonly --webroot -w /var/www/panel/backend/public --non-interactive --agree-tos --cert-name panel.203-0-113-5.nip.io -d panel.203-0-113-5.nip.io -d api.203-0-113-5.nip.io -d x0a1b2c3d.203-0-113-5.nip.io')
            ->and($run['out'])->toMatch('#OLS CERTIFICATE .*/live/panel\.203-0-113-5\.nip\.io/fullchain\.pem#');
    });

    it('stays one certbot call with a domain of your own', function () {
        $run = panelCertRequest('nginx', [''], 'DOMAIN=panel.example.com; PANEL_HOST=$DOMAIN; API_HOST=$DOMAIN; COOKIE_DOMAIN=$DOMAIN; SINGLE_HOST=1; EXTRA_HOST=""');

        expect($run['code'])->toBe(0, $run['out'])
            ->and($run['out'])->toContain('CERTBOT --nginx --non-interactive --agree-tos --redirect -d panel.example.com --register-unsafely-without-email')
            ->and(substr_count($run['out'], 'CERTBOT'))->toBe(1);
    });

    it('falls back when the certificate cannot be put into the web server', function () {
        $run = panelCertRequest('nginx', [''], 'INSTALL_FAILS=1');

        expect($run['code'])->toBe(0, $run['out'])
            ->and($run['out'])->toContain('END self-signed https panel.203-0-113-5.nip.io');
    });

    it('takes sslip.io names when nip.io has no certificates left', function (string $webServer) {
        $run = panelCertRequest($webServer, [PANEL_CERT_REFUSED_NIP_IO, '']);

        expect($run['code'])->toBe(0, $run['out'])
            // Refused is refused: no second try with the same names.
            ->and($run['out'])->not->toContain('SLEPT')
            // The web server learns the new names before they are asked for.
            ->and($run['out'])->toMatch('/WEB SERVER panel\.203-0-113-5\.sslip\.io api\.203-0-113-5\.sslip\.io \[x[0-9a-f]{8}\.203-0-113-5\.sslip\.io\]\n(.*\n)*CERTBOT certonly .* -d panel\.203-0-113-5\.sslip\.io -d api\.203-0-113-5\.sslip\.io -d x[0-9a-f]{8}\.203-0-113-5\.sslip\.io/')
            ->and($run['out'])->toContain('END letsencrypt https panel.203-0-113-5.sslip.io');
    })->with(['nginx', 'apache', 'openlitespeed']);

    it('asks each service once, then falls back', function () {
        $run = panelCertRequest('nginx', [PANEL_CERT_REFUSED_NIP_IO, str_replace('nip.io', 'sslip.io', PANEL_CERT_REFUSED_NIP_IO)]);

        expect($run['code'])->toBe(0, $run['out'])
            ->and(substr_count($run['out'], 'CERTBOT certonly'))->toBe(2)
            ->and($run['out'])->toContain('END self-signed https panel.203-0-113-5.sslip.io');
    });

    it('never moves a panel that has its address, or one with its own domain', function (string $set, string $host) {
        $run = panelCertRequest('nginx', [PANEL_CERT_REFUSED_SET], $set);

        expect($run['code'])->toBe(0, $run['out'])
            ->and(substr_count($run['out'], 'CERTBOT'))->toBe(1)
            ->and($run['out'])->not->toContain('sslip.io')
            ->and($run['out'])->toContain('END self-signed https '.$host);
    })->with([
        'a re-run' => ['SAVED_PANEL_HOST=$PANEL_HOST', 'panel.203-0-113-5.nip.io'],
        '--domain under nip.io' => ['DOMAIN=me.203-0-113-5.nip.io; PANEL_HOST=$DOMAIN; API_HOST=$DOMAIN; COOKIE_DOMAIN=$DOMAIN; SINGLE_HOST=1; EXTRA_HOST=""', 'me.203-0-113-5.nip.io'],
    ]);

    it('asks again, three times at most, when Let\'s Encrypt did not get through', function () {
        $second = panelCertRequest('nginx', [PANEL_CERT_TIMEOUT, '']);
        $never = panelCertRequest('nginx', [PANEL_CERT_TIMEOUT, PANEL_CERT_TIMEOUT, PANEL_CERT_TIMEOUT, '']);

        expect($second['code'])->toBe(0, $second['out'])
            ->and($second['out'])->toContain('SLEPT 10')
            ->and($second['out'])->toContain('END letsencrypt https panel.203-0-113-5.nip.io')
            ->and($never['code'])->toBe(0, $never['out'])
            ->and(substr_count($never['out'], 'CERTBOT certonly'))->toBe(3)
            // The reason the customer can do something about, instead of a guess.
            ->and($never['out'])->toContain("warn: Let's Encrypt could not reach this server: open ports 80 and 443 in your provider's firewall")
            ->and($never['out'])->toContain('END self-signed https panel.203-0-113-5.nip.io');
    });
});

describe('which failures are worth another try', function () {
    it('does not wait for Ubuntu\'s updates to ask again after a refusal', function () {
        $run = panelCertBash(installerFunctions('certificates_used_up', 'certbot_failed_for_now', 'certbot_issue').'
            exec 9>&1
            certbot() { echo CERTBOT >&9; echo '.escapeshellarg(PANEL_CERT_REFUSED_NIP_IO).'; return 1; }
            package_manager_busy() { return 0; }; wait_for_apt_lock() { echo WAITED; }; sleep() { echo SLEPT; }
            progress_start() { :; }; progress_stop() { :; }; LOG_FILE=/dev/null
            certbot_issue certonly || echo "NOT ISSUED"');

        expect($run['out'])->toBe("CERTBOT\nNOT ISSUED");
    });

    it('tells them apart by certbot\'s last answer', function (string $answer, bool $again, bool $usedUp) {
        $run = panelCertBash(installerFunctions('certificates_used_up', 'certbot_failed_for_now').'
            CERTBOT_OUTPUT='.escapeshellarg($answer).'
            if certbot_failed_for_now; then echo AGAIN; fi
            if certificates_used_up; then echo USED-UP; fi
            echo done');

        expect($run['out'])->toBe(implode("\n", array_filter([$again ? 'AGAIN' : '', $usedUp ? 'USED-UP' : '', 'done'])));
    })->with([
        'a connection that timed out' => [PANEL_CERT_TIMEOUT, true, false],
        'a DNS answer that did not come' => ["  Type:   dns\n  Detail: DNS problem: query timed out looking up A for panel.203-0-113-5.nip.io", true, false],
        'a name that does not exist' => ["  Type:   dns\n  Detail: DNS problem: NXDOMAIN looking up A for panel.example.com - check that a DNS record exists for this domain", false, false],
        'Let\'s Encrypt busy' => ["An unexpected error occurred:\nService busy; retry later.", true, false],
        'no way to Let\'s Encrypt' => ["requests.exceptions.ConnectionError: HTTPSConnectionPool(host='acme-v02.api.letsencrypt.org', port=443): Max retries exceeded with url: /directory", true, false],
        'the wrong server behind the name' => ["  Type:   unauthorized\n  Detail: 203.0.113.9: Invalid response from http://panel.example.com/.well-known/acme-challenge/x: 404", false, false],
        'these names used up' => [PANEL_CERT_REFUSED_SET, false, true],
        'nip.io used up' => [PANEL_CERT_REFUSED_NIP_IO, false, true],
        'nothing' => ['', false, false],
    ]);
});
