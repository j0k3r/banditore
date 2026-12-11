<?php

namespace App\Tests\EventSubscriber;

use App\EventSubscriber\RequestRateLimiterSubscriber;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\RateLimiter\LimiterInterface;
use Symfony\Component\RateLimiter\RateLimit;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

class RequestRateLimiterSubscriberTest extends TestCase
{
    public function testOauthRequestConsumesOauthLimiter(): void
    {
        $oauthLimiter = $this->createLimiterFactory('127.0.0.1', new RateLimit(9, new \DateTimeImmutable('+1 minute'), true, 10));
        $publicApiLimiter = $this->createMock(RateLimiterFactoryInterface::class);
        $publicApiLimiter->expects($this->never())->method('create');

        (new RequestRateLimiterSubscriber($oauthLimiter, $publicApiLimiter))($this->createEvent('github_connect'));

        $this->addToAssertionCount(1);
    }

    public function testPublicRequestConsumesPublicLimiter(): void
    {
        $oauthLimiter = $this->createMock(RateLimiterFactoryInterface::class);
        $oauthLimiter->expects($this->never())->method('create');
        $publicApiLimiter = $this->createLimiterFactory('127.0.0.1', new RateLimit(59, new \DateTimeImmutable('+1 minute'), true, 60));

        (new RequestRateLimiterSubscriber($oauthLimiter, $publicApiLimiter))($this->createEvent('rss_user'));

        $this->addToAssertionCount(1);
    }

    public function testRejectedRequestReturns429WithRetryAfter(): void
    {
        $oauthLimiter = $this->createLimiterFactory('127.0.0.1', new RateLimit(0, new \DateTimeImmutable('+42 seconds'), false, 10));

        try {
            (new RequestRateLimiterSubscriber($oauthLimiter, $this->createStub(RateLimiterFactoryInterface::class)))($this->createEvent('github_callback'));
            $this->fail('A rejected request should not continue.');
        } catch (TooManyRequestsHttpException $exception) {
            $this->assertSame(429, $exception->getStatusCode());
            $this->assertGreaterThanOrEqual(41, (int) $exception->getHeaders()['Retry-After']);
        }
    }

    private function createLimiterFactory(string $clientIp, RateLimit $rateLimit): RateLimiterFactoryInterface
    {
        $limiter = $this->createMock(LimiterInterface::class);
        $limiter->expects($this->once())->method('consume')->willReturn($rateLimit);

        $factory = $this->createMock(RateLimiterFactoryInterface::class);
        $factory->expects($this->once())->method('create')->with($clientIp)->willReturn($limiter);

        return $factory;
    }

    private function createEvent(string $route): RequestEvent
    {
        $request = new Request([], [], ['_route' => $route], [], [], ['REMOTE_ADDR' => '127.0.0.1']);

        return new RequestEvent($this->createStub(HttpKernelInterface::class), $request, HttpKernelInterface::MAIN_REQUEST);
    }
}
