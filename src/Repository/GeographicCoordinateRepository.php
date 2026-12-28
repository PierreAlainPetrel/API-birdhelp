<?php

namespace App\Repository;

use App\Entity\GeographicCoordinate;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<GeographicCoordinate>
 *
 * @method GeographicCoordinate|null find($id, $lockMode = null, $lockVersion = null)
 * @method GeographicCoordinate|null findOneBy(array $criteria, array $orderBy = null)
 * @method GeographicCoordinate[]    findAll()
 * @method GeographicCoordinate[]    findBy(array $criteria, array $orderBy = null, $limit = null, $offset = null)
 */
class GeographicCoordinateRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, GeographicCoordinate::class);
    }

    public function add(GeographicCoordinate $entity, bool $flush = false): void
    {
        $this->getEntityManager()->persist($entity);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    public function remove(GeographicCoordinate $entity, bool $flush = false): void
    {
        $this->getEntityManager()->remove($entity);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    /**
     * Identifiants des fiches situées à moins de $radius mètres d'un point,
     * de la plus proche à la plus lointaine (formule de haversine).
     *
     * @return int[]
     */
    public function findFicheIdsWithinRadius(float $latitude, float $longitude, float $radius): array
    {
        $sql = <<<'SQL'
            SELECT fiche_id FROM (
                SELECT fiche_id, 2 * 6371000 * asin(least(1, sqrt(
                    power(sin(radians(CAST(lattitude AS double precision) - :lat) / 2), 2)
                    + cos(radians(:lat)) * cos(radians(CAST(lattitude AS double precision)))
                    * power(sin(radians(CAST(longitude AS double precision) - :lon) / 2), 2)
                ))) AS distance
                FROM geographic_coordinate
                WHERE fiche_id IS NOT NULL
            ) AS distances
            WHERE distance <= :radius
            ORDER BY distance
            SQL;

        return $this->getEntityManager()->getConnection()->fetchFirstColumn($sql, [
            'lat' => $latitude,
            'lon' => $longitude,
            'radius' => $radius,
        ]);
    }
}
