# Entwicklung und Prüfungen für oralcare-cms (Sulu 3). Alles läuft im Container „php“ aus compose.yaml –
# der Host braucht kein PHP. Produktion: Komodo-Stack „oralcare“ (deploy/, DEPLOY.md), nicht über dieses Makefile.
#
#   make up        Umgebung starten (http://localhost:8080, Admin unter /admin)
#   make qa        alle Prüfungen – vor jedem Commit
#   make fix       Rector, PHP-CS-Fixer und Twig-CS-Fixer anwenden

DC       = docker compose
# git im Container läuft als root auf einem Checkout des Nutzers – ohne safe.directory meckert Composer bei jedem Aufruf
EXEC     = $(DC) exec -T -e GIT_CONFIG_COUNT=1 -e GIT_CONFIG_KEY_0=safe.directory -e GIT_CONFIG_VALUE_0=/var/www/html php
PHP      = $(EXEC) php
CONSOLE  = $(PHP) bin/console
WEBSITE  = $(PHP) bin/websiteconsole
COMPOSER = $(EXEC) composer
IMAGE    = oralcare-cms-check

.DEFAULT_GOAL := help
.PHONY: help up down restart ps logs sh console install test-db test phpstan cs twig-cs rector lint audit qa fix image

help: ## Diese Hilfe
	@grep -E '^[a-zA-Z_-]+:.*?## ' $(MAKEFILE_LIST) | awk 'BEGIN {FS = ":.*?## "}; {printf "  \033[36m%-10s\033[0m %s\n", $$1, $$2}'

up: ## Umgebung starten (php, database, mailer) und warten, bis die Datenbank bereit ist
	$(DC) up -d --wait
	@echo "Läuft: http://localhost:8080 (Admin: /admin)"

down: ## Alles stoppen (Daten bleiben im Volume)
	$(DC) down

restart: down up ## Neu starten

ps: ## Zustand der Container
	$(DC) ps

logs: ## Logs verfolgen (S=php für einen Dienst)
	$(DC) logs -f --tail=100 $(S)

sh: ## Shell im php-Container
	$(DC) exec php bash

console: ## Symfony-Konsole (Admin-Kontext), z. B. make console CMD="debug:router"
	$(CONSOLE) $(CMD)

install: ## Composer-Abhängigkeiten installieren
	$(COMPOSER) install

test-db: ## Testdatenbank <db>_test neu anlegen (löscht sie vorher)
	$(COMPOSER) bootstrap-test-environment

test: ## PHPUnit – legt die Testdatenbank an bzw. gleicht ihr Schema ans Mapping an
	@$(CONSOLE) doctrine:database:create --if-not-exists --env=test -q
	@$(CONSOLE) doctrine:schema:update --force --env=test -q
	$(PHP) bin/phpunit

phpstan: ## PHPStan (Level max, ohne Baseline – jede Meldung beheben)
	@$(WEBSITE) cache:warmup --env=dev -q
	$(PHP) vendor/bin/phpstan analyse --no-progress

cs: ## PHP-CS-Fixer prüfen (anwenden: make fix)
	$(PHP) vendor/bin/php-cs-fixer fix --dry-run --diff

twig-cs: ## Twig-CS-Fixer prüfen (anwenden: make fix)
	$(PHP) vendor/bin/twig-cs-fixer lint

rector: ## Rector prüfen (anwenden: make fix)
	@$(WEBSITE) cache:warmup --env=dev -q
	$(PHP) vendor/bin/rector process --dry-run

lint: ## Container (dev, test, stage, prod), Twig, YAML, Admin-Build, Doctrine-Schema, composer.json
	$(CONSOLE) lint:container --env=dev
	$(CONSOLE) lint:container --env=test
	$(CONSOLE) lint:container --env=stage
	$(CONSOLE) lint:container --env=prod
	$(CONSOLE) lint:twig templates/
	$(CONSOLE) lint:yaml config/ --parse-tags
	$(CONSOLE) sulu:admin:validate-build
	$(CONSOLE) doctrine:schema:validate
	$(COMPOSER) validate --no-check-publish --strict

audit: ## Bekannte Sicherheitslücken in Composer-Paketen
	$(COMPOSER) audit --locked

qa: lint phpstan cs twig-cs rector audit test ## Alle Prüfungen

fix: ## Rector, PHP-CS-Fixer und Twig-CS-Fixer anwenden (danach make qa)
	@$(WEBSITE) cache:warmup --env=dev -q
	$(PHP) vendor/bin/rector process
	$(PHP) vendor/bin/php-cs-fixer fix
	$(PHP) vendor/bin/twig-cs-fixer lint --fix

image: ## Produktions-Images bauen wie Komodo (prod, backup) – nur bauen, danach wieder löschen
	docker build -q -f deploy/Dockerfile --target prod -t $(IMAGE):prod .
	docker build -q -f deploy/backup/Dockerfile -t $(IMAGE):backup .
	docker rmi -f $(IMAGE):prod $(IMAGE):backup > /dev/null
	@echo "Produktions-Images bauen: OK"
