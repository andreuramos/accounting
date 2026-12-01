#!/bin/bash
CURRENT_USER := $(shell id -u):$(shell id -g)
export UID := $(shell id -u)
export GID := $(shell id -g)
include api/.env

# Auto detect whether to use docker compose or docker-compose depending on installed version
ifndef DOCKER_COMPOSE
DOCKER_COMPOSE := $(shell docker compose version >/dev/null 2>&1 && echo "docker compose" || echo "docker-compose")
endif

help: # lists commands
	printf "hoola"

up: # inits dev environment
	$(DOCKER_COMPOSE) up -d --build

down: # unmount dev environment
	$(DOCKER_COMPOSE) down

init-be: # inits php app
	$(DOCKER_COMPOSE) run --no-deps api composer install

init-front: # installs the frontend dependencies, as locked in package-lock.json
	$(DOCKER_COMPOSE) run --rm --no-deps frontend npm ci --no-audit --no-fund

enter-be: # execs shell inside php container
	$(DOCKER_COMPOSE) exec api /bin/bash

enter-db:
	$(DOCKER_COMPOSE) exec mysql mysql -u$(DB_USER) -p$(DB_PWD) $(DB_NAME)

enter-redis:
	$(DOCKER_COMPOSE) exec redis redis-cli

render/%:
	$(DOCKER_COMPOSE) exec api php config/console.php invoice:render 22 $*

test: test-static test-unit test-front test-integration

test-front: # typechecks and runs the frontend tests
	$(DOCKER_COMPOSE) run --rm --no-deps frontend sh -c "npm run typecheck && npm run test:run"

COMPOSE_TEST := $(DOCKER_COMPOSE) -f docker-compose.yml -f docker-compose.test.yml

test-integration: # runs integration tests on a throwaway stack (ENV=TEST), removed afterwards
	mkdir -p api/tmp
	$(COMPOSE_TEST) up -d --build mysql-test api-test nginx-test; \
	status=$$?; \
	if [ $$status -eq 0 ]; then $(MAKE) --no-print-directory test-integration-wait-db; status=$$?; fi; \
	if [ $$status -eq 0 ]; then $(COMPOSE_TEST) run --rm api-test vendor/bin/phinx migrate --configuration=config/phinx.php -e testing; status=$$?; fi; \
	if [ $$status -eq 0 ]; then $(COMPOSE_TEST) run --rm api-test vendor/bin/phpunit --colors=always --testsuite integration; status=$$?; fi; \
	$(MAKE) --no-print-directory test-integration-clean; \
	exit $$status

test-integration-wait-db:
	@echo "waiting for mysql-test..."
	@for i in $$(seq 1 90); do \
		$(COMPOSE_TEST) exec -T mysql-test mysqladmin ping -h 127.0.0.1 -uaccounting -paccpwd --silent >/dev/null 2>&1 && exit 0; \
		sleep 1; \
	done; echo "mysql-test did not start"; exit 1

test-integration-clean: # removes the test containers (and so the test database) and the test Redis data
	$(COMPOSE_TEST) stop mysql-test api-test nginx-test
	$(COMPOSE_TEST) rm -f mysql-test api-test nginx-test
	$(DOCKER_COMPOSE) exec -T redis redis-cli -n 1 flushdb

test-unit:
	$(DOCKER_COMPOSE) run api vendor/bin/phpunit --colors=always --testsuite unit

test-static:
	$(DOCKER_COMPOSE) run api vendor/bin/phpcs src/ --standard=PSR12

migration: create-migration

create-migration:
	$(DOCKER_COMPOSE) run -u $(CURRENT_USER) api vendor/bin/phinx create $(name) --configuration=config/phinx.php

migrate:
	$(DOCKER_COMPOSE) run -u $(CURRENT_USER) api vendor/bin/phinx migrate --configuration=config/phinx.php -e development

run-command:
	$(DOCKER_COMPOSE) run -u $(CURRENT_USER) api php config/console.php $(command)

retry-failed-events: # queues the events the worker gave up on again
	$(DOCKER_COMPOSE) exec api php config/console.php events:retry-failed
