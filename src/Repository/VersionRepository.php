<?php

namespace App\Repository;

use App\Entity\Star;
use App\Entity\Version;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\AbstractQuery;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Version>
 */
class VersionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Version::class);
    }

    public function hasVersions(int $repoId): bool
    {
        return null !== $this->createQueryBuilder('v')
            ->select('v.id')
            ->where('v.repo = :repoId')->setParameter('repoId', $repoId)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult(AbstractQuery::HYDRATE_SINGLE_SCALAR);
    }

    /**
     * Find one version for a given tag name and repo id.
     * This is exactly the same as `findOneBy` but this one use a result cache.
     * Version doesn't change after being inserted and since we check to many times for a version
     * it's faster to store result in a cache.
     *
     * @param string $tagName Tag name to search, like v1.0.0
     * @param int    $repoId  Repository ID
     *
     * @return int|null
     */
    public function findExistingOne($tagName, $repoId)
    {
        $query = $this->createQueryBuilder('v')
            ->select('v.id')
            ->where('v.repo = :repoId')->setParameter('repoId', $repoId)
            ->andWhere('v.tagName = :tagName')->setParameter('tagName', $tagName)
            ->setMaxResults(1)
            ->getQuery()
        ;

        return $query->getOneOrNullResult(AbstractQuery::HYDRATE_SINGLE_SCALAR);
    }

    /**
     * Find all versions available for the given user.
     *
     * @param int $userId
     * @param int $offset
     * @param int $length
     *
     * @return array
     */
    public function findForUser($userId, $offset = 0, $length = 20, bool $hidePrereleases = false)
    {
        // Sort using the covering index before loading release bodies and repository details.
        $query = $this->createQueryBuilder('v')
            ->select('v.id', 'v.createdAt')
            ->innerJoin(Star::class, 's', 'ON', 's.repo = v.repo')
            ->where('s.user = :userId')->setParameter('userId', $userId)
            ->orderBy('v.createdAt', \SortDirection::Descending)
            ->addOrderBy('v.id', \SortDirection::Descending)
            ->setFirstResult($offset)
            ->setMaxResults($length);

        if ($hidePrereleases) {
            $query->andWhere('v.prerelease = :prerelease')->setParameter('prerelease', false);
        }

        $versions = $query->getQuery()->getArrayResult();

        if ([] === $versions) {
            return [];
        }

        return $this->createQueryBuilder('v')
            ->select('r.id AS repoId', 'v.tagName', 'v.name', 'v.createdAt', 'v.body', 'v.prerelease', 's.ignoredInFeed', 'r.fullName', 'r.ownerAvatar', 'r.homepage', 'r.language', 'r.description')
            ->innerJoin('v.repo', 'r')
            ->innerJoin('r.stars', 's')
            ->where('s.user = :userId')->setParameter('userId', $userId)
            ->andWhere('v.id IN (:ids)')->setParameter('ids', array_column($versions, 'id'))
            ->orderBy('v.createdAt', \SortDirection::Descending)
            ->addOrderBy('v.id', \SortDirection::Descending)
            ->getQuery()
            ->getArrayResult();
    }

    /**
     * Count all versions available for the given user.
     * Used in the dashboard pagination and auth process.
     *
     * @param int $userId
     *
     * @return int
     */
    public function countForUser($userId, bool $hidePrereleases = false)
    {
        $query = $this->createQueryBuilder('v')
            ->select('COUNT(v.id)')
            ->innerJoin(Star::class, 's', 'ON', 's.repo = v.repo')
            ->where('s.user = :userId')->setParameter('userId', $userId);

        if ($hidePrereleases) {
            $query->andWhere('v.prerelease = :prerelease')->setParameter('prerelease', false);
        }

        return (int) $query->getQuery()->getSingleScalarResult();
    }

    /**
     * Find all versions available in the feed for the given user.
     */
    public function findForFeedUser(int $userId, int $offset = 0, int $length = 20, bool $hidePrereleases = false): array
    {
        // Filter and paginate using the covering index before loading release bodies.
        $query = $this->createQueryBuilder('v')
            ->select('v.id', 'v.createdAt')
            ->innerJoin(Star::class, 's', 'ON', 's.repo = v.repo')
            ->where('s.user = :userId')->setParameter('userId', $userId)
            ->andWhere('s.ignoredInFeed = :ignoredInFeed')->setParameter('ignoredInFeed', false)
            ->orderBy('v.createdAt', \SortDirection::Descending)
            ->addOrderBy('v.id', \SortDirection::Descending)
            ->setFirstResult($offset)
            ->setMaxResults($length);

        if ($hidePrereleases) {
            $query->andWhere('v.prerelease = :prerelease')->setParameter('prerelease', false);
        }

        $versions = $query->getQuery()->getArrayResult();

        if ([] === $versions) {
            return [];
        }

        return $this->createQueryBuilder('v')
            ->select('r.id AS repoId', 'v.tagName', 'v.name', 'v.createdAt', 'v.body', 'v.prerelease', 'r.fullName', 'r.ownerAvatar', 'r.homepage', 'r.language', 'r.description')
            ->innerJoin('v.repo', 'r')
            ->innerJoin('r.stars', 's')
            ->where('s.user = :userId')->setParameter('userId', $userId)
            ->andWhere('s.ignoredInFeed = :ignoredInFeed')->setParameter('ignoredInFeed', false)
            ->andWhere('v.id IN (:ids)')->setParameter('ids', array_column($versions, 'id'))
            ->orderBy('v.createdAt', \SortDirection::Descending)
            ->addOrderBy('v.id', \SortDirection::Descending)
            ->getQuery()
            ->getArrayResult();
    }

    /**
     * Retrieve latest version of each repo.
     *
     * @param int $length Number of items
     *
     * @return array
     */
    public function findLastVersionForEachRepo($length = 10)
    {
        $query = '
            SELECT v1.tagName, v1.name, v1.createdAt, r.fullName, r.description, r.ownerAvatar, v1.prerelease
            FROM App\Entity\Version v1
            LEFT JOIN App\Entity\Version v2 WITH (v1.repo = v2.repo AND v1.createdAt < v2.createdAt)
            LEFT JOIN App\Entity\Repo r WITH r.id = v1.repo
            WHERE v2.repo IS NULL
            ORDER BY v1.createdAt DESC
        ';

        return $this->getEntityManager()->createQuery($query)
            ->setFirstResult(0)
            ->setMaxResults($length)
            ->getArrayResult();
    }

    /**
     * Count total versions.
     *
     * @return int
     */
    public function countTotal()
    {
        return (int) $this->createQueryBuilder('v')
            ->select('COUNT(v.id) as total')
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * Retrieve the latest version saved.
     *
     * @return array|null
     */
    public function findLatest()
    {
        return $this->createQueryBuilder('v')
            ->select('v.createdAt')
            ->orderBy('v.createdAt', \SortDirection::Descending)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }
}
