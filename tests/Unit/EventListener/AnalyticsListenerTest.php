<?php

declare(strict_types=1);

namespace App\Tests\Unit\EventListener;

use App\Entity\AnalyticsHit;
use App\EventListener\AnalyticsListener;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Sulu\Component\Localization\Localization;
use Sulu\Component\Webspace\Analyzer\Attributes\RequestAttributes;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;

/** Was der Besucherzähler mitschreibt – und was nicht (Admin, Debug, statische Dateien, Unteranfragen). */
final class AnalyticsListenerTest extends TestCase
{
    /** @var list<object> */
    private array $persisted = [];

    private int $flushes = 0;

    public function testRecordsPageView(): void
    {
        $hit = $this->recordOne(Request::create('https://zahnarztpraxis-kaldauen.de/leistungen', server: [
            'HTTP_USER_AGENT' => 'Mozilla/5.0 Testbrowser',
            'HTTP_REFERER' => 'https://www.google.com/search?q=zahnarzt',
        ]));

        self::assertSame('https://zahnarztpraxis-kaldauen.de/leistungen', $hit->getUrl());
        self::assertSame('Mozilla/5.0 Testbrowser', $hit->getUserAgent());
        self::assertSame('https://www.google.com/search?q=zahnarzt', $hit->getReferer());
        self::assertSame('www.google.com', $hit->getOrigin());
        self::assertSame(1, $this->flushes);
    }

    public function testUtmSourceWinsOverReferer(): void
    {
        $hit = $this->recordOne(Request::create('https://zahnarztpraxis-kaldauen.de/?utm_source=flyer', server: [
            'HTTP_REFERER' => 'https://www.google.com/',
        ]));

        self::assertSame('flyer', $hit->getOrigin());
    }

    public function testDirectVisitHasNoOrigin(): void
    {
        $hit = $this->recordOne(Request::create('https://zahnarztpraxis-kaldauen.de/'));

        self::assertNull($hit->getOrigin());
        self::assertNull($hit->getReferer());
    }

    /** parse_url() liefert hier false – darf den Seitenaufruf nicht abbrechen */
    public function testMalformedRefererIsIgnored(): void
    {
        $hit = $this->recordOne(Request::create('https://zahnarztpraxis-kaldauen.de/', server: [
            'HTTP_REFERER' => 'http:///kaputt',
        ]));

        self::assertNull($hit->getOrigin());
        self::assertSame('http:///kaputt', $hit->getReferer());
    }

    public function testCountryFromCloudflareHeader(): void
    {
        $hit = $this->recordOne(Request::create('https://zahnarztpraxis-kaldauen.de/', server: [
            'HTTP_CF_IPCOUNTRY' => 'AT',
            'HTTP_ACCEPT_LANGUAGE' => 'de-DE,de;q=0.9',
        ]));

        self::assertSame('AT', $hit->getCountry());
    }

    /** „XX“ heißt bei Cloudflare unbekannt: bleibt leer, die Browsersprache wird dann nicht mehr gefragt */
    public function testUnknownCloudflareCountryStaysEmpty(): void
    {
        $hit = $this->recordOne(Request::create('https://zahnarztpraxis-kaldauen.de/', server: [
            'HTTP_CF_IPCOUNTRY' => 'XX',
            'HTTP_ACCEPT_LANGUAGE' => 'de-CH,de;q=0.9',
        ]));

        self::assertNull($hit->getCountry());
    }

    public function testCountryFromSuluLocalization(): void
    {
        $request = Request::create('https://zahnarztpraxis-kaldauen.de/', server: [
            'HTTP_ACCEPT_LANGUAGE' => 'en-US',
        ]);
        $request->attributes->set('_sulu', new RequestAttributes(['localization' => new Localization('de', 'at')]));

        self::assertSame('AT', $this->recordOne($request)->getCountry());
    }

    public function testCountryFromBrowserLanguage(): void
    {
        $hit = $this->recordOne(Request::create('https://zahnarztpraxis-kaldauen.de/', server: [
            'HTTP_ACCEPT_LANGUAGE' => 'de-DE,de;q=0.9,en;q=0.8',
        ]));

        self::assertSame('DE', $hit->getCountry());
    }

    public function testNoCountryWithoutRegion(): void
    {
        $hit = $this->recordOne(Request::create('https://zahnarztpraxis-kaldauen.de/', server: [
            'HTTP_ACCEPT_LANGUAGE' => 'de',
        ]));

        self::assertNull($hit->getCountry());
    }

    /** @return iterable<string, array{string}> */
    public static function ignoredPaths(): iterable
    {
        yield 'Admin' => ['/admin/api/analytics_hits'];
        yield 'Profiler' => ['/_profiler/abc'];
        yield 'Stylesheet' => ['/build/website/app.css'];
        yield 'Bild' => ['/bilder/praxis.JPG'];
        yield 'Media' => ['/media/123/foto'];
        yield 'Uploads' => ['/uploads/media/team/1.webp'];
        yield 'Skript' => ['/js/app'];
        yield 'Sitemap' => ['/sitemap.xml'];
        yield 'Robots' => ['/robots.txt'];
    }

    #[DataProvider('ignoredPaths')]
    public function testIgnoresPath(string $path): void
    {
        $this->dispatch(Request::create('https://zahnarztpraxis-kaldauen.de' . $path));

        self::assertSame([], $this->persisted);
        self::assertSame(0, $this->flushes);
    }

    public function testIgnoresSubRequests(): void
    {
        $this->dispatch(Request::create('https://zahnarztpraxis-kaldauen.de/'), HttpKernelInterface::SUB_REQUEST);

        self::assertSame([], $this->persisted);
    }

    private function recordOne(Request $request): AnalyticsHit
    {
        $this->dispatch($request);

        self::assertCount(1, $this->persisted);
        $hit = $this->persisted[0];
        self::assertInstanceOf(AnalyticsHit::class, $hit);

        return $hit;
    }

    private function dispatch(Request $request, int $type = HttpKernelInterface::MAIN_REQUEST): void
    {
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('persist')->willReturnCallback(function (object $object): void {
            $this->persisted[] = $object;
        });
        $entityManager->method('flush')->willReturnCallback(function (): void {
            ++$this->flushes;
        });

        $listener = new AnalyticsListener($entityManager);
        $listener->onKernelRequest(new RequestEvent($this->createStub(HttpKernelInterface::class), $request, $type));
    }
}
