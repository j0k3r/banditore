<?php

namespace App\Tests\Rss;

use App\Entity\User;
use App\Rss\Generator;
use App\Rss\Writer\Bridge\Symfony\HttpFoundation\RssStreamedResponse;
use App\Rss\Writer\Extension\Core\Channel;
use App\Rss\Writer\RssWriter;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

class WriterCompatibilityTest extends KernelTestCase
{
    public static function feeds(): iterable
    {
        yield 'empty feed' => ['empty'];
        yield 'release without optional metadata' => ['minimal'];
        yield 'multiple releases, HTML, Unicode and escaped URLs' => ['rich'];
    }

    #[DataProvider('feeds')]
    public function testXmlMatchesFork(string $scenario): void
    {
        $xml = self::createWriter()->writeChannel(self::createChannel($scenario));

        $this->assertSame(file_get_contents(__DIR__ . '/fixtures/' . $scenario . '.xml'), $xml);
        $this->assertIsString($xml);
        $this->assertNotFalse(simplexml_load_string($xml));
    }

    #[DataProvider('feeds')]
    public function testStreamingMatchesFork(string $scenario): void
    {
        $response = new RssStreamedResponse(self::createChannel($scenario), self::createWriter());

        $this->assertSame('application/rss+xml', $response->headers->get('Content-Type'));
        $this->assertSame(200, $response->getStatusCode());
        $this->assertFalse($response->getContent());

        ob_start();
        try {
            $this->assertSame($response, $response->sendContent());
            $this->assertSame($response, $response->sendContent());
            $xml = ob_get_contents();
        } finally {
            ob_end_clean();
        }

        $this->assertSame(file_get_contents(__DIR__ . '/fixtures/' . $scenario . '.xml'), $xml);
    }

    private static function createWriter(): RssWriter
    {
        return self::getContainer()->get(RssWriter::class);
    }

    private static function createChannel(string $scenario): Channel
    {
        $user = new User();
        $user->setUsername('alice & bob <é> 🚀');
        $user->setAvatar('minimal' === $scenario ? null : 'https://example.org/avatar.png?size=140&v=2');

        $release = [
            'homepage' => null,
            'language' => null,
            'ownerAvatar' => 'https://example.org/avatar.png?v=1',
            'fullName' => 'acme/project',
            'description' => null,
            'tagName' => 'v1.0.0',
            'body' => '',
            'createdAt' => new \DateTime('2024-02-29T12:34:56+02:00'),
        ];
        $releases = match ($scenario) {
            'empty' => [],
            'minimal' => [$release],
            'rich' => [
                array_replace($release, [
                    'homepage' => 'https://example.org/?a=1&b=2',
                    'language' => 'C++',
                    'description' => 'Un projet <b>utile</b> & Unicode : été 🚀',
                    'tagName' => 'release/v2.0+rc 1',
                    'body' => '<h2>What’s new?</h2><p>A &amp; B, <code>&lt;tag&gt;</code></p>',
                ]),
                array_replace($release, [
                    'fullName' => 'other/repo',
                    'tagName' => 'v1.0.0-beta.1',
                    'createdAt' => new \DateTime('2024-02-28T01:02:03-05:00'),
                ]),
            ],
            default => throw new \InvalidArgumentException('Unknown feed scenario: ' . $scenario),
        };

        $channel = new Generator()->generate($user, $releases, 'https://bandito.re/example.atom?a=1&b=2');
        // Only clock-dependent fields are fixed; snapshots come from the original fork.
        $channel->setCopyright('(c) 2024 banditore');
        if ('empty' === $scenario) {
            $channel->setLastBuildDate(new \DateTime('2024-02-29T12:34:56+02:00'));
        }

        return $channel;
    }
}
