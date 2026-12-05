# Ticket 3 : billet PDF avec QR code, envoyé par mail en asynchrone

**En tant que** participant,
**je veux** recevoir mon billet par mail dès mon inscription confirmée,
**afin de** le présenter à l'entrée de l'événement.

## Critères d'acceptation

### Fonctionnel

- [ ] Quand une inscription est confirmée (payée, ou gratuite), un **billet** est créé avec un identifiant **unique et non devinable**.
- [ ] Un PDF est généré : nom de l'événement, date, lieu, email du participant, et **QR code** contenant l'identifiant du billet.
- [ ] Le PDF est envoyé **en pièce jointe** par mail. Vérification dans Mailpit : http://localhost:8025.
- [ ] Depuis le front, le participant peut retélécharger son billet. Il ne peut pas télécharger celui d'un autre (403).

### Asynchrone

- [ ] La génération du PDF et l'envoi du mail ne se font **pas** dans la requête HTTP (inscription ou webhook Stripe). Un message Messenger est déposé dans la file `async` (RabbitMQ) et le **worker** s'en charge.
- [ ] Le temps de réponse du webhook ou de l'inscription ne dépend pas de la génération du PDF.

### Robustesse : la démo coupera des services

- [ ] **Worker arrêté** (`docker compose stop worker`) : les inscriptions fonctionnent toujours, les messages s'accumulent dans RabbitMQ (visibles sur http://localhost:15672), puis sont tous traités au redémarrage du worker.
- [ ] **Serveur mail en panne** (`docker compose stop mailpit`) : le message est retenté (voir `retry_strategy` dans `messenger.yaml`), puis atterrit dans la file `failed`. Une fois Mailpit relancé, `messenger:failed:retry` envoie le billet.
- [ ] **Pas de doublon** : si un message est retraité (nouvelle tentative, webhook reçu deux fois), le participant ne reçoit pas deux billets différents.
- [ ] **RabbitMQ en panne** pendant une inscription : quel comportement avez-vous choisi ? Il doit être cohérent et justifié à l'oral.

### Tests

- [ ] Test PHPUnit : confirmer une inscription **dépose** bien un message dans le transport `async`. En test, le transport est `in-memory://`, voir `messenger.yaml`.
- [ ] Test PHPUnit du *handler* : il produit un PDF non vide et envoie un mail avec une pièce jointe (`assertEmailCount`, `assertEmailAttachmentCount`...).

## Pistes

- Message `App\Message\GenerateTicket` (avec l'**id** de l'inscription, pas l'entité entière) et son handler `#[AsMessageHandler]`. Routez-le vers `async` dans `messenger.yaml`.
- PDF : `dompdf/dompdf`, qui transforme un template Twig en PDF. QR code : `endroid/qr-code`.
- Identifiant de billet : UUID v4 ou v7 (`symfony/uid`), ou jeton signé.
- Le worker ne recharge pas votre code automatiquement : après une modification du handler, lancez `docker compose restart worker`.

## À savoir expliquer à l'oral

Le trajet d'un message, de la requête HTTP jusqu'à la boîte mail. Ce qui se passe quand chaque maillon tombe en panne : worker, RabbitMQ, SMTP.
