<?php

declare(strict_types=1);

namespace App\Tests\Integration\Repository;

use App\Entity\AnalyticsHit;
use App\Repository\AnalyticsHitRepository;
use App\Tests\Integration\AnalyticsTestCase;

final class AnalyticsHitRepositoryTest extends AnalyticsTestCase
{
    private AnalyticsHitRepository $repository;

    protected function setUp(): void
    {
        parent::setUp();
        $this->repository = $this->entityManager->getRepository(AnalyticsHit::class);
    }

    public function testMostVisitedUrlsAreSortedAndPaged(): void
    {
        foreach (['/a', '/b', '/b', '/c', '/c', '/c'] as $url) {
            $this->hit('https://example.test' . $url);
        }
        $this->entityManager->flush();

        self::assertSame([
            ['url' => 'https://example.test/c', 'hits' => 3],
            ['url' => 'https://example.test/b', 'hits' => 2],
        ], $this->repository->getMostVisitedUrls(2));
        self::assertSame([['url' => 'https://example.test/a', 'hits' => 1]], $this->repository->getMostVisitedUrls(2, 2));
        self::assertSame(3, $this->repository->countUrls());
    }

    public function testMostVisitedOriginsIncludeDirectVisits(): void
    {
        $this->hit('https://example.test/', origin: 'www.google.com');
        $this->hit('https://example.test/', origin: 'www.google.com');
        $this->hit('https://example.test/');
        $this->entityManager->flush();

        self::assertSame([
            ['origin' => 'www.google.com', 'hits' => 2],
            ['origin' => null, 'hits' => 1],
        ], $this->repository->getMostVisitedOrigins());
        // COUNT(DISTINCT) zählt NULL nicht mit
        self::assertSame(1, $this->repository->countOrigins());
    }

    public function testMostVisitedCountries(): void
    {
        $this->hit('https://example.test/', country: 'DE');
        $this->hit('https://example.test/', country: 'DE');
        $this->hit('https://example.test/', country: 'AT');
        $this->entityManager->flush();

        self::assertSame([
            ['country' => 'DE', 'hits' => 2],
            ['country' => 'AT', 'hits' => 1],
        ], $this->repository->getMostVisitedCountries());
        self::assertSame(2, $this->repository->countCountries());
    }

    public function testCountByDayStartsAtGivenDate(): void
    {
        $this->hit('https://example.test/', createdAt: new \DateTimeImmutable('2026-11-01 09:00:00'));
        $this->hit('https://example.test/', createdAt: new \DateTimeImmutable('2026-11-03 08:00:00'));
        $this->hit('https://example.test/', createdAt: new \DateTimeImmutable('2026-11-03 18:30:00'));
        $this->hit('https://example.test/', createdAt: new \DateTimeImmutable('2026-11-04 12:00:00'));
        $this->entityManager->flush();

        self::assertSame(
            [['date' => '2026-11-03', 'count' => 2], ['date' => '2026-11-04', 'count' => 1]],
            $this->repository->countByDay(new \DateTimeImmutable('2026-11-02 00:00:00')),
        );
    }

    public function testDeleteImagesKeepsPages(): void
    {
        $this->hit('https://example.test/leistungen');
        $this->hit('https://example.test/uploads/media/foto.webp?v=1');
        $this->hit('https://example.test/media/12/download/plan.pdf');
        $this->hit('https://example.test/bild.JPG');
        $this->hit('https://example.test/logo.png');
        $this->entityManager->flush();

        self::assertSame(4, $this->repository->deleteImages());
        self::assertSame(
            ['https://example.test/leistungen'],
            \array_map(static fn (AnalyticsHit $hit): string => $hit->getUrl(), $this->repository->findAll()),
        );
    }
}
