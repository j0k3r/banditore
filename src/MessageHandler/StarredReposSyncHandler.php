<?php

namespace App\MessageHandler;

use App\Entity\Repo;
use App\Entity\Star;
use App\Entity\User;
use App\Github\RateLimitClient;
use App\Github\RateLimitTrait;
use App\Message\StarredReposSync;
use App\Repository\RepoRepository;
use App\Repository\StarRepository;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManager;
use Doctrine\Persistence\ManagerRegistry;
use Github\Client;
use Github\Exception\ApiLimitExceedException;
use Github\Exception\RuntimeException;
use Github\ResultPager;
use Predis\ClientInterface as RedisClientInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Consumer message to sync starred repos from user.
 *
 * It might come from:
 *     - when user logged in
 *     - when we periodically sync user starred repos
 */
#[AsMessageHandler]
class StarredReposSyncHandler
{
    use RateLimitTrait;

    public const DAYS_SINCE_LAST_UPDATE = 1;

    /**
     * Client parameter can be null when no available client were found by the Github Client Discovery.
     */
    public function __construct(private ManagerRegistry $doctrine, private UserRepository $userRepository, private StarRepository $starRepository, private RepoRepository $repoRepository, private ?Client $client, private LoggerInterface $logger, private RedisClientInterface $redis, private ?RateLimitClient $rateLimitClient = null)
    {
    }

    public function __invoke(StarredReposSync $message): bool
    {
        // in case no client with safe RateLimit were found
        if (null === $this->client) {
            $this->logger->error('No client provided');

            $this->deferSync();
        }

        $userId = $message->getUserId();

        /** @var User|null */
        $user = $this->userRepository->find($userId);

        if (null === $user) {
            $this->logger->error('Can not find user', ['user' => $userId]);

            return false;
        }

        // to be able to notify user about repos sync (will be remove after 1h to avoid infinite sync notification)
        $this->redis->setex('banditore:user-sync:' . $user->getId(), 3600, time());

        $this->logger->info('Consume banditore.sync_starred_repos message', ['user' => $user->getUsername()]);

        $rateLimit = $this->rateLimitClient?->getRecentRemaining() ?? $this->getRateLimits($this->client, $this->logger);

        $this->logger->info('[' . $rateLimit . '] Check <info>' . $user->getUsername() . '</info> … ');

        if (0 === $rateLimit || false === $rateLimit) {
            $this->logger->warning('RateLimit reached, deferring sync.');

            $this->deferSync();
        }

        // this shouldn't be catched so the worker will die when an exception is thrown
        $nbRepos = $this->doSyncRepo($user);

        $this->logger->notice('Synced repos: ' . $nbRepos, ['user' => $user->getUsername()]);

        // sync is done, remove notification
        $this->redis->del(['banditore:user-sync:' . $user->getId()]);

        return true;
    }

    /**
     * Do the job to sync repo & star of a user.
     *
     * @param User $user User to work on
     */
    private function doSyncRepo(User $user): ?int
    {
        $newStars = [];
        $pager = new ResultPager($this->client, 100);

        /** @var EntityManager */
        $em = $this->doctrine->getManager();

        /** @var \Github\Api\User */
        $githubUserApi = $this->client->api('user');

        // in case of the manager is closed following a previous exception
        if (!$em->isOpen()) {
            /** @var EntityManager */
            $em = $this->doctrine->resetManager();
        }

        try {
            $starredRepos = $pager->fetch($githubUserApi, 'starred', [$user->getUsername(), 1, 100]);
        } catch (ApiLimitExceedException $e) {
            $this->deferSync($e);
        } catch (\Exception $e) {
            $this->logger->warning('(starred) <error>' . $e->getMessage() . '</error>', ['user_id' => $user->getId(), 'user' => $user->getUsername()]);

            if (404 !== $e->getCode() || !$this->refreshUser($githubUserApi, $user, $em)) {
                return null;
            }

            try {
                $starredRepos = $pager->fetch($githubUserApi, 'starred', [$user->getUsername(), 1, 100]);
            } catch (ApiLimitExceedException $e) {
                $this->deferSync($e);
            } catch (\Exception $e) {
                $this->logger->warning('(starred) <error>' . $e->getMessage() . '</error>', ['user_id' => $user->getId(), 'user' => $user->getUsername()]);

                return null;
            }
        }

        $currentStars = $this->starRepository->findAllByUser($user->getId());

        do {
            $this->logger->info('    sync ' . \count($starredRepos) . ' starred repos', [
                'user' => $user->getUsername(),
            ]);

            foreach ($starredRepos as $starredRepo) {
                /** @var Repo|null */
                $repo = $this->repoRepository->find($starredRepo['id']);

                // if repo doesn't exist
                // OR repo doesn't get updated since XX days
                if (null === $repo || $repo->getUpdatedAt()->diff(new \DateTime())->days > self::DAYS_SINCE_LAST_UPDATE) {
                    $repo ??= new Repo();

                    $repo->hydrateFromGithub($starredRepo);
                    $em->persist($repo);
                }

                // store current repo id to compare it later when we'll sync removed star
                // using `id` instead of `full_name` to be more accurated (full_name can change)
                $newStars[] = $repo->getId();

                if (false === \in_array($repo->getId(), $currentStars, true)) {
                    $star = new Star($user, $repo);

                    $em->persist($star);
                }
            }

            $em->flush();

            if (!$pager->hasNext()) {
                break;
            }

            try {
                $starredRepos = $pager->fetchNext();
            } catch (ApiLimitExceedException $e) {
                $this->deferSync($e);
            } catch (RuntimeException) {
                // Other API errors will be retried on the next scheduled sync.
                return null;
            }
        } while (!empty($starredRepos));

        // now remove unstarred repos
        $this->doCleanOldStar($user, $newStars);

        return \count($newStars);
    }

    /**
     * Clean old star.
     * When user unstar a repo we also need to remove that association.
     *
     * @param array $newStars Current starred repos Id of the user
     */
    private function doCleanOldStar(User $user, array $newStars): void
    {
        $currentStars = $this->starRepository->findAllByUser($user->getId());
        $repoIdsToRemove = array_diff($currentStars, $newStars);

        if (!empty($repoIdsToRemove)) {
            $this->logger->info('Removed stars: ' . \count($repoIdsToRemove), ['user' => $user->getUsername()]);

            $this->starRepository->removeFromUser($repoIdsToRemove, $user->getId());
        }
    }

    private function refreshUser(\Github\Api\User $api, User $user, EntityManager $em): bool
    {
        try {
            $account = $api->showById($user->getId());
        } catch (ApiLimitExceedException $e) {
            $this->deferSync($e);
        } catch (\Exception $e) {
            $this->logger->warning('(user/id) <error>' . $e->getMessage() . '</error>', ['user_id' => $user->getId(), 'user' => $user->getUsername()]);

            // A stale login is not enough to disable a user; confirm unavailability by durable ID.
            if (404 === $e->getCode()) {
                $user->setRemovedAt(new \DateTime());
                $em->persist($user);
                $em->flush();
            }

            return false;
        }

        if (($account['id'] ?? null) !== $user->getId() || !\is_string($account['login'] ?? null) || '' === $account['login'] || $account['login'] === $user->getUsername()) {
            return false;
        }

        $user->setUsername($account['login']);
        $em->persist($user);
        $em->flush();

        return true;
    }
}
