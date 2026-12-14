<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Entity\AnalyticsHit;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/** Gegen die Testdatenbank (<db>_test, `make test-db`); leert vor jedem Test nur die Analytics-Tabelle. */
abstract class AnalyticsTestCase extends KernelTestCase
{
    protected EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->entityManager = self::getContainer()->get('doctrine.orm.entity_manager');
        $this->entityManager->getConnection()->executeStatement('DELETE FROM app_analytics_hit');
    }

    protected function hit(
        string $url,
        ?string $origin = null,
        ?string $country = null,
        ?\DateTimeImmutable $createdAt = null,
    ): AnalyticsHit {
        $hit = (new AnalyticsHit())->setUrl($url)->setOrigin($origin)->setCountry($country);
        if ($createdAt instanceof \DateTimeImmutable) {
            // createdAt hat bewusst keinen Setter
            (new \ReflectionProperty(AnalyticsHit::class, 'createdAt'))->setValue($hit, $createdAt);
        }
        $this->entityManager->persist($hit);

        return $hit;
    }
}
