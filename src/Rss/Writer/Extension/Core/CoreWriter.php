<?php

// Adapted from marcw/rss-writer (MIT); see src/Rss/Writer/LICENSE.

namespace App\Rss\Writer\Extension\Core;

use App\Rss\Writer\RssWriter;
use App\Rss\Writer\WriterRegistererInterface;

class CoreWriter implements WriterRegistererInterface
{
    public function getRegisteredWriters(): array
    {
        return [
            Channel::class => $this->writeChannel(...),
            Item::class => $this->writeItem(...),
        ];
    }

    public function getRegisteredNamespaces(): array
    {
        return [];
    }

    public function writeChannel(RssWriter $rssWriter, Channel $channel): void
    {
        $writer = $rssWriter->getXmlWriter();
        $writer->startElement('channel');

        $writer->startElement('title');
        $writer->writeCdata($channel->getTitle());
        $writer->endElement();

        $writer->writeElement('link', $channel->getLink());

        $writer->startElement('description');
        $writer->writeCdata($channel->getDescription());
        $writer->endElement();

        if ($channel->getLanguage()) {
            $writer->writeElement('language', $channel->getLanguage());
        }

        if ($channel->getCopyright()) {
            $writer->startElement('copyright');
            $writer->writeCdata($channel->getCopyright());
            $writer->endElement();
        }

        if ($channel->getLastBuildDate()) {
            $writer->writeElement('lastBuildDate', $channel->getLastBuildDate()->format('r'));
        }

        if ($channel->getGenerator()) {
            $writer->startElement('generator');
            $writer->writeCdata($channel->getGenerator());
            $writer->endElement();
        }

        foreach ($channel->getExtensions() as $extension) {
            $rssWriter->writeObject($extension);
        }

        foreach ($channel->getItems() as $item) {
            $rssWriter->writeObject($item);
        }

        $writer->endElement();
    }

    public function writeItem(RssWriter $rssWriter, Item $item): void
    {
        $writer = $rssWriter->getXmlWriter();
        $writer->startElement('item');

        $writer->startElement('title');
        $writer->writeCdata($item->getTitle());
        $writer->endElement();

        $writer->writeElement('link', $item->getLink());

        $writer->startElement('description');
        $writer->writeCdata($item->getDescription());
        $writer->endElement();

        if ($item->getGuid()) {
            $writer->startElement('guid');
            if (!$item->getGuid()->getIsPermaLink()) {
                $writer->writeAttribute('isPermaLink', 'false');
            }
            $writer->writeCdata($item->getGuid()->getGuid());
            $writer->endElement();
        }

        if ($item->getPubDate()) {
            $writer->writeElement('pubDate', $item->getPubDate()->format('r'));
        }

        $writer->endElement();
    }
}
