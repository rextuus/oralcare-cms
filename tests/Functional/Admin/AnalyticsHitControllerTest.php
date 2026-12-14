<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Entity\AnalyticsHit;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Sulu\Bundle\TestBundle\Testing\SuluTestCase;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

/** Admin-API der Analytics (Sulu-Admin → Analytics): nur angemeldet, Listen im Format der Sulu-Listen. */
final class AnalyticsHitControllerTest extends SuluTestCase
{
    private KernelBrowser $client;

    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        $this->client = self::createAuthenticatedClient();
        $this->entityManager = self::getContainer()->get('doctrine.orm.entity_manager');
        $this->entityManager->getConnection()->executeStatement('DELETE FROM app_analytics_hit');
    }

    /** @return iterable<string, array{string, string}> */
    public static function endpoints(): iterable
    {
        yield 'Logs' => ['GET', '/admin/api/analytics_hits'];
        yield 'URLs' => ['GET', '/admin/api/analytics_urls'];
        yield 'Herkunft' => ['GET', '/admin/api/analytics_origins'];
        yield 'Länder' => ['GET', '/admin/api/analytics_countries'];
        yield 'Tage' => ['GET', '/admin/api/analytics_daily'];
        yield 'Aufräumen' => ['DELETE', '/admin/api/analytics_hits_cleanup'];
    }

    #[DataProvider('endpoints')]
    public function testRequiresLogin(string $method, string $path): void
    {
        self::ensureKernelShutdown();
        $anonymous = self::createClient();
        $anonymous->request($method, $path);

        self::assertSame(401, $anonymous->getResponse()->getStatusCode());
    }

    public function testListsHitsNewestFirst(): void
    {
        $this->hit('https://example.test/alt');
        $this->hit('https://example.test/neu');

        $data = $this->getJson('/admin/api/analytics_hits?fields=id,url');

        self::assertSame(2, $data['total']);
        self::assertSame(
            ['https://example.test/neu', 'https://example.test/alt'],
            \array_column($this->embedded($data, 'analytics_hits'), 'url'),
        );
    }

    public function testTopUrls(): void
    {
        $this->hit('https://example.test/a');
        $this->hit('https://example.test/b');
        $this->hit('https://example.test/b');

        $data = $this->getJson('/admin/api/analytics_urls');

        self::assertSame([
            ['id' => 1, 'url' => 'https://example.test/b', 'hits' => 2],
            ['id' => 2, 'url' => 'https://example.test/a', 'hits' => 1],
        ], $this->embedded($data, 'analytics_urls'));
        self::assertSame(2, $data['total']);
    }

    public function testTopOriginsShowDirectVisits(): void
    {
        $this->hit('https://example.test/', origin: 'www.google.com');
        $this->hit('https://example.test/');
        $this->hit('https://example.test/');

        $data = $this->getJson('/admin/api/analytics_origins');

        self::assertSame([
            ['id' => 1, 'origin' => 'Direkt', 'hits' => 2],
            ['id' => 2, 'origin' => 'www.google.com', 'hits' => 1],
        ], $this->embedded($data, 'analytics_origins'));
    }

    public function testTopCountriesShowUnknown(): void
    {
        $this->hit('https://example.test/', country: 'DE');
        $this->hit('https://example.test/', country: 'DE');
        $this->hit('https://example.test/');

        $data = $this->getJson('/admin/api/analytics_countries');

        self::assertSame([
            ['id' => 1, 'country' => 'DE', 'hits' => 2],
            ['id' => 2, 'country' => 'Unbekannt', 'hits' => 1],
        ], $this->embedded($data, 'analytics_countries'));
        self::assertSame(1, $data['total']);
    }

    public function testDailyTraffic(): void
    {
        $this->hit('https://example.test/');
        $this->hit('https://example.test/');

        $data = $this->getJson('/admin/api/analytics_daily');

        self::assertSame(
            [['id' => 1, 'date' => (new \DateTimeImmutable())->format('Y-m-d'), 'count' => 2]],
            $this->embedded($data, 'analytics_daily'),
        );
    }

    public function testShowAndDeleteSingleHit(): void
    {
        $id = $this->hit('https://example.test/kontakt')->getId();

        self::assertSame('https://example.test/kontakt', $this->getJson('/admin/api/analytics_hits/' . $id)['url']);

        $this->client->request('DELETE', '/admin/api/analytics_hits/' . $id);
        self::assertSame(204, $this->client->getResponse()->getStatusCode());

        $this->client->request('GET', '/admin/api/analytics_hits/' . $id);
        self::assertSame(404, $this->client->getResponse()->getStatusCode());
    }

    public function testCleanupRemovesImageHits(): void
    {
        $this->hit('https://example.test/kontakt');
        $this->hit('https://example.test/uploads/media/foto.webp');

        $this->client->request('DELETE', '/admin/api/analytics_hits_cleanup');

        self::assertSame(200, $this->client->getResponse()->getStatusCode());
        self::assertSame(['count' => 1], \json_decode((string) $this->client->getResponse()->getContent(), true));
    }

    private function hit(string $url, ?string $origin = null, ?string $country = null): AnalyticsHit
    {
        $hit = (new AnalyticsHit())->setUrl($url)->setOrigin($origin)->setCountry($country);
        $this->entityManager->persist($hit);
        $this->entityManager->flush();

        return $hit;
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array<mixed>
     */
    private function embedded(array $data, string $key): array
    {
        $embedded = $data['_embedded'] ?? null;
        self::assertIsArray($embedded);
        $list = $embedded[$key] ?? null;
        self::assertIsArray($list);

        return $list;
    }

    /** @return array<string, mixed> */
    private function getJson(string $path): array
    {
        $this->client->request('GET', $path);
        $response = $this->client->getResponse();
        self::assertSame(200, $response->getStatusCode(), (string) $response->getContent());

        $data = \json_decode((string) $response->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($data);

        /** @var array<string, mixed> $data */
        return $data;
    }
}
