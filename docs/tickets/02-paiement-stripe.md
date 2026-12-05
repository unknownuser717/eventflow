# Ticket 2 : paiement Stripe (mode test) et webhook

**En tant que** membre,
**je veux** payer ma place en ligne,
**afin que** mon inscription à un événement payant soit confirmée.

> ⚠️ **Mode test uniquement.** Clés `sk_test_...`, carte `4242 4242 4242 4242`, n'importe quelle date future et n'importe quel CVC.
> Les clés ne doivent **jamais** être commitées : utilisez `api/.env.local` et le `.env` racine.

## Critères d'acceptation

### Parcours

- [ ] Un événement peut avoir un prix (en centimes). Un événement gratuit ne passe pas par Stripe.
- [ ] S'inscrire à un événement payant crée une inscription **en attente de paiement**, qui **compte dans la jauge**.
- [ ] L'utilisateur est redirigé vers **Stripe Checkout**, paie, puis revient sur le front avec un message adapté (succès ou annulation).
- [ ] L'inscription passe à « payée » **uniquement grâce au webhook** `checkout.session.completed`, jamais grâce au retour du navigateur sur l'URL de succès. Expliquez pourquoi.

### Webhook

- [ ] `POST /api/webhooks/stripe` est accessible sans JWT. Pensez à `security.yaml`.
- [ ] La **signature** Stripe est vérifiée : une requête forgée ou modifiée est rejetée avec un 400.
- [ ] Le webhook est **idempotent** : le même événement Stripe reçu deux fois ne déclenche pas deux traitements (rejouez-le avec `stripe events resend <id>`).
- [ ] Le webhook répond vite. Tout traitement long (billet, mail : ticket 3) part en asynchrone.

### Robustesse

- [ ] **Stripe injoignable** (simulez-le avec une mauvaise clé ou sans réseau) : l'utilisateur voit un message compréhensible, pas une erreur 500, et peut réessayer plus tard.
- [ ] Une inscription restée « en attente » trop longtemps (paiement abandonné) finit par libérer sa place. Le délai est à fixer et à justifier : commande planifiée, expiration de la session Checkout...
- [ ] Un échec de paiement ou une annulation laisse un état cohérent.

### Tests

- [ ] Test PHPUnit du webhook avec une signature invalide : 400.
- [ ] Test PHPUnit du webhook avec un événement valide : l'inscription passe à « payée ». Signez vous-même le contenu dans le test, sans appeler Stripe.

## Mise en place

1. Créez un compte Stripe et récupérez les clés de **test** dans le Dashboard (Developers > API keys).
2. `docker compose exec api composer require stripe/stripe-php`
3. Dans `api/.env.local` : `STRIPE_SECRET_KEY=sk_test_...`
4. Dans le `.env` racine : `STRIPE_API_KEY=sk_test_...`, puis `docker compose --profile stripe up -d stripe`.
5. `docker compose logs stripe` affiche le secret de signature `whsec_...` : mettez-le dans `STRIPE_WEBHOOK_SECRET` (`api/.env.local`).
6. Le conteneur `stripe` relaie les webhooks vers `http://api:8000/api/webhooks/stripe`. Pour en déclencher un à la main : `docker compose exec stripe stripe trigger checkout.session.completed`.

## Pistes

- Isolez Stripe derrière une interface à vous (`PaymentGateway`), ce qui simplifie les tests et le changement de prestataire.
- Pour l'idempotence, mémorisez l'identifiant des événements Stripe déjà traités.
- `FRONT_URL` (dans `api/.env`) sert à construire `success_url` et `cancel_url`.

## À savoir expliquer à l'oral

Le trajet complet d'un paiement, avec qui appelle qui et dans quel ordre. Pourquoi faire confiance au webhook plutôt qu'au navigateur ? À quoi sert la signature ?
