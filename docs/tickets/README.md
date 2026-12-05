# Fiches tickets

| # | Ticket | Séances | Briques intégrées |
|---|---|---|---|
| 0 | Prise en main du starter (ci-dessous) | 1 | Docker, JWT, API Platform, Angular |
| 1 | [Inscription et jauge](01-inscription-jauge.md) | 2 | Doctrine (transactions, verrous), API Platform |
| 2 | [Paiement Stripe + webhook](02-paiement-stripe.md) | 2 | Stripe (API + webhooks signés) |
| 3 | [Billet PDF + QR code par mail](03-billet-pdf-mail.md) | 2 | Messenger, RabbitMQ, PDF, QR code, Mailer |
| – | Tests et CI | 1 | PHPUnit, Vitest, GitHub Actions |
| 4 | [Bonus au choix](04-bonus.md) | – | PWA, E2E, Keycloak, déploiement |
| – | Démo de bout en bout | 1 | depuis un clone propre |

## Ticket 0 : prise en main

- [ ] `docker compose up` fonctionne, vous vous connectez sur http://localhost:4200 et voyez 3 événements.
- [ ] Dans Swagger UI (http://localhost:8000/api/docs), vous obtenez un token puis créez un événement avec le compte admin.
- [ ] `app:mail:test (make mail-test)`: le mail arrive dans Mailpit. Recommencez avec le worker arrêté (`docker compose stop worker`) : où est le mail ? Que se passe-t-il au redémarrage du worker ?
- [ ] Vous poussez le dépôt sur GitHub et la CI est verte.
- [ ] Vous savez expliquer le trajet d'une requête : navigateur → proxy Angular → firewall JWT → API Platform → Doctrine.

## Définition de « terminé » (valable pour chaque ticket)

Un ticket est terminé quand :

1. Tous ses critères d'acceptation sont vérifiés.
2. **Au moins un test automatisé** couvre la règle métier principale (voir `api/tests/Api/EventTest.php` pour l'exemple).
3. La CI est verte, y compris le job `smoke`.
4. Ça marche **depuis un clone propre** : `docker compose down -v && docker compose up` suffit. Pas de commande manuelle oubliée, et les migrations sont commitées.
5. Aucun secret dans le dépôt : les clés vont dans `api/.env.local` ou dans le `.env` racine, tous deux ignorés par Git.
6. Le **comportement en cas de panne** du service tiers est prévu et démontrable (voir chaque fiche).

## Évaluation (rappel)

- Démo de bout en bout depuis un clone propre.
- Robustesse des intégrations : on coupera un service pendant la démo.
- Qualité du pipeline CI.
- Oral court : vous devez pouvoir expliquer en détail **une** intégration, au choix de l'enseignant.
