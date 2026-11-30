<?php

// Adapted from marcw/rss-writer (MIT); see src/Rss/Writer/LICENSE.

namespace App\Rss\Writer\Extension\Atom;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * AtomLink.
 *
 * @author Marc Weistroff <marc@weistroff.net>
 *
 * @see http://www.rssboard.org/rss-profile#namespace-elements-atom-link
 */
class AtomLink
{
    /**
     * @Assert\NotBlank
     *
     * @Assert\Url
     */
    private ?string $href = null;

    /**
     * @Assert\Choice({"alternate", "enclosure", "related", "self", "via"})
     */
    private ?string $rel = null;
    private ?string $type = null;

    public function setRel(?string $rel): self
    {
        $this->rel = $rel;

        return $this;
    }

    public function getRel(): ?string
    {
        return $this->rel;
    }

    public function setHref(?string $href): self
    {
        $this->href = $href;

        return $this;
    }

    public function getHref(): ?string
    {
        return $this->href;
    }

    public function setType(?string $type): self
    {
        $this->type = $type;

        return $this;
    }

    public function getType(): ?string
    {
        return $this->type;
    }
}
