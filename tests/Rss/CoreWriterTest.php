<?php

namespace App\Tests\Rss;

use App\Rss\Writer\Extension\Core\Channel;
use App\Rss\Writer\Extension\Core\CoreWriter;
use App\Rss\Writer\Extension\Core\Guid;
use App\Rss\Writer\Extension\Core\Item;
use App\Rss\Writer\RssWriter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class CoreWriterTest extends TestCase
{
    public function testWritesXmlWithoutOptionalMetadata(): void
    {
        $item = new Item()
            ->setTitle('Version é & <2>')
            ->setLink('https://example.org/release?a=1&b=2')
            ->setDescription('<p>Notes & corrections 🚀</p>');
        $channel = new Channel()
            ->setTitle('Releases & <notes>')
            ->setLink('https://example.org/feed?a=1&b=2')
            ->setDescription('<p>All releases</p>')
            ->addItem($item);
        $writer = new RssWriter([new CoreWriter()]);

        $this->assertSame(
            '<?xml version="1.0"?>' . "\n"
            . '<rss version="2.0"><channel>'
            . '<title><![CDATA[Releases & <notes>]]></title>'
            . '<link>https://example.org/feed?a=1&amp;b=2</link>'
            . '<description><![CDATA[<p>All releases</p>]]></description>'
            . '<item><title><![CDATA[Version é & <2>]]></title>'
            . '<link>https://example.org/release?a=1&amp;b=2</link>'
            . '<description><![CDATA[<p>Notes & corrections 🚀</p>]]></description>'
            . '</item></channel></rss>',
            $writer->writeChannel($channel)
        );
    }

    public static function guidTypes(): iterable
    {
        yield 'permalink uses the RSS default' => [true, ''];
        yield 'opaque identifier is explicitly marked' => [false, ' isPermaLink="false"'];
    }

    #[DataProvider('guidTypes')]
    public function testPreservesGuidValueAndPermalinkSemantics(bool $isPermaLink, string $attribute): void
    {
        $guid = 'https://example.org/release?a=1&b=2';
        $item = new Item()
            ->setTitle('Release')
            ->setLink('https://example.org/release')
            ->setDescription('Notes')
            ->setGuid(new Guid()->setGuid($guid)->setIsPermaLink($isPermaLink));
        $writer = new RssWriter([new CoreWriter()]);

        $writer->writeObject($item);

        $this->assertSame(
            '<item><title><![CDATA[Release]]></title><link>https://example.org/release</link>'
            . '<description><![CDATA[Notes]]></description>'
            . '<guid' . $attribute . '><![CDATA[' . $guid . ']]></guid></item>',
            $writer->getXmlWriter()->flush()
        );
    }
}
