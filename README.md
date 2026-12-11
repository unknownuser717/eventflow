# EventFlow : billetterie associative

Starter du module **Développement intégré** (BUT 3).
Le starter fournit le socle technique : une API, un front, une authentification et l'infrastructure.
Votre travail consiste à **intégrer des briques hétérogènes** (paiement, files de messages, génération de documents, mail...) en suivant les [fiches tickets](docs/tickets/).

| Brique | Techno | URL en local |
|---|---|---|
| Front | Angular 22 | http://localhost:4200 |
| API + doc OpenAPI | Symfony 7.4 LTS + API Platform 5 | http://localhost:8000/api/docs |
| Base de données | PostgreSQL 16 (branche `sqlite` : SQLite) | `localhost:5432` (eventflow / eventflow) |
| File de messages | RabbitMQ 4 | http://localhost:15672 (guest / guest) |
| Boîte mail de dev | Mailpit | http://localhost:8025 |

Comptes de démo : `user@eventflow.test`, `admin@eventflow.test` et `scanner@eventflow.test` (contrôle des billets, ticket 4A), mot de passe `password`.

---

## Démarrage

Prérequis : **Git** et **Docker Desktop** (ou Docker Engine + Compose v2). Rien d'autre : ni PHP, ni Node, ni Postgres sur votre machine.

```bash
git clone <url-du-depot> eventflow
cd eventflow
docker compose up
```

Le premier lancement prend 3 à 5 minutes (téléchargement des images, `composer install`, `npm ci`).
C'est prêt quand http://localhost:4200 affiche la page de connexion.

Le conteneur `api` prépare tout seul, à chaque démarrage :
dépendances, clés JWT, attente de la base, migrations, files RabbitMQ, données de démo.

### Windows

- Activez le backend **WSL 2** dans Docker Desktop.
- Pour de meilleures performances, clonez le dépôt **dans WSL** (`\\wsl$\Ubuntu\home\...`) plutôt que dans `C:\`.
- Fins de ligne et droits d'exécution : l'image Docker répare elle-même `docker-entrypoint.sh`, et `.gitattributes` force les fins de ligne LF. Récupérez quand même le projet avec **`git clone`** plutôt qu'en ZIP : un ZIP ne permet pas de récupérer les mises à jour (`git pull`) ni de pousser votre travail.

### macOS : base de données capricieuse ? Branche `sqlite`

Si PostgreSQL pose problème (conteneur qui redémarre en boucle, volume corrompu, puce Apple Silicon...), utilisez la branche `sqlite` :

```bash
git checkout sqlite
docker compose down -v      # repart de zéro
docker compose up
```

Sur cette branche, la base est un simple fichier SQLite géré par l'API : il n'y a plus de service `database`. Tout le reste est identique (RabbitMQ, Mailpit, front, CI).
⚠️ **Choisissez une branche et restez-y** : les migrations Doctrine ne sont pas compatibles entre PostgreSQL et SQLite. Pour changer de branche, repartez de zéro avec `docker compose down -v`.

### Ports déjà utilisés ?

Copiez `.env.example` en `.env` (à la racine) et changez les ports concernés.

---

## Architecture

```mermaid
flowchart LR
    B[Navigateur] -->|:4200| F[front<br/>Angular dev server]
    F -->|proxy /api| A[api<br/>Symfony + API Platform<br/>FrankenPHP]
    A --> DB[(database<br/>PostgreSQL)]
    A -->|dépose des messages| Q[[rabbitmq]]
    Q --> W[worker<br/>messenger:consume]
    W -->|SMTP| M[mailpit]
    W --> DB
    S[Stripe] -.->|webhook, via stripe CLI<br/>profil "stripe"| A
```

- **front** : en dev, le serveur Angular relaie `/api/*` vers l'API ([proxy.conf.js](front/proxy.conf.js)), donc pas de souci de CORS.
- **api** : FrankenPHP = serveur web + PHP dans un seul conteneur. Le code est monté depuis `./api`, et les modifications sont prises en compte sans redémarrage.
- **worker** : même image que l'API. Il traite les messages asynchrones (mails, futurs billets PDF...) et redémarre automatiquement s'il plante.
- **Authentification** : `POST /api/login` renvoie un JWT. Le front le stocke et l'[intercepteur](front/src/app/core/auth.interceptor.ts) l'ajoute à chaque appel `/api`. En cas de 401, retour à la page de connexion.

### Où est quoi

```
api/
  src/Entity/Event.php            seule entité métier (+ règles d'accès API Platform)
  src/Entity/User.php             utilisateur (non exposé dans l'API)
  src/Command/SeedCommand.php     données de démo (app:seed)
  src/Command/MailTestCommand.php test de la chaîne mail asynchrone
  src/Controller/HealthController.php   /health : à enrichir (robustesse)
  config/packages/security.yaml   firewalls JWT
  config/packages/messenger.yaml  files async / failed, routage des messages
  migrations/                     migrations Doctrine
  tests/Api/                      tests d'API (exemple à imiter)
front/
  src/app/core/                   AuthService, intercepteur JWT, guard
  src/app/events/                 liste des événements
  src/app/login/                  page de connexion
docs/tickets/                     ce que vous devez construire
.github/workflows/ci.yml          pipeline CI
compose.yaml                      tous les services
```

---

## Raccourcis `make`

Un [Makefile](Makefile) regroupe les commandes courantes. Tapez `make` pour la liste complète.

```bash
make up                                  # démarre tout et affiche les URL
make down                                # arrête (les données sont conservées)
make reset                               # ⚠ repart de zéro (base comprise)
make logs s=worker                       # logs d'un service
make entity n=Registration               # crée / modifie une entité
make migration && make migrate           # génère puis applique une migration
make component n=events/event-detail     # crée un composant Angular
make require p=stripe/stripe-php         # ajoute une dépendance PHP
make test                                # tous les tests
make ci                                  # lint + tests, comme la CI
```

**`make` sous Windows** : il n'est pas installé par défaut. Deux options :
- travailler dans **WSL** (recommandé, voir plus haut) : `sudo apt install make` ;
- ou l'installer pour Git Bash : `winget install ezwinports.make`, puis lancer les commandes depuis **Git Bash** (pas PowerShell).

Sans `make`, toutes les commandes restent utilisables telles quelles (section suivante).

## Commandes utiles

Toutes les commandes PHP s'exécutent **dans le conteneur** :

```bash
docker compose exec api php bin/console              # liste des commandes Symfony
docker compose exec api php bin/console make:entity  # créer / modifier une entité
docker compose exec api php bin/console make:migration
docker compose exec api php bin/console doctrine:migrations:migrate
docker compose exec api composer require stripe/stripe-php
docker compose exec api php bin/phpunit              # tests API
docker compose exec api vendor/bin/php-cs-fixer fix  # corrige le style PHP

docker compose exec front npm test -- --watch=false  # tests front
docker compose exec front npm run lint               # lint front
docker compose exec front npm install <paquet>       # ajouter une dépendance front

docker compose exec api php bin/console app:mail:test moi@test.fr   # mail via RabbitMQ -> Mailpit
docker compose exec api php bin/console messenger:failed:show       # messages en échec
docker compose exec api tail -f var/log/dev.log                     # logs Symfony

docker compose logs -f worker      # suivre le worker
docker compose stop rabbitmq       # simuler une panne... puis observer !
docker compose down -v             # tout supprimer, base comprise (repartir de zéro)
```

**Autocomplétion dans l'IDE** : `vendor/` vit dans un volume Docker (bien plus rapide). Pour que VS Code / PhpStorm voient les classes Symfony, faites une copie locale : `docker compose cp api:/app/vendor ./api/`. Le dossier est ignoré par Git, refaites la copie après un `composer require`.

### Tester l'API à la main

Swagger UI : http://localhost:8000/api/docs. Appelez `POST /api/login`, copiez le `token`, puis cliquez sur **Authorize**.

```bash
TOKEN=$(curl -s -X POST localhost:8000/api/login -H 'Content-Type: application/json' \
  -d '{"email":"user@eventflow.test","password":"password"}' | jq -r .token)
curl -s localhost:8000/api/events -H "Authorization: Bearer $TOKEN"
```

---

## Ticket 4A : contrôle des billets

Page **Contrôle** (`/controle`) pour les bénévoles à l'entrée : la caméra du téléphone lit le QR code du billet (son UUID) et l'écran devient **vert** (valide), **orange** (déjà utilisé, avec l'heure du premier scan) ou **rouge** (inconnu), avec une vibration, puis revient au scan après 2 s. Le front est une **PWA** installable.

**Compte** : `scanner@eventflow.test` / `password` (`ROLE_SCANNER`). Les admins y ont aussi accès (`role_hierarchy` : admin > scanner > utilisateur). Le lien « Contrôle » n'apparaît que pour ces deux rôles ; un simple participant est renvoyé vers `/events`, et l'API refuse de toute façon ses scans (403).

**Parcours de démo**
1. Avec `user@eventflow.test`, inscrivez-vous à un événement gratuit : le billet PDF arrive dans Mailpit (http://localhost:8025).
2. Connectez-vous avec `scanner@eventflow.test`, ouvrez **Contrôle**, présentez le QR code du PDF à la caméra : **vert**.
3. Présentez-le une deuxième fois : **orange**, « Premier scan à … ».
4. Saisissez un code au hasard dans « Code du billet » (secours si la caméra est refusée ou absente) : **rouge**.

**Un billet n'est validé qu'une fois, même avec deux scanners simultanés.** L'API ([TicketScanController](api/src/Controller/TicketScanController.php)) fait un seul `UPDATE ticket SET used_at = … WHERE id = … AND used_at IS NULL` et regarde le nombre de lignes modifiées (1 : valide, 0 : déjà utilisé). Démonstration :

```bash
make scan-concurrency n=10    # 10 scans simultanés du même billet -> 1 « valid », 9 « already_used »
```

| Réponse de `POST /api/tickets/{uuid}/scan` | Cas |
|---|---|
| `200 {"status":"valid","event":…,"participant":…}` | premier scan d'un billet confirmé ou payé |
| `409 {"status":"already_used","firstScanAt":"2026-…T…+00:00"}` | billet déjà scanné |
| `404 {"status":"unknown"}` | billet inexistant, UUID mal formé, inscription non confirmée |

**Tester sur un téléphone.** Le navigateur n'ouvre la caméra qu'en **HTTPS** (ou sur `localhost`). Exposez le front par un tunnel HTTPS, l'API reste joignable via le proxy Angular :

```bash
cloudflared tunnel --url http://localhost:4200     # ou : ngrok http 4200
```

Ouvrez l'URL `https://….trycloudflare.com` affichée sur le téléphone. Ces domaines sont déjà autorisés par `allowedHosts` dans [angular.json](front/angular.json) ; pour un autre tunnel, ajoutez son domaine à cette liste.

**PWA (installation, service worker).** Le service worker n'est actif que dans le build de **production** (`ng serve` de développement le désactive). Pour essayer l'installation :

```bash
docker compose stop front
docker compose run --rm -p 4200:4200 front npx ng serve -c production --host 0.0.0.0
```

Puis « Installer l'application » dans le navigateur (ou « Ajouter à l'écran d'accueil »). `docker compose up -d front` relance ensuite le front habituel.

**Hors ligne (wifi de salle capricieux).** Si l'API est injoignable, le scan est mis en file dans le `localStorage` du téléphone et l'écran l'indique (« Hors ligne : scan enregistré »). Un compteur « N scans en attente » reste visible. Au retour du réseau (événement `online`, ou à la réouverture de la page), la file est rejouée automatiquement et les résultats apparaissent dans « Derniers scans », marqués « synchronisé ». Limites assumées : le verdict n'est connu qu'à la synchronisation (le bénévole laisse entrer sur la foi du billet), et l'heure enregistrée côté API est celle de la synchronisation.

Pour le tester : mode avion sur le téléphone (ou `docker compose stop api`), scannez, puis réactivez le réseau (ou `docker compose start api`).

---

## Design

Identité « billetterie associative » : chaleureuse et vivante, mais sobre. Les événements sont des **billets** (talon daté, encoches et perforation en CSS).

| Connexion | Événements | Mobile, mode sombre |
|---|---|---|
| ![Page de connexion](docs/design/login-light-1280.png) | ![Liste des événements](docs/design/events-light-1280.png) | ![Liste sur mobile en mode sombre](docs/design/events-dark-375.png) |

**Palette** (contrastes vérifiés WCAG AA, texte ≥ 4.5:1 et éléments d'interface ≥ 3:1) :

| Rôle | Clair | Sombre |
|---|---|---|
| Fond « papier » | `#FBF7F1` | `#16121C` |
| Texte « encre prune » | `#231A2E` | `#F5EFE6` |
| Accent vermillon (boutons, dates) | `#C2391F` | `#FF7A5C` |
| Moutarde (décor uniquement) | `#F2B33D` | `#F2B33D` |
| Jauge : libre / se remplit / presque plein | `#23834A` / `#A86200` / `#D1301F` | `#4CC27E` / `#F5A524` / `#FF6A55` |

**Typographie** : [Bricolage Grotesque](https://fontsource.org/fonts/bricolage-grotesque) pour les titres (expressive), [Atkinson Hyperlegible Next](https://fontsource.org/fonts/atkinson-hyperlegible-next) pour le texte (conçue pour la lisibilité). Toutes deux auto-hébergées via `@fontsource`, sans CDN.

**Organisation du CSS** : aucune librairie UI, uniquement des design tokens et des composants maison, importés depuis [front/src/styles.css](front/src/styles.css).

| Fichier | Contenu |
|---|---|
| `styles/tokens.css` | couleurs clair/sombre, espacements, rayons, ombres, typo, durées |
| `styles/base.css` | reset, typographie, focus visible, `.visually-hidden` |
| `styles/buttons.css` · `forms.css` · `badges.css` · `alerts.css` · `skeleton.css` | composants réutilisables (`.btn-primary`, `.input`, `.badge-full`, `.alert-success`, `.skeleton`...) |
| `styles/layout.css` · `login.css` · `events.css` | barre du haut, pied de page, pages |
| `styles/toasts.css` | notifications ([`ToastService`](front/src/app/core/toast.service.ts) : `toasts.success('Titre', 'message')`) |
| `styles/scan.css` | kit prêt pour la future page de contrôle (ticket 4) : `.scan-screen.scan-ok/.scan-warn/.scan-ko`, `.scan-pending` |
| `styles/motion.css` | micro-animations |

**Accessibilité** : mode sombre automatique (`prefers-color-scheme`), animations coupées avec `prefers-reduced-motion`, focus visible (y compris en contraste élevé), labels sur tous les champs, messages annoncés (`aria-live`, `role="alert"`), la couleur n'est jamais la seule information (badges à pastille de forme différente, jauge doublée d'un texte), cibles tactiles de 44 px. Mise en page pensée mobile d'abord, vérifiée à 320, 375, 768 et 1280 px.

---

## Tests et CI

| | Outil | Base utilisée |
|---|---|---|
| API | PHPUnit + `ApiTestCase` d'API Platform | SQLite jetable (`var/test.db`), recréée à chaque test |
| Front | Vitest (via `ng test`) | appels HTTP simulés |

La CI ([.github/workflows/ci.yml](.github/workflows/ci.yml)) lance trois jobs à chaque push :

1. **api** : style PHP, validation de la config Symfony et du mapping Doctrine, tests.
2. **front** : ESLint + Prettier, tests, build de production.
3. **smoke** : `docker compose up` sur une machine vierge, puis login, liste des événements, front et envoi d'un mail via RabbitMQ. **C'est exactement la démo finale.** Si ce job est vert, votre projet démarre depuis un clone propre.

---

## Dépannage

| Symptôme | Piste |
|---|---|
| `api` reste « starting » longtemps | Premier `composer install` en cours : `docker compose logs -f api` |
| `exec docker-entrypoint: no such file` | Image construite avant la correction des fins de ligne : `docker compose build --no-cache api`, puis `docker compose up` |
| `\r: command not found` dans un script lancé à la main | Fichier converti en CRLF par l'éditeur ou par Git : `git config --global core.autocrlf input`, puis re-cloner |
| `Permission denied` sur `./bin/console` | Utilisez `php bin/console ...` (c'est ce que font le Makefile et Docker) |
| La page Angular ne se recharge pas | La détection de changements par polling peut prendre 2 s. Sinon, `docker compose restart front` |
| Les mails n'arrivent pas | `docker compose logs worker` et http://localhost:15672 (file `messages`) |
| Postgres redémarre en boucle (Mac) | Branche `sqlite`, voir plus haut |
