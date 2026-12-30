.PHONY: up down migrate seed test test-be test-fe lint

up:
	docker compose up -d postgres redis minio mailpit

down:
	docker compose down

migrate:
	cd backend && php artisan migrate --force

seed:
	cd backend && php artisan db:seed --force

test-be:
	cd backend && ./vendor/bin/pest && ./vendor/bin/phpstan analyse

test-fe:
	cd frontend && npm run typecheck && npm run test -- --run && npm run build

test: test-be test-fe

lint:
	cd backend && ./vendor/bin/pint --test
	cd frontend && npm run lint
