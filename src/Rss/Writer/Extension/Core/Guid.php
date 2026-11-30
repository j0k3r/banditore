<?php

// Adapted from marcw/rss-writer (MIT); see src/Rss/Writer/LICENSE.

namespace App\Rss\Writer\Extension\Core;

/**
 * Guid.
 *
 * @author Marc Weistroff <marc@weistroff.net>
 */
class Guid
{
    private ?bool $isPermaLink = null;
    private ?string $guid = null;

    public function setIsPermaLink(?bool $isPermaLink): self
    {
        $this->isPermaLink = $isPermaLink;

        return $this;
    }

    public function getIsPermaLink(): ?bool
    {
        return $this->isPermaLink;
    }

    public function setGuid(?string $guid): self
    {
        $this->guid = $guid;

        return $this;
    }

    public function getGuid(): ?string
    {
        return $this->guid;
    }
}
