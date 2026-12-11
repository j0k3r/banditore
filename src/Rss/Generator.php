<?php

namespace App\Rss;

use App\Entity\User;
use App\Rss\Writer\Extension\Atom\AtomLink;
use App\Rss\Writer\Extension\Core\Channel;
use App\Rss\Writer\Extension\Core\Guid;
use App\Rss\Writer\Extension\Core\Item;
use App\Webfeeds\Webfeeds;
use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerInterface;

/**
 * Generate the RSS for a user.
 */
class Generator
{
    public const CHANNEL_TITLE = 'New releases from starred repo of %USERNAME%';
    public const CHANNEL_DESCRIPTION = 'Here are all the new releases from all repos starred by %USERNAME%';
    private readonly HtmlSanitizerInterface $htmlSanitizer;

    public function __construct()
    {
        $this->htmlSanitizer = new HtmlSanitizer(
            (new HtmlSanitizerConfig())
                ->allowSafeElements()
                ->allowLinkSchemes(['http', 'https'])
                ->allowMediaSchemes(['http', 'https'])
                ->withMaxInputLength(200_000)
        );
    }

    /**
     * It will return the RSS for the given user with all the latests releases given.
     *
     * @param User   $user     User which require the RSS
     * @param array  $releases An array of releases information
     * @param string $feedUrl  The feed URL
     *
     * @return Channel Information to be dumped by `RssStreamedResponse` for example
     */
    public function generate(User $user, array $releases, $feedUrl)
    {
        $channel = new Channel();
        $channel->addExtension(
            new AtomLink()
                ->setRel('self')
                ->setHref($feedUrl)
                ->setType('application/rss+xml')
        );
        $channel->addExtension(
            new AtomLink()
                ->setRel('hub')
                ->setHref('http://pubsubhubbub.appspot.com/')
        );
        $channel->addExtension(
            new Webfeeds()
                ->setLogo($user->getAvatar())
                ->setIcon($user->getAvatar())
                ->setAccentColor('10556B')
        );
        $channel->setTitle(str_replace('%USERNAME%', $user->getUsername(), self::CHANNEL_TITLE))
            ->setLink($feedUrl)
            ->setDescription(str_replace('%USERNAME%', $user->getUsername(), self::CHANNEL_DESCRIPTION))
            ->setLanguage('en')
            ->setCopyright('(c) ' . new \DateTime()->format('Y') . ' banditore')
            ->setLastBuildDate(isset($releases[0]) ? $releases[0]['createdAt'] : new \DateTime())
            ->setGenerator('banditore');

        foreach ($releases as $release) {
            // Build the repository header separately so sanitizing external HTML cannot normalize our markup.
            $fullName = $this->escape((string) $release['fullName']);
            $homepage = $this->safeUrl($release['homepage']);
            $avatar = $this->safeUrl($release['ownerAvatar']);
            $repoHome = null !== $homepage ? '(<a href="' . $homepage . '">' . $homepage . '</a>)' : '';
            $repoLanguage = $release['language'] ? '<p>#' . $this->escape((string) $release['language']) . '</p>' : '';
            $repoImage = null !== $avatar ? '<img src="' . $avatar . '&amp;s=140" alt="' . $fullName . '" title="' . $fullName . '" />' : '';
            $repoInformation = '<table>
               <tr>
                  <td>
                     <a href="https://github.com/' . $fullName . '">
                        ' . $repoImage . '
                     </a>
                  </td>
                  <td>
                     <b><a href="https://github.com/' . $fullName . '">' . $fullName . '</a></b>
                     ' . $repoHome . '<br/>
                     ' . $this->htmlSanitizer->sanitize((string) $release['description']) . '<br/>
                     ' . $repoLanguage . '
                  </td>
               </tr>
            </table>
            <hr/>';

            $item = new Item();
            $item->setTitle($release['fullName'] . ' ' . $release['tagName'])
                ->setLink('https://github.com/' . $release['fullName'] . '/releases/' . urlencode((string) $release['tagName']))
                ->setDescription($repoInformation . $this->htmlSanitizer->sanitize((string) $release['body']))
                ->setPubDate($release['createdAt'])
                ->setGuid(new Guid()->setIsPermaLink(true)->setGuid('https://github.com/' . $release['fullName'] . '/releases/' . urlencode((string) $release['tagName'])))
            ;
            $channel->addItem($item);
        }

        return $channel;
    }

    private function escape(string $value): string
    {
        return htmlspecialchars($value, \ENT_QUOTES | \ENT_SUBSTITUTE | \ENT_HTML5, 'UTF-8');
    }

    private function safeUrl(?string $url): ?string
    {
        if (null === $url || false === filter_var($url, \FILTER_VALIDATE_URL)) {
            return null;
        }

        $scheme = strtolower((string) parse_url($url, \PHP_URL_SCHEME));

        return \in_array($scheme, ['http', 'https'], true) ? $this->escape($url) : null;
    }
}
