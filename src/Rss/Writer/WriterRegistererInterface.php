<?php

// Adapted from marcw/rss-writer (MIT); see src/Rss/Writer/LICENSE.

namespace App\Rss\Writer;

interface WriterRegistererInterface
{
    /**
     * @return array<class-string, callable>
     */
    public function getRegisteredWriters(): array;

    /**
     * @return array<string, string>
     */
    public function getRegisteredNamespaces(): array;
}
