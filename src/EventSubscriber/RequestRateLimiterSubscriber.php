<?php

namespace App\EventSubscriber;

use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

#[AsEventListener(event: KernelEvents::REQUEST, priority: 10)]
final class RequestRateLimiterSubscriber
{
    public function __construct(
        #[Target('oauth')]
        private readonly RateLimiterFactoryInterface $oauthLimiter,
        #[Target('public_api')]
        private readonly RateLimiterFactoryInterface $publicApiLimiter,
    ) {
    }

    public function __invoke(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $limiter = match ($event->getRequest()->attributes->get('_route')) {
            'github_connect', 'github_callback' => $this->oauthLimiter,
            'status', 'stats', 'rss_user' => $this->publicApiLimiter,
            default => null,
        };
        if (null === $limiter) {
            return;
        }

        $rateLimit = $limiter->create($event->getRequest()->getClientIp() ?? 'unknown')->consume();
        if (!$rateLimit->isAccepted()) {
            $retryAfter = max(1, $rateLimit->getRetryAfter()->getTimestamp() - time());

            throw new TooManyRequestsHttpException($retryAfter, 'Too many requests.');
        }
    }
}
