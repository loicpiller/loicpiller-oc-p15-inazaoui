# Executables (local)
DOCKER_COMP = docker compose

# Docker containers
PHP_CONT = $(DOCKER_COMP) exec php

# Executables
PHP      = $(PHP_CONT) php
COMPOSER = $(PHP_CONT) composer
SYMFONY  = $(PHP) bin/console

# Misc
.DEFAULT_GOAL = help
.PHONY        : help build up start down logs sh composer sf cc fixtures test-db test coverage cs cs-fix phpstan check

## —— Docker ————————————————————————————————————————————————————————————————
help: ## Affiche cette aide
	@grep -E '(^[a-zA-Z0-9\./_-]+:.*?##.*$$)|(^##)' $(MAKEFILE_LIST) | awk 'BEGIN {FS = ":.*?## "}{printf "\033[32m%-20s\033[0m %s\n", $$1, $$2}' | sed -e 's/\[32m##/[33m/'

build: ## Construit les images Docker
	@$(DOCKER_COMP) build --pull

up: ## Démarre les conteneurs et attend qu'ils soient prêts
	@$(DOCKER_COMP) up --detach --wait

start: build up ## Construit puis démarre les conteneurs

down: ## Arrête les conteneurs
	@$(DOCKER_COMP) down --remove-orphans

logs: ## Affiche les logs en continu
	@$(DOCKER_COMP) logs --tail=0 --follow

sh: ## Ouvre un shell dans le conteneur PHP
	@$(PHP_CONT) sh

## —— Composer / Symfony ————————————————————————————————————————————————————
composer: ## Lance composer, ex : make composer c='req symfony/orm-pack'
	@$(eval c ?=)
	@$(COMPOSER) $(c)

sf: ## Lance bin/console, ex : make sf c=about
	@$(eval c ?=)
	@$(SYMFONY) $(c)

cc: c=cache:clear ## Vide le cache
cc: sf

fixtures: ## Recharge la base avec les fixtures
	@$(SYMFONY) doctrine:fixtures:load --no-interaction

## —— Qualité ———————————————————————————————————————————————————————————————
test-db: ## Prépare la base de test (création, migrations, fixtures)
	@$(SYMFONY) --env=test doctrine:database:create --if-not-exists --quiet
	@$(SYMFONY) --env=test doctrine:migrations:migrate --no-interaction --allow-no-migration --quiet
	@$(SYMFONY) --env=test doctrine:fixtures:load --group=test --no-interaction --quiet

test: test-db ## Lance PHPUnit, ex : make test c="--filter HomeTest"
	@$(eval c ?=)
	@$(DOCKER_COMP) exec -e APP_ENV=test php bin/phpunit $(c)

coverage: test-db ## Génère le rapport de couverture (résumé et coverage/index.html)
	@$(DOCKER_COMP) exec -e APP_ENV=test -e XDEBUG_MODE=coverage php bin/phpunit --coverage-text --coverage-html coverage

cs: ## Vérifie le style du code
	@$(PHP) vendor/bin/php-cs-fixer check --diff

cs-fix: ## Corrige le style du code
	@$(PHP) vendor/bin/php-cs-fixer fix

phpstan: ## Lance l'analyse statique
	@$(PHP) vendor/bin/phpstan analyse --memory-limit=512M

check: cs ## Vérifications (style, lint, analyse statique, mapping Doctrine, tests)
	@$(SYMFONY) lint:container
	@$(MAKE) --no-print-directory phpstan
	@$(SYMFONY) lint:yaml config
	@$(SYMFONY) lint:twig templates
	@$(SYMFONY) doctrine:schema:validate
	@$(MAKE) --no-print-directory test
