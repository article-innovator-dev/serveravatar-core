<?php

namespace App\Services\Server\Applications;

use App\Exceptions\Server\Application\ProvisioningFailedException;
use App\Models\Application;
use App\Services\Server\ServerOps;
use App\Services\Server\ServerOpsResult;
use Illuminate\Support\Str;

/**
 * A Redis login of its own for a site that needs Redis (the Reseller Panel's queue and Horizon).
 *
 * Never the server's password: Redis holds this panel's sessions and queue, whose jobs carry
 * passwords and are run by the panel. This user reaches only the keys and channels under its own
 * prefix, may not list, flush or configure anything, and keeps working when the server's password
 * changes.
 */
class ApplicationRedisUser
{
    /** Redis before 6.2 (Ubuntu 22.04 has 6.0) has no channel rules and refuses the whole command for one. */
    private const NO_CHANNEL_RULES = "/Error in ACL SETUSER modifier '(resetchannels|&)/";

    public function __construct(private ServerOps $serverOps) {}

    public static function username(Application $application): string
    {
        return 'site_app'.$application->id;
    }

    /** Every key and channel of the site starts with this. */
    public static function prefix(Application $application): string
    {
        return self::username($application).':';
    }

    /**
     * Create the user, or give an existing one a new password (Retry setup).
     *
     * @return array{host: string, port: int, username: string, password: string, prefix: string}
     *
     * @throws ProvisioningFailedException
     */
    public function create(Application $application): array
    {
        $password = Str::random(40);

        $result = $this->setUser($application, $password, channels: true);

        if (preg_match(self::NO_CHANNEL_RULES, $result->output()) === 1) {
            $result = $this->setUser($application, $password, channels: false);
        }

        $this->must($result);
        $this->must($this->save($application));

        return [
            'host' => (string) config('database.redis.default.host', '127.0.0.1'),
            'port' => (int) config('database.redis.default.port', 6379),
            'username' => self::username($application),
            'password' => $password,
            'prefix' => self::prefix($application),
        ];
    }

    /** Best effort: Redis may be stopped or gone, and the site is deleted all the same. */
    public function remove(Application $application): void
    {
        if ($this->failed($this->redis($application, ['ACL', 'DELUSER', self::username($application)]))) {
            return;
        }

        $this->redis($application, ['EVAL', <<<'LUA'
            local cursor = '0'
            repeat
                local page = redis.call('SCAN', cursor, 'MATCH', ARGV[1], 'COUNT', 500)
                cursor = page[1]
                for _, key in ipairs(page[2]) do redis.call('DEL', key) end
            until cursor == '0'
            return 1
            LUA, '0', self::prefix($application).'*']);

        $this->save($application);
    }

    private function setUser(Application $application, string $password, bool $channels): ServerOpsResult
    {
        $prefix = self::prefix($application);

        return $this->redis($application, [
            'ACL', 'SETUSER', self::username($application), 'reset', 'on',
            '~'.$prefix.'*', ...($channels ? ['resetchannels', '&'.$prefix.'*'] : []),
            '+@all', '-@admin', '-@dangerous', '-scan', '+info', '+client|setname', '+client|getname',
        ], lastArgument: '>'.$password);
    }

    /** Kept over a restart of Redis: in its ACL file when it uses one, else in redis.conf. */
    private function save(Application $application): ServerOpsResult
    {
        $saved = $this->redis($application, ['ACL', 'SAVE']);

        return $this->failed($saved) ? $this->redis($application, ['CONFIG', 'REWRITE']) : $saved;
    }

    /**
     * @param  array<int, string>  $command
     * @param  string|null  $lastArgument  sent on stdin (`-x`), so it is never in `ps`
     */
    private function redis(Application $application, array $command, ?string $lastArgument = null): ServerOpsResult
    {
        $password = (string) config('database.redis.default.password');

        return $this->serverOps->run(
            [
                (string) config('server.redis_cli', '/usr/bin/redis-cli'),
                '-h', (string) config('database.redis.default.host', '127.0.0.1'),
                '-p', (string) config('database.redis.default.port', 6379),
                ...($lastArgument === null ? [] : ['-x']),
                ...$command,
            ],
            ['feature' => 'application', 'op' => 'installer.redis_access', 'application' => $application->id],
            input: $lastArgument,
            env: $password === '' || $password === 'null' ? [] : ['REDISCLI_AUTH' => $password],
        );
    }

    /** redis-cli exits 0 when Redis answers with an error, so the answer is read too. */
    private function failed(ServerOpsResult $result): bool
    {
        return $result->failed() || preg_match('/^(ERR|NOAUTH|WRONGPASS|NOPERM|LOADING|MISCONF|READONLY)\b/', ltrim($result->output())) === 1;
    }

    private function must(ServerOpsResult $result): void
    {
        if ($this->failed($result)) {
            throw new ProvisioningFailedException('redis_access', $result->reference, 'redis_unavailable');
        }
    }
}
