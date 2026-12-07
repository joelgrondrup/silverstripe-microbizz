<?php

namespace JoelGrondrup\Microbizz;

use Psr\SimpleCache\CacheInterface;
use SilverStripe\Core\Config\Configurable;
use SilverStripe\Core\Injector\Injector;

/**
 * Who may call the routes Microbizz calls (MicrobizzController).
 *
 * Webhooks: only from the addresses in allowed_webhook_sources (IPs or host
 * names). Empty means anyone, as before; set it in the project's config.
 *
 * Negotiate: overwrites an application's endpoint, contract and access token,
 * and every API call sends the username and password to that endpoint. So it
 * is only accepted while an administrator has just started an activation in
 * the CMS, and only for an https endpoint on microbizz.dk.
 */
class MicrobizzSecurity
{
    use Configurable;

    /** IPs and/or host names Microbizz sends webhooks from. Empty: anyone. */
    private static array $allowed_webhook_sources = [];

    /** How long after an administrator starts an activation negotiate is accepted. */
    private static int $activation_window_seconds = 1800;

    /** Endpoints must be https on this domain or a subdomain of it. */
    private static string $endpoint_domain = 'microbizz.dk';

    public static function isAllowedWebhookSource(?string $ip): bool
    {
        $sources = (array) self::config()->get('allowed_webhook_sources');

        if (!$sources) {
            return true;
        }

        if (!$ip) {
            return false;
        }

        foreach ($sources as $source) {
            $source = trim((string) $source);

            if ($source === $ip) {
                return true;
            }

            if ($source !== '' && !filter_var($source, FILTER_VALIDATE_IP)) {
                $addresses = @gethostbynamel($source) ?: [];

                if (in_array($ip, $addresses, true)) {
                    return true;
                }
            }
        }

        return false;
    }

    public static function isMicrobizzEndpoint($url): bool
    {
        $parts = parse_url(trim((string) $url));
        $host = strtolower($parts['host'] ?? '');
        $domain = strtolower(self::config()->get('endpoint_domain'));

        return ($parts['scheme'] ?? '') === 'https'
            && empty($parts['user']) && empty($parts['pass']) && empty($parts['port'])
            && ($host === $domain || str_ends_with($host, '.' . $domain));
    }

    public static function markActivationPending(int $applicationId): void
    {
        self::cache()->set(self::key($applicationId), time(), (int) self::config()->get('activation_window_seconds'));
    }

    public static function isActivationPending(int $applicationId): bool
    {
        $startedAt = (int) self::cache()->get(self::key($applicationId), 0);

        return $startedAt > 0 && time() - $startedAt <= (int) self::config()->get('activation_window_seconds');
    }

    public static function clearActivationPending(int $applicationId): void
    {
        self::cache()->delete(self::key($applicationId));
    }

    private static function key(int $applicationId): string
    {
        return 'activation' . $applicationId;
    }

    private static function cache(): CacheInterface
    {
        return Injector::inst()->get(CacheInterface::class . '.microbizzActivation');
    }
}
