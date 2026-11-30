<?php

namespace App\Tests\Rss;

use App\Rss\Writer\RssWriter;
use PHPUnit\Framework\TestCase;

class RssWriterTest extends TestCase
{
    public function testRejectsNonObjects(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessageIsOrContains('expects an object. string given.');

        new RssWriter()->writeObject('not an object');
    }

    public function testRejectsObjectsWithoutARegisteredWriter(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessageIs('No writer found for class stdClass');

        new RssWriter()->writeObject(new \stdClass());
    }
}
