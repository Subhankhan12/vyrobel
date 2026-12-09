<?php

declare(strict_types=1);

namespace App\Services\Push;

use App\Models\PushSubscription;
use App\Support\Push\PushEndpoint;
use App\Support\Push\WebPushConfig;
use GuzzleHttp\Client as GuzzleClient;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;
use Psr\Http\Client\ClientInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Release 2 · B — the real {@see PushSender}: the payload encrypted to the device's own keys (aes128gcm), signed with the site's
 * VAPID keys, POSTed to the browser's push service (minishlink/web-push). The push service can neither read nor change it.
 *
 * ⚠️ It refuses, rather than sends, when push is not set up or the address is not a browser push service ({@see PushEndpoint} —
 *    the request-forgery wall, checked again here). The HTTP client never follows a redirect and gives up after 10 seconds.
 * ⚠️ It never throws for one device's failure: a failure comes back as a {@see PushSendResult} (HTTP status or the kind of
 *    error), so one dead device cannot stop the others.
 */
final class WebPushSender implements PushSender
{
    /** How long a push service keeps a message for a device that is offline: a day. Older than that, it is old news. */
    private const TTL_SECONDS = 86400;

    private ?WebPush $client = null;

    /** @param  ClientInterface|null  $http  the HTTP client — the default one below; a test hands in its own to read the request */
    public function __construct(private readonly ?ClientInterface $http = null) {}

    public function send(PushSubscription $device, string $payload): PushSendResult
    {
        if (! WebPushConfig::ready()) {
            return new PushSendResult(false, false, 'push is not set up');
        }
        if (! PushEndpoint::allowed($device->endpoint)) {
            return new PushSendResult(false, true, 'not a browser push service');
        }

        try {
            $report = $this->client()->sendOneNotification(
                new Subscription($device->endpoint, $device->public_key, $device->auth_token, $device->content_encoding),
                $payload,
            );
        } catch (Throwable $e) {
            return new PushSendResult(false, false, class_basename($e));
        }

        $status = $report->getResponse()?->getStatusCode();
        if ($report->isSuccess()) {
            return new PushSendResult(true);
        }

        return new PushSendResult(false, $report->isSubscriptionExpired(), $status !== null ? 'HTTP '.$status : 'no answer');
    }

    private function client(): WebPush
    {
        return $this->client ??= new WebPush(
            ['VAPID' => [
                'subject' => WebPushConfig::subject(),
                'publicKey' => WebPushConfig::publicKey(),
                'privateKey' => WebPushConfig::privateKey(),
            ]],
            ['TTL' => self::TTL_SECONDS],
            $this->http ?? new GuzzleClient(['timeout' => 10, 'connect_timeout' => 5, 'allow_redirects' => false, 'http_errors' => false]),
            // ⚠️ A LOGGER, so the library's requirement check LOGS instead of calling trigger_error(): with neither gmp nor bcmath
            //    it raises an E_USER_NOTICE ("highly recommended … GMP or BCMath"), which Laravel turns into an ErrorException —
            //    every send then failed with 'ErrorException'. 🔬 2026-12-09: GitHub's image has neither and the real-sender test
            //    failed there only; this Mac and production have both. Slower maths is fine; a push that never leaves is not.
            logger: app(LoggerInterface::class),
        );
    }
}
