# Ticket 1 : inscription à un événement avec gestion de la jauge

**En tant que** membre connecté,
**je veux** m'inscrire à un événement,
**afin de** réserver ma place, sans que l'événement dépasse sa capacité.

## Critères d'acceptation

### API

- [ ] Un utilisateur connecté peut s'inscrire à un événement à venir.
- [ ] Il ne peut pas s'inscrire deux fois au même événement : l'API répond avec une erreur explicite, pas une erreur 500.
- [ ] Quand la jauge (`capacity`) est atteinte, l'inscription est refusée avec un message clair.
- [ ] Chaque événement expose son nombre de **places restantes** dans `GET /api/events` et `GET /api/events/{id}`.
- [ ] Un utilisateur peut consulter **ses** inscriptions, mais pas celles des autres.
- [ ] Un utilisateur peut annuler son inscription, ce qui libère la place.
- [ ] Un événement passé n'accepte plus d'inscription.

### Concurrence (le cœur du ticket)

- [ ] **Deux inscriptions simultanées sur la dernière place : une seule réussit.**
  Vous devez pouvoir le démontrer, par exemple avec un script qui lance N requêtes en parallèle (`xargs -P`, `ab`, un petit script...) sur un événement de jauge 3 (« Atelier réparation vélo »). Résultat attendu : exactement 3 inscrits.
- [ ] Le doublon (même utilisateur, même événement) est aussi garanti **par la base**, pas seulement par le code PHP.

### Front

- [ ] La liste affiche les places restantes, ainsi qu'un état « Complet » et « Inscrit ».
- [ ] Un bouton « S'inscrire » ou « Annuler » met la liste à jour sans recharger la page.
- [ ] Les erreurs de l'API (complet, déjà inscrit...) sont affichées lisiblement.

### Tests

- [ ] Test PHPUnit : inscription refusée quand la jauge est atteinte.
- [ ] Test PHPUnit : un utilisateur ne voit pas les inscriptions des autres.

## Pistes

- Entité `Registration` (utilisateur, événement, date, statut). Pensez au statut dès maintenant : le ticket 2 ajoutera « en attente de paiement ».
- API Platform : opération `Post` avec un *State Processor* personnalisé, ou une sous-ressource `/api/events/{id}/registrations`.
- Concurrence : `$em->wrapInTransaction()` + verrou pessimiste (`LockMode::PESSIMISTIC_WRITE`) sur l'événement, et contrainte d'unicité `(user, event)`.
- Branche `sqlite` : SQLite ne gère pas `SELECT ... FOR UPDATE`, mais il sérialise toutes les écritures. Vérifiez que votre démonstration de concurrence tient quand même, et sachez expliquer pourquoi.
- Les places restantes peuvent être calculées (requête `COUNT`) ou stockées (compteur). Quels sont les avantages et risques de chaque approche ?

## À savoir expliquer à l'oral

Que se passe-t-il, requête SQL par requête SQL, quand deux personnes cliquent en même temps sur la dernière place ?
