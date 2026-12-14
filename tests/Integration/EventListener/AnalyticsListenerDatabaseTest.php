<?php

declare(strict_types=1);

namespace App\Tests\Integration\EventListener;

use App\Entity\AnalyticsHit;
use App\EventListener\AnalyticsListener;
use App\Tests\Integration\AnalyticsTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;

/** Der Listener schreibt bei jedem Seitenaufruf – ein zu langer Wert darf die Seite nicht mit 500 abbrechen. */
final class AnalyticsListenerDatabaseTest extends AnalyticsTestCase
{
    public function testLongValuesAreStoredShortened(): void
    {
        $url = 'https://zahnarztpraxis-kaldauen.de/leistungen?fbclid=' . \str_repeat('a', 400);
        $request = Request::create($url, server: [
            'HTTP_USER_AGENT' => 'Mozilla/5.0 ' . \str_repeat('b', 400),
            'HTTP_REFERER' => 'https://l.facebook.com/l.php?u=' . \str_repeat('c', 400),
        ]);

        $listener = new AnalyticsListener($this->entityManager);
        $listener->onKernelRequest(new RequestEvent(
            $this->createStub(HttpKernelInterface::class),
            $request,
            HttpKernelInterface::MAIN_REQUEST,
        ));
        $this->entityManager->clear();

        $hits = $this->entityManager->getRepository(AnalyticsHit::class)->findAll();
        self::assertCount(1, $hits);
        self::assertSame(\mb_substr($request->getUri(), 0, 255), $hits[0]->getUrl());
        self::assertSame(255, \mb_strlen((string) $hits[0]->getUserAgent()));
        self::assertSame(255, \mb_strlen((string) $hits[0]->getReferer()));
        self::assertSame('l.facebook.com', $hits[0]->getOrigin());
    }
}
