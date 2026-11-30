<?php

// Adapted from marcw/rss-writer (MIT); see src/Rss/Writer/LICENSE.

namespace App\Rss\Writer\Extension\Core;

use Symfony\Component\Validator\Constraints as Assert;

final class Channel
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

    private array $extensions = [];
    private array $items = [];

    /**
     * @Assert\NotBlank
     */
    private ?string $description = null;

    private ?string $language = null;
    private ?string $copyright = null;
    private ?\DateTime $lastBuildDate = null;
    private ?string $generator = null;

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

    public function getExtensions(): array
    {
        return $this->extensions;
    }

    public function addExtension(object $extension): self
    {
        $this->extensions[] = $extension;

        return $this;
    }

    public function getItems(): array
    {
        return $this->items;
    }

    public function addItem(Item $item): self
    {
        $this->items[] = $item;

        return $this;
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

    public function setLanguage(?string $language): self
    {
        $this->language = $language;

        return $this;
    }

    public function getLanguage(): ?string
    {
        return $this->language;
    }

    public function setCopyright(?string $copyright): self
    {
        $this->copyright = $copyright;

        return $this;
    }

    public function getCopyright(): ?string
    {
        return $this->copyright;
    }

    public function setLastBuildDate(?\DateTime $lastBuildDate = null): self
    {
        $this->lastBuildDate = $lastBuildDate;

        return $this;
    }

    public function getLastBuildDate(): ?\DateTime
    {
        return $this->lastBuildDate;
    }

    public function setGenerator(?string $generator): self
    {
        $this->generator = $generator;

        return $this;
    }

    public function getGenerator(): ?string
    {
        return $this->generator;
    }
}
