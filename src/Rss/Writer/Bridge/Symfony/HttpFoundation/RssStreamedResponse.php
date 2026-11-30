<?php

// Adapted from marcw/rss-writer (MIT); see src/Rss/Writer/LICENSE.

namespace App\Rss\Writer\Bridge\Symfony\HttpFoundation;

use App\Rss\Writer\Extension\Core\Channel;
use App\Rss\Writer\RssWriter;
use Symfony\Component\HttpFoundation\Response;

class RssStreamedResponse extends Response
{
    protected Channel $channel;
    protected RssWriter $rssWriter;
    protected bool $streamed = false;

    public function __construct(Channel $channel, RssWriter $rssWriter)
    {
        parent::__construct(null, 200, ['Content-Type' => 'application/rss+xml']);

        $this->channel = $channel;
        $this->rssWriter = $rssWriter;

        $this->rssWriter->setFlushEarly(true);
        $this->rssWriter->getXmlWriter()->openUri('php://output');
    }

    /**
     * {@inheritdoc}
     *
     * This method only sends the content once.
     */
    public function sendContent(): static
    {
        if ($this->streamed) {
            return $this;
        }

        $this->streamed = true;
        $this->rssWriter->writeChannel($this->channel);

        return $this;
    }

    public function getContent(): string|false
    {
        return false;
    }
}
