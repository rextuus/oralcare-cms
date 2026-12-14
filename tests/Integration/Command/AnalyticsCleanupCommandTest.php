<?php

declare(strict_types=1);

namespace App\Tests\Integration\Command;

use App\Entity\AnalyticsHit;
use App\Tests\Integration\AnalyticsTestCase;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

final class AnalyticsCleanupCommandTest extends AnalyticsTestCase
{
    public function testDeletesImageHitsAfterConfirmation(): void
    {
        $this->seed();

        $tester = $this->tester();
        $tester->setInputs(['yes']);

        self::assertSame(Command::SUCCESS, $tester->execute([]));
        self::assertStringContainsString('1 Einträge wurden erfolgreich gelöscht.', $tester->getDisplay());
        self::assertSame(1, $this->entityManager->getRepository(AnalyticsHit::class)->count([]));
    }

    public function testKeepsEverythingWithoutConfirmation(): void
    {
        $this->seed();

        $tester = $this->tester();
        $tester->setInputs(['no']);

        self::assertSame(Command::SUCCESS, $tester->execute([]));
        self::assertSame(2, $this->entityManager->getRepository(AnalyticsHit::class)->count([]));
    }

    private function seed(): void
    {
        $this->hit('https://example.test/kontakt');
        $this->hit('https://example.test/uploads/media/foto.webp');
        $this->entityManager->flush();
    }

    private function tester(): CommandTester
    {
        $kernel = self::$kernel;
        self::assertNotNull($kernel);

        return new CommandTester((new Application($kernel))->find('app:analytics:cleanup'));
    }
}
