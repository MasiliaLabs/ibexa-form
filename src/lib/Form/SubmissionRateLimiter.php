<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\Form;

use LogicException;
use Masilia\IbexaFormBuilder\Settings\FormBuilderSettings;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\CacheStorage;

/**
 * How often a visitor may send a form. Nothing is limited unless the site says `rate_limit` (it needs symfony/rate-limiter): a
 * visitor is told apart by its address, and the limit is the one of the site the request is for.
 *
 * @internal
 */
final class SubmissionRateLimiter
{
    /** @var array<string, RateLimiterFactory> */
    private array $built = [];

    public function __construct(private readonly FormBuilderSettings $settings, private readonly ?CacheItemPoolInterface $cache = null)
    {
    }

    /** @return int|null The seconds to wait when the visitor has used its share; null when the submission may go on */
    public function check(Request $request): ?int
    {
        $rate = $this->settings->rateLimit();
        if ($rate === null) {
            return null;
        }
        if (!class_exists(RateLimiterFactory::class) || $this->cache === null) {
            throw new LogicException('masilia_ibexa_form_builder rate_limit needs symfony/rate-limiter: composer require symfony/rate-limiter');
        }

        $factory = $this->built[$rate['limit'].'|'.$rate['interval']] ??= new RateLimiterFactory(
            ['id' => 'masilia_form', 'policy' => 'sliding_window', 'limit' => $rate['limit'], 'interval' => $rate['interval']],
            new CacheStorage($this->cache),
        );

        $limit = $factory->create($request->getClientIp() ?? 'unknown')->consume();

        return $limit->isAccepted() ? null : max(1, $limit->getRetryAfter()->getTimestamp() - time());
    }
}
