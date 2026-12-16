HTTP_PORT ?= 80
HTTPS_PORT ?= 443
HTTP3_PORT ?= 443
DATABASE_PORT ?= 5432
# The browser connects to the Mercure hub on the origin of the app, so its URL follows the HTTPS port.
MERCURE_PUBLIC_URL ?= https://localhost$(if $(filter 443,$(HTTPS_PORT)),,:$(HTTPS_PORT))/.well-known/mercure
DOCKER_COMPOSE = EXTERNAL_USER_ID=$(shell id -u) HTTP_PORT=$(HTTP_PORT) HTTPS_PORT=$(HTTPS_PORT) HTTP3_PORT=$(HTTP3_PORT) DATABASE_PORT=$(DATABASE_PORT) MERCURE_PUBLIC_URL=$(MERCURE_PUBLIC_URL) docker compose
PHP_CS_FIXER = ghcr.io/php-cs-fixer/php-cs-fixer:3-php8.5

.PHONY: help
help: ## Display this help message
	@grep -E '^[a-zA-Z0-9_-]+:.*?## .*$$' $(MAKEFILE_LIST) | sort | awk 'BEGIN {FS = ":.*?## "}; {printf "\033[36m%-30s\033[0m %s\n", $$1, $$2}'

.PHONY: pull
pull: ## Pull the docker images
	@$(DOCKER_COMPOSE) pull --ignore-pull-failures

.PHONY: build
build: ## Build the docker images
	@$(DOCKER_COMPOSE) build

.PHONY: reset
reset: ## Reset (or create) the database
	@$(DOCKER_COMPOSE) exec php composer reset

.PHONY: reset-test
reset-test: ## Reset (or create) the test database
	@$(DOCKER_COMPOSE) exec php composer reset-test

.PHONY: cli
cli: ## Open a shell in the PHP container
	@$(DOCKER_COMPOSE) exec php bash

vendor/:
	@$(DOCKER_COMPOSE) run --rm --no-deps php composer install

.PHONY: up
up: ## Start the containers
	@$(DOCKER_COMPOSE) up -d --remove-orphans --wait

.PHONY: down
down: ## Stop the containers
	@$(DOCKER_COMPOSE) down --remove-orphans

.configured:
	$(MAKE) first_run
	touch .configured

.PHONY: run
run: .configured up ## Run the project. Build the images and create the database if needed

.infra/docker/tls/cert.pem:
	mkdir -p .infra/docker/tls
	mkcert -cert-file .infra/docker/tls/cert.pem -key-file=.infra/docker/tls/cert.key localhost 127.0.0.1

.PHONY: first_run
first_run: .infra/docker/tls/cert.pem pull build vendor/ up reset

.PHONY: clean
clean: ## Stop the containers and remove all the data
	$(DOCKER_COMPOSE) down -v
	rm -rf \
		.configured \
		.infra/docker/tls/cert.* \
		.php-cs-fixer.cache \
		.phpunit.cache \
		var \
		vendor

.PHONY: cs
cs: ## Fix code style
	@docker run --rm -v $(PWD):/app -w /app $(PHP_CS_FIXER) fix

.PHONY: cs-check
cs-check: ## Check code style without writing (what the CI runs)
	@docker run --rm -v $(PWD):/app -w /app $(PHP_CS_FIXER) check --diff

.PHONY: test
test: vendor/ ## Run the test suite
	@$(DOCKER_COMPOSE) exec -T php ./vendor/bin/phpunit --testdox --colors=always

.PHONY: e2e
e2e: ## Run the end-to-end tests (Playwright) against the running app, after `make reset`
	@$(DOCKER_COMPOSE) run --rm playwright sh -c 'npm ci --no-audit --no-fund && npx playwright test'

.PHONY: screenshots
screenshots: ## Take the screenshots of the features page (Playwright) from the running app, after `make reset`
	@$(DOCKER_COMPOSE) run --rm playwright sh -c 'npm ci --no-audit --no-fund && npx playwright test -c screenshots/screenshots.config.ts'

.PHONY: stan
stan: vendor/ ## Run the static analysis
	@$(DOCKER_COMPOSE) exec -T php ./vendor/bin/phpstan analyse --ansi --memory-limit 1G

.PHONY: lint
lint: ## Lint the container, the YAML files, the Twig templates and the Doctrine mapping
	@$(DOCKER_COMPOSE) exec -T php bin/console lint:container
	@$(DOCKER_COMPOSE) exec -T php bin/console lint:yaml --parse-tags config
	@$(DOCKER_COMPOSE) exec -T php bin/console lint:twig templates
	@$(DOCKER_COMPOSE) exec -T php bin/console doctrine:schema:validate

.PHONY: qa
qa: cs-check lint stan test ## Run every check the CI runs
