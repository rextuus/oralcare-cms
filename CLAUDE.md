# oralcare-cms – Hinweise für Claude

Website der Zahnarztpraxis Kaldauen auf Sulu 3 (Symfony 7.4). Einziges kommerzielles Projekt im Homelab – Ausfälle
treffen eine echte Praxis. Inhalte pflegt die Praxis im Sulu-Admin (`/admin`); eigener Code ist nur der Besucherzähler
(`src/EventListener/AnalyticsListener.php`, Entity, Repository, Admin-Ansichten unter „Analytics“) und die Templates.

## Betrieb

Produktion: Komodo-Stack `oralcare` auf abyss (`deploy/`, `deploy/UMZUG.md`). Prod-Image `deploy/Dockerfile` (Ziel
`prod`), Backup-Image `deploy/backup/Dockerfile`. Das Root-`Dockerfile` und `compose.yaml` sind nur die Entwicklung.
Es gibt keine Migrationen und der Container gleicht das Schema beim Start nicht an: Entity-Änderungen brauchen einen
bewusst geplanten Schema-Schritt auf dem Server.

## Arbeitsweise

- Alles läuft im Container `php` (`make up`, http://localhost:8080). Übersicht: `make help`.
- **`make qa` muss grün sein**: Container-Lint (dev/test/stage/prod), Twig, YAML, Admin-Build, `schema:validate`,
  `composer validate --strict`, PHPStan Level max **ohne Baseline**, PHP-CS-Fixer, Twig-CS-Fixer, Rector, Audit, PHPUnit.
  Formatierung und Rector-Vorschläge: `make fix`.
- Tests laufen gegen die Testdatenbank `<db>_test` (`make test` legt sie an); nie gegen die Dev-Datenbank.
  Funktionstests erben von `SuluTestCase` (Test-Benutzer per HTTP-Basic), Datenbanktests von
  `tests/Integration/AnalyticsTestCase.php`.
- Der Listener schreibt bei **jedem** Seitenaufruf: Werte müssen in die Spalten passen (das Entity kürzt), und nichts
  darin darf eine Exception werfen – sonst ist die Seite ein 500er.
- Prod-Images prüfen: `make image` (baut und löscht wieder).
- Committen macht der Benutzer selbst; nur auf ausdrücklichen Wunsch.
