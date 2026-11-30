#!/bin/bash
CURRENT_USER := $(shell id -u):$(shell id -g)
include api/.env

help: # lists commands
	printf "hoola"

up: # inits dev environment
	docker-compose up -d --build

down: # unmount dev environment
	docker-compose down

init-be: # inits php app
	docker-compose run --no-deps api composer install

enter-be: # execs shell inside php container
	docker-compose exec api /bin/bash

enter-db:
	docker-compose exec mysql mysql -u$(DB_USER) -p$(DB_PWD) $(DB_NAME)

enter-redis:
	docker-compose exec redis redis-cli

render/%:
	docker-compose exec api php config/console.php invoice:render 22 $*

test: test-static test-unit test-front test-integration

test-front: # typechecks and runs the frontend tests
	docker-compose run --rm --no-deps frontend sh -c "npm run typecheck && npm run test:run"

COMPOSE_TEST := docker-compose -f docker-compose.yml -f docker-compose.test.yml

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
	docker-compose exec -T redis redis-cli -n 1 flushdb

test-unit:
	docker-compose run api vendor/bin/phpunit --colors=always --testsuite unit

test-static:
	docker-compose run api vendor/bin/phpcs src/ --standard=PSR12

migration: create-migration

create-migration:
	docker-compose run -u $(CURRENT_USER) api vendor/bin/phinx create $(name) --configuration=config/phinx.php

migrate:
	docker-compose run -u $(CURRENT_USER) api vendor/bin/phinx migrate --configuration=config/phinx.php -e development

run-command:
	docker-compose run -u $(CURRENT_USER) api php config/console.php $(command)

retry-failed-events: # queues the events the worker gave up on again
	docker-compose exec api php config/console.php events:retry-failed
