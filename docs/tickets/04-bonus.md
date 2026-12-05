# Ticket 4 : bonus (au choix, un ou plusieurs)

Chaque bonus doit respecter la même [définition de « terminé »](README.md) que les autres tickets : un test, une CI verte et une démo depuis un clone propre.

## A. PWA de contrôle des billets

**En tant que** bénévole à l'entrée, **je veux** scanner les QR codes avec mon téléphone **afin de** valider les billets.

- [ ] Le front est installable comme application (PWA : `ng add @angular/pwa`).
- [ ] Une page « Contrôle » est réservée à un rôle dédié (`ROLE_SCANNER` ou admin). Elle ouvre la caméra et lit les QR codes.
- [ ] L'API répond « valide », « déjà utilisé » (avec l'heure du premier scan) ou « inconnu ». Un billet ne peut être validé qu'**une fois**, même avec deux scanners simultanés.
- [ ] Bonus du bonus : en mode hors-ligne (wifi de salle capricieux), les scans sont mémorisés puis synchronisés au retour du réseau.

> La caméra exige HTTPS, sauf sur `localhost`. Pour tester sur un téléphone, un tunnel (cloudflared, ngrok...) ou un certificat local est nécessaire.

## B. Test de bout en bout (E2E)

- [ ] Playwright (ou Cypress) déroule le parcours complet : connexion → inscription → paiement Stripe en mode test → mail reçu. Vérifiez-le via l'API de Mailpit : `GET http://localhost:8025/api/v1/messages`.
- [ ] Le test E2E tourne dans la CI, après le job `smoke`.

## C. SSO avec Keycloak

- [ ] Un service `keycloak` est ajouté à `compose.yaml` (dans un profil), avec un *realm* importé automatiquement au démarrage : aucun clic manuel après un clone propre.
- [ ] Le front se connecte via OpenID Connect (redirection vers Keycloak). L'API valide les tokens Keycloak (`access_token` + `oidc` dans `security.yaml`).
- [ ] Les rôles Keycloak sont convertis en rôles Symfony.
- [ ] Si Keycloak tombe en panne, que voit l'utilisateur ?

## D. Déploiement

- [ ] Images de **production** : API (dépendances sans dev, cache préchauffé, mode worker FrankenPHP éventuel) et front (build statique servi par Caddy ou nginx).
- [ ] Un `compose.prod.yaml` (ou équivalent) lance la version de production. Les secrets passent par des variables d'environnement, jamais par l'image.
- [ ] La CI construit et publie les images (GitHub Container Registry).
- [ ] Bonus : déploiement réel sur une VM ou un PaaS, avec webhook Stripe pointant sur l'URL publique.
