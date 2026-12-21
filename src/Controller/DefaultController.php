<?php

namespace App\Controller;

use App\Entity\User;
use App\Pagination\Exception\InvalidPageNumberException;
use App\Pagination\Paginator;
use App\Repository\RepoRepository;
use App\Repository\StarRepository;
use App\Repository\UserRepository;
use App\Repository\VersionRepository;
use App\Rss\Generator;
use App\Rss\Writer\Bridge\Symfony\HttpFoundation\RssStreamedResponse;
use App\Rss\Writer\RssWriter;
use Doctrine\ORM\EntityManagerInterface;
use KnpU\OAuth2ClientBundle\Client\ClientRegistry;
use Predis\Client as RedisClient;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;

class DefaultController extends AbstractController
{
    private const int MAX_DASHBOARD_PAGE = 1000;

    public function __construct(private readonly VersionRepository $repoVersion, private readonly int $diffInterval, private readonly RedisClient $redis, private readonly Security $security)
    {
    }

    #[Route(path: '/', name: 'homepage')]
    public function indexAction(): Response
    {
        if ($this->security->isGranted('IS_AUTHENTICATED_FULLY')) {
            return $this->redirectToRoute('dashboard');
        }

        return $this->render('default/index.html.twig');
    }

    #[Route(path: '/status', name: 'status')]
    public function statusAction(): Response
    {
        $latest = $this->repoVersion->findLatest();

        if (null === $latest) {
            return $this->json([]);
        }

        $diff = new \DateTime()->getTimestamp() - $latest['createdAt']->getTimestamp();

        return $this->json([
            'latest' => $latest['createdAt'],
            'diff' => $diff,
            'is_fresh' => $diff / 60 < $this->diffInterval,
        ]);
    }

    #[Route(path: '/dashboard', name: 'dashboard')]
    public function dashboardAction(Request $request, Paginator $paginator): Response
    {
        if (!$this->security->isGranted('IS_AUTHENTICATED_FULLY')) {
            return $this->redirectToRoute('homepage');
        }

        /** @var User */
        $user = $this->getUser();
        $userId = $user->getId();

        $page = filter_var(
            $request->query->all()['page'] ?? 1,
            \FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1, 'max_range' => self::MAX_DASHBOARD_PAGE]]
        );
        if (false === $page) {
            throw $this->createNotFoundException('Page is out of range.');
        }

        // Pass the item total
        $paginator->setItemTotalCallback(fn () => $this->repoVersion->countForUser($userId, $user->getHidePrereleases()));

        // Pass the slice
        $paginator->setSliceCallback(fn ($offset, $length) => $this->repoVersion->findForUser($userId, $offset, $length, $user->getHidePrereleases()));

        // Paginate using the current page number
        try {
            $pagination = $paginator->paginate($page);
        } catch (InvalidPageNumberException $e) {
            throw $this->createNotFoundException($e->getMessage());
        }

        // Avoid displaying empty page when page is too high
        if ($request->query->get('page') > $pagination->getTotalNumberOfPages()) {
            return $this->redirectToRoute('dashboard');
        }

        return $this->render('default/dashboard.html.twig', [
            'pagination' => $pagination,
            'show_samples' => [] === $pagination->getItems() && (!$user->getHidePrereleases() || 0 === $this->repoVersion->countForUser($userId)),
            'sync_status' => $this->redis->get('banditore:user-sync:' . $userId),
        ]);
    }

    #[Route(path: '/config', name: 'config', methods: ['GET', 'POST'])]
    public function configAction(Request $request, StarRepository $starRepository, EntityManagerInterface $entityManager): Response
    {
        if (!$this->security->isGranted('IS_AUTHENTICATED_FULLY')) {
            return $this->redirectToRoute('homepage');
        }

        /** @var User */
        $user = $this->getUser();

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('config_preferences', $request->request->getString('_token'))) {
                throw $this->createAccessDeniedException('Invalid CSRF token.');
            }

            $user->setHidePrereleases($request->request->getBoolean('hide_prereleases'));
            $entityManager->flush();

            $this->addFlash('info', $user->getHidePrereleases()
                ? 'Pre-releases are now hidden from your dashboard and RSS feed.'
                : 'Pre-releases are now included in your dashboard and RSS feed.');

            return $this->redirectToRoute('config');
        }

        return $this->render('default/config.html.twig', [
            'excluded_repositories' => $starRepository->findExcludedForUser($user->getId()),
        ]);
    }

    #[Route(path: '/dashboard/repositories/{repoId}/feed', name: 'dashboard_repo_feed', methods: ['POST'])]
    public function updateDashboardRepoFeedAction(int $repoId, Request $request, StarRepository $starRepository, EntityManagerInterface $entityManager): RedirectResponse
    {
        if (!$this->security->isGranted('IS_AUTHENTICATED_FULLY')) {
            return $this->redirectToRoute('homepage');
        }

        if (!$this->isCsrfTokenValid('repo_feed', $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }

        /** @var User */
        $user = $this->getUser();
        $star = $starRepository->findOneByUserAndRepo($user->getId(), $repoId);

        if (null === $star) {
            throw $this->createNotFoundException('Repository subscription not found.');
        }

        $ignoreInFeed = $request->request->getBoolean('ignore_in_feed');

        $star->setIgnoredInFeed($ignoreInFeed);
        $entityManager->flush();

        $this->addFlash(
            'info',
            \sprintf(
                '%s %s in your RSS feed.',
                $star->getRepo()->getFullName(),
                $ignoreInFeed ? 'is now ignored' : 'is now included again'
            )
        );

        return $this->redirectToRoute($request->request->getBoolean('from_config') ? 'config' : 'dashboard');
    }

    /**
     * Empty callback action.
     * The request will be handle by the GithubAuthenticator.
     */
    #[Route(path: '/callback', name: 'github_callback')]
    public function githubCallbackAction(): RedirectResponse
    {
        return $this->redirectToRoute('github_connect');
    }

    /**
     * Link to this controller to start the "connect" process.
     */
    #[Route(path: '/connect', name: 'github_connect')]
    public function connectAction(ClientRegistry $oauth): RedirectResponse
    {
        if ($this->security->isGranted('IS_AUTHENTICATED_FULLY')) {
            return $this->redirectToRoute('dashboard');
        }

        return $oauth
            ->getClient('github')
            ->redirect(['user:email'], []);
    }

    #[Route(path: '/{uuid}.atom', name: 'rss_user')]
    public function rssAction(
        #[MapEntity(expr: 'repository.findOneBy({"uuid": uuid})')]
        User $user,
        Generator $rssGenerator,
        RssWriter $rssWriter,
    ): RssStreamedResponse {
        $channel = $rssGenerator->generate(
            $user,
            $this->repoVersion->findForFeedUser($user->getId(), hidePrereleases: $user->getHidePrereleases()),
            $this->generateUrl('rss_user', ['uuid' => $user->getUuid()], UrlGeneratorInterface::ABSOLUTE_URL)
        );

        return new RssStreamedResponse($channel, $rssWriter);
    }

    /**
     * Display some global stats.
     */
    #[Route(path: '/stats', name: 'stats')]
    public function statsAction(RepoRepository $repoRepo, StarRepository $repoStar, UserRepository $repoUser, CacheInterface $cache): Response
    {
        $stats = $cache->get('global_stats_v1', function (ItemInterface $item) use ($repoRepo, $repoStar, $repoUser): array {
            $item->expiresAfter(900);

            $nbRepos = $repoRepo->countTotal();
            $nbReleases = $this->repoVersion->countTotal();
            $nbStars = $repoStar->countTotal();
            $nbUsers = $repoUser->countTotal();

            return [
                'counters' => [
                    'nbRepos' => $nbRepos,
                    'nbReleases' => $nbReleases,
                    'avgReleasePerRepo' => ($nbRepos > 0) ? round($nbReleases / $nbRepos, 2) : 0,
                    'avgStarPerUser' => ($nbUsers > 0) ? round($nbStars / $nbUsers, 2) : 0,
                ],
                'mostReleases' => $repoRepo->mostVersionsPerRepo(),
                'lastestReleases' => $this->repoVersion->findLastVersionForEachRepo(20),
            ];
        });

        return $this->render('default/stats.html.twig', $stats);
    }
}
