# EventFlow : raccourcis pour les commandes Docker courantes.
# `make` (ou `make help`) affiche la liste des commandes.
#
# Windows : utilisez make depuis WSL ou Git Bash (voir README, section « Raccourcis make »).
# Les cibles avec paramètre s'utilisent ainsi : make component n=events/event-detail

.DEFAULT_GOAL := help
.PHONY: help up down restart reset build ps logs sh-api sh-front \
	sf entity migration migrate seed require \
	component service ng npm-install \
	test test-api test-front lint fix ci \
	mail-test worker-restart failed failed-retry queue tickets-resend scan-concurrency stripe vendor perms

DC   = docker compose
API  = $(DC) exec api
NODE = $(DC) exec front

# Arrête make avec un message clair quand un paramètre obligatoire manque
require-param = $(if $($(1)),,$(error Paramètre manquant : $(1)=...  Exemple : $(2)))

help: ## Affiche cette aide
	@awk 'BEGIN {FS = ":.*##"} /^##@/ {printf "\n\033[1m%s\033[0m\n", substr($$0, 5)} /^[a-zA-Z_-]+:.*##/ {printf "  \033[36m%-16s\033[0m %s\n", $$1, $$2}' $(MAKEFILE_LIST)

##@ Conteneurs

up: ## Démarre toute la stack en arrière-plan et attend qu'elle soit prête
	$(DC) up -d --wait
	@echo ""
	@echo "  Front     http://localhost:4200"
	@echo "  API docs  http://localhost:8000/api/docs"
	@echo "  Mailpit   http://localhost:8025"
	@echo "  RabbitMQ  http://localhost:15672  (guest / guest)"

down: ## Arrête et supprime les conteneurs (les données sont conservées)
	$(DC) down

restart: ## Redémarre les conteneurs (s=worker pour un seul service)
	$(DC) restart $(s)

reset: ## ⚠ Repart de zéro : supprime aussi la base et les dépendances, puis redémarre
	$(DC) down -v
	$(MAKE) up

build: ## Reconstruit l'image de l'API (après modification du Dockerfile)
	$(DC) build

ps: ## État des conteneurs
	$(DC) ps

logs: ## Suit les logs (s=worker pour un seul service)
	$(DC) logs -f --tail 100 $(s)

sh-api: ## Ouvre un shell dans le conteneur api
	$(API) sh

sh-front: ## Ouvre un shell dans le conteneur front
	$(NODE) sh

##@ Symfony (API)

sf: ## Lance une commande Symfony : make sf c="debug:router"
	$(call require-param,c,make sf c="debug:router")
	$(API) php bin/console $(c)

entity: ## Crée ou modifie une entité (interactif) : make entity n=Registration
	$(API) php bin/console make:entity $(n)

migration: ## Génère une migration à partir des changements d'entités
	$(API) php bin/console make:migration

migrate: ## Applique les migrations en attente
	$(API) php bin/console doctrine:migrations:migrate --no-interaction

seed: ## Recrée les comptes et événements de démo manquants
	$(API) php bin/console app:seed

require: ## Ajoute une dépendance PHP : make require p=stripe/stripe-php
	$(call require-param,p,make require p=stripe/stripe-php)
	$(API) composer require $(p)

##@ Angular (front)

component: ## Crée un composant : make component n=events/event-detail
	$(call require-param,n,make component n=events/event-detail)
	$(NODE) npx ng generate component $(n)

service: ## Crée un service : make service n=registrations/registration
	$(call require-param,n,make service n=registrations/registration)
	$(NODE) npx ng generate service $(n)

ng: ## Lance une commande Angular CLI : make ng c="generate guard core/admin"
	$(call require-param,c,make ng c="generate guard core/admin")
	$(NODE) npx ng $(c)

npm-install: ## Ajoute une dépendance front : make npm-install p=qrcode
	$(call require-param,p,make npm-install p=qrcode)
	$(NODE) npm install $(p)

##@ Tests et qualité

test: test-api test-front ## Lance tous les tests

test-api: ## Tests PHPUnit
	$(API) php bin/phpunit

test-front: ## Tests Angular (Vitest)
	$(NODE) npm test -- --watch=false

lint: ## Vérifie le style et la config (comme la CI)
	$(API) vendor/bin/php-cs-fixer check --diff
	$(API) php bin/console lint:container
	$(API) php bin/console doctrine:schema:validate --skip-sync
	$(NODE) npm run lint

fix: ## Corrige automatiquement le style PHP et front
	$(API) vendor/bin/php-cs-fixer fix
	$(NODE) npx prettier --write src

ci: lint test ## Rejoue en local les vérifications de la CI (hors smoke test)

##@ Asynchrone et intégrations

mail-test: ## Envoie un mail via RabbitMQ et le worker (à voir dans Mailpit)
	$(API) php bin/console app:mail:test

worker-restart: ## Redémarre le worker (à faire après avoir modifié un handler)
	$(DC) restart worker

failed: ## Liste les messages en échec
	$(API) php bin/console messenger:failed:show

failed-retry: ## Rejoue les messages en échec
	$(API) php bin/console messenger:failed:retry --force

queue: ## Ticket 3 : messages en attente dans RabbitMQ (file « messages »)
	$(DC) exec rabbitmq rabbitmqctl list_queues name messages

tickets-resend: ## Ticket 3 : redemande les billets non envoyés (après une panne de RabbitMQ)
	$(API) php bin/console app:tickets:resend-missing

stripe: ## Démarre la Stripe CLI (ticket 2, nécessite STRIPE_API_KEY dans .env)
	$(DC) --profile stripe up -d stripe
	@echo "Secret de signature à copier dans STRIPE_WEBHOOK_SECRET (api/.env.local) :"
	@sleep 5
	@$(DC) logs stripe | grep -o 'whsec_[A-Za-z0-9]*' | tail -1 || echo "Pas encore affiché : make logs s=stripe"

##@ Outils

vendor: ## Copie vendor/ en local pour l'autocomplétion de l'IDE
	$(DC) cp api:/app/vendor ./api/

perms: ## Linux/WSL : rend les fichiers générés par les conteneurs à votre utilisateur
	sudo chown -R $$(id -u):$$(id -g) api front

concurrency: ## Ticket 1 : N inscriptions simultanées, vérifie que la jauge tient (n=20)
	$(API) php bin/console app:concurrency-test --requests=$(or $(n),20)

scan-concurrency: ## Ticket 4A : N scans simultanés du même billet, vérifie qu'un seul est valide (n=10)
	$(API) php bin/console app:scan:concurrency --requests=$(or $(n),10)
