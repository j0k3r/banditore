<?php

namespace App\Tests\Cache;

use App\Cache\PredisCachePool;
use Cache\Adapter\Common\CacheItem;
use PHPUnit\Framework\TestCase;
use Predis\ClientInterface;
use Predis\Response\Status;

class PredisCachePoolTest extends TestCase
{
    public function testTaggedItemRoundTrip(): void
    {
        $stored = null;
        $cache = $this->createMock(ClientInterface::class);
        $cache->expects($this->exactly(6))
            ->method('__call')
            ->willReturnCallback(static function (string $command, array $arguments) use (&$stored) {
                if ('get' === $command) {
                    return 'item' === $arguments[0] ? $stored : serialize([true, 'generation', [], null]);
                }
                if ('set' === $command) {
                    self::assertSame('item', $arguments[0]);
                    $stored = $arguments[1];

                    return new Status('OK');
                }

                self::assertSame('lpush', $command);
                self::assertSame('item', $arguments[1]);

                return 1;
            });

        $pool = new PredisCachePool($cache);
        $item = new CacheItem('item', true, 'value');
        $item->setTags(['tag']);

        self::assertTrue($pool->save($item));
        self::assertSame([true, 'value', [['tag', 'generation']], null], unserialize($stored));
        $fetched = $pool->getItem('item');
        self::assertTrue($fetched->isHit());
        self::assertSame('value', $fetched->get());
        self::assertSame(['tag' => 'tag'], $fetched->getPreviousTags());
    }

    public function testDeletingTaggedItemAcceptsAnAlreadyEmptyTagList(): void
    {
        $cache = $this->createMock(ClientInterface::class);
        $cache->expects($this->exactly(5))
            ->method('__call')
            ->willReturnCallback(static function (string $command, array $arguments) {
                if ('get' === $command) {
                    return 'item' === $arguments[0]
                        ? serialize([true, 'value', [['tag', 'generation']], null])
                        : serialize([true, 'generation', [], null]);
                }
                if ('del' === $command) {
                    return 1;
                }

                self::assertSame('lrem', $command);
                self::assertSame([0, 'item'], \array_slice($arguments, 1));

                return 0;
            });

        self::assertTrue(new PredisCachePool($cache)->deleteItem('item'));
    }

    public function testInvalidatingAnUnusedTagSucceeds(): void
    {
        $cache = $this->createMock(ClientInterface::class);
        $cache->expects($this->exactly(3))
            ->method('__call')
            ->willReturnCallback(static function (string $command) {
                if ('lrange' === $command) {
                    return [];
                }

                self::assertSame('del', $command);

                return 0;
            });

        self::assertTrue(new PredisCachePool($cache)->invalidateTag('tag'));
    }
}
