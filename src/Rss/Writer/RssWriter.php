<?php

// Adapted from marcw/rss-writer (MIT); see src/Rss/Writer/LICENSE.

namespace App\Rss\Writer;

use App\Rss\Writer\Extension\Core\Channel;

/**
 * RssWriter writes RSS feed.
 *
 * @author Marc Weistroff <marc@weistroff.net>
 */
class RssWriter
{
    private \XMLWriter $xmlWriter;

    /**
     * @var array<class-string, callable>
     */
    private array $writers = [];

    /**
     * @var array<string, string>
     */
    private array $namespaces = [];

    private bool $flushEarly = false;

    private bool $xmlIndent;

    private string $xmlIndentString;

    /**
     * @param array  $writers      An array of instances implementing WriterRegistererInterface
     * @param bool   $indent       Toggle indentation on/off
     * @param string $indentString Set string used for indenting
     */
    public function __construct(array $writers = [], bool $indent = false, string $indentString = ' ')
    {
        $this->xmlWriter = new \XMLWriter();
        $this->xmlWriter->openMemory();
        $this->xmlIndent = $indent;
        $this->xmlIndentString = $indentString;
        foreach ($writers as $writer) {
            $this->registerWriter($writer);
        }
    }

    /**
     * writeChannel writes a Core\Channel instance feed.
     *
     * @return string|int Similar to XMLWriter::flush
     *
     * @see http://php.net/manual/function.xmlwriter-flush.php
     */
    public function writeChannel(Channel $channel): string|int
    {
        $this->xmlWriter->setIndent($this->xmlIndent);
        $this->xmlWriter->setIndentString($this->xmlIndentString);

        $this->xmlWriter->startDocument();
        if ($this->flushEarly) {
            $this->xmlWriter->flush();
        }

        $this->xmlWriter->startElement('rss');
        foreach ($this->namespaces as $ns => $url) {
            $this->xmlWriter->writeAttribute(\sprintf('xmlns:%s', $ns), $url);
        }

        $this->xmlWriter->writeAttribute('version', '2.0');
        $this->writeObject($channel);
        $this->xmlWriter->endElement();

        return $this->xmlWriter->flush();
    }

    /**
     * writeObject will write the RSS representation of Object.
     *
     * @throws \LogicException if no writer can handle $object or if $object is not an object
     */
    public function writeObject(mixed $object): void
    {
        if (!\is_object($object)) {
            throw new \LogicException(\sprintf('%s::%s expects an object. %s given.', __CLASS__, __METHOD__, \gettype($object)));
        }

        $fqcn = $object::class;
        if (!isset($this->writers[$fqcn])) {
            throw new \LogicException(\sprintf('No writer found for class %s', $fqcn));
        }

        \call_user_func($this->writers[$fqcn], $this, $object);

        if ($this->flushEarly) {
            $this->xmlWriter->flush();
        }
    }

    /**
     * getXmlWriter returns the instance of XmlWriter used.
     */
    public function getXmlWriter(): \XMLWriter
    {
        return $this->xmlWriter;
    }

    /**
     * If passed true, this instance will flush it's content as soon as
     * possible. Should not be set to true if XMLWriter is used for in-memory
     * writing.
     */
    public function setFlushEarly(bool $flushEarly): void
    {
        $this->flushEarly = $flushEarly;
    }

    /**
     * registerWriter registers a new Writer in the RssWriter instance.
     */
    private function registerWriter(WriterRegistererInterface $writer): void
    {
        $this->writers = array_merge($this->writers, $writer->getRegisteredWriters());
        $this->namespaces = array_merge($this->namespaces, $writer->getRegisteredNamespaces());
    }
}
