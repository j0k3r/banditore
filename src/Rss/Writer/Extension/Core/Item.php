<?php

// Adapted from marcw/rss-writer (MIT); see src/Rss/Writer/LICENSE.

namespace App\Rss\Writer\Extension\Core;

use Symfony\Component\Validator\Constraints as Assert;

final class Item
{
    /**
     * @Assert\NotBlank
     */
    private ?string $title = null;

    /**
     * @Assert\NotBlank
     *
     * @Assert\Url
     */
    private ?string $link = null;

    /**
     * @Assert\NotBlank
     */
    private ?string $description = null;

    private ?Guid $guid = null;
    private ?\DateTime $pubDate = null;

    public function setTitle(?string $title): self
    {
        $this->title = $title;

        return $this;
    }

    public function getTitle(): ?string
    {
        return $this->title;
    }

    public function setLink(?string $link): self
    {
        $this->link = $link;

        return $this;
    }

    public function getLink(): ?string
    {
        return $this->link;
    }

    public function setDescription(?string $description): self
    {
        $this->description = $description;

        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setGuid(?Guid $guid = null): self
    {
        $this->guid = $guid;

        return $this;
    }

    public function getGuid(): ?Guid
    {
        return $this->guid;
    }

    public function setPubDate(?\DateTime $pubDate = null): self
    {
        $this->pubDate = $pubDate;

        return $this;
    }

    public function getPubDate(): ?\DateTime
    {
        return $this->pubDate;
    }
}
