.PHONY: up down logs seed admin dev-api dev-web dev-queue test test-api test-web e2e lint openapi backup

up:         ## Build and start the full stack with Mailpit
	docker compose --profile dev up -d --build
down:       ## Stop the stack (data volumes are kept)
	docker compose --profile dev down
logs:
	docker compose logs -f --tail=100
seed:       ## Roles, plans and, when APP_ENV=local, the two demo schools
	docker compose exec app php artisan db:seed --force
admin:      ## make admin EMAIL=you@example.com NAME="Your Name"
	docker compose exec app php artisan platform:create-admin "$(EMAIL)" "$(NAME)"

dev-api:    ## Without Docker: API on :8000
	cd backend && php artisan serve --port=8000
dev-web:    ## Without Docker: web app on :5180, proxying /api to :8000
	cd frontend && npm run dev
dev-queue:
	cd backend && php artisan queue:work

test: test-api test-web
test-api:
	cd backend && php artisan test
test-web:
	cd frontend && npm run typecheck && npm run lint && npm test
e2e:        ## Needs a scratch database named in E2E_DB_DATABASE (see README)
	cd frontend && npm run e2e
lint:
	cd backend && vendor/bin/pint --test && composer analyse
openapi:    ## Regenerate docs/openapi.json after changing an endpoint
	cd backend && php artisan openapi:export
backup:     ## Encrypted dump into BACKUP_DIR
	docker compose --profile backup run --rm backup
