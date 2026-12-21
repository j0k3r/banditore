<?php

// Adapted from marcw/rss-writer (MIT); see src/Rss/Writer/LICENSE.

namespace App\Rss\Writer\Extension\Atom;

use App\Rss\Writer\RssWriter;
use App\Rss\Writer\WriterRegistererInterface;

/**
 * AtomWriter.
 *
 * @author Marc Weistroff <marc@weistroff.net>
 */
class AtomWriter implements WriterRegistererInterface
{
    public function getRegisteredWriters(): array
    {
        return [
            AtomLink::class => $this->writeLink(...),
        ];
    }

    public function getRegisteredNamespaces(): array
    {
        return [
            'atom' => 'http://www.w3.org/2005/Atom',
        ];
    }

    public function writeLink(RssWriter $rssWriter, AtomLink $link): void
    {
        $writer = $rssWriter->getXmlWriter();

        $writer->startElement('atom:link');

        $writer->writeAttribute('href', $link->getHref());

        if ($link->getRel()) {
            $writer->writeAttribute('rel', $link->getRel());
        }

        if ($link->getType()) {
            $writer->writeAttribute('type', $link->getType());
        }

        $writer->endElement();
    }
}
