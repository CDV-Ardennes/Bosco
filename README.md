# Bosco

Une application Web et Mobile pour gérer le matériel associatif : inventaires,
disponibilité, réservation, signalement de casse, suivi des remplacements et
entretiens.

## Lancer le projet

### Prérequis

- Docker avec Docker Compose
- `make`
- [`mkcert`](https://github.com/FiloSottile/mkcert), pour le certificat HTTPS
  local

PHP, PostgreSQL et Gotenberg (qui fabrique les documents PDF, voir
[l'ADR 0032](.docs/architecture/0032-pdf-documents-with-gotenberg.md)) tournent
dans les conteneurs. Il n'est pas nécessaire de les installer sur la machine.

### Démarrer

```sh
make run
```

Au premier lancement, cette commande crée le certificat local, construit les
images, installe les dépendances et crée la base de données. L'application
répond ensuite sur https://localhost.

Si les ports 80, 443 ou 5432 sont déjà pris, changez-les :

```sh
make up HTTP_PORT=8080 HTTPS_PORT=8443 HTTP3_PORT=8443 DATABASE_PORT=5433
```

### Se connecter

Les utilisateurs se connectent avec Coupée, le SSO du CDV Ardennes
([ADR 0034](.docs/architecture/0034-single-sign-on-with-openid-connect.md)) :
l'adresse e-mail du compte Coupée doit être celle d'un utilisateur de Bosco.
Pour se connecter avec Coupée en local, mettez le secret du client `bosco` dans
`.env.dev.local` :

```sh
OIDC_CLIENT_SECRET=...
```

Le client `bosco` du realm `coupee` doit accepter l'URL de retour
`https://localhost/oidc/check` et les URL de déconnexion `https://localhost/` et
`https://localhost/login`
(avec le port, si vous en changez).

`make reset` charge des comptes de démonstration. Sans Coupée, l'environnement
de développement connecte un compte par son adresse :
https://localhost/_dev/connexion/cvvfcm@example.com.

| Compte                            | Rôle                                                                                 |
|-----------------------------------|--------------------------------------------------------------------------------------|
| `admin@example.com`               | Super administrateur de la plateforme                                                |
| `cvvfcm@example.com`              | Administrateur du Club de Voile des Vieilles-Forges de Charleville-Mézières (CVVFCM) |
| `ski-lanildut@example.com`        | Administrateur du Ski club de Lanildut                                               |
| `membre-cvvfcm@example.com`       | Membre du CVVFCM, sans droit d'administration                                        |
| `membre-ski-lanildut@example.com` | Membre du Ski club de Lanildut, sans droit d'administration                          |

Le Ski club de Lanildut est aussi la démo publique : le bouton « Essayer la
démo » de la page d'accueil connecte à son compte administrateur
([ADR 0033](.docs/architecture/0033-public-site-and-demo.md)).
`bin/console app:demo:reset` le remet à zéro.

### Commandes utiles

| Commande           | Effet                                                                          |
|--------------------|--------------------------------------------------------------------------------|
| `make help`        | Liste toutes les commandes                                                     |
| `make up`          | Démarre les conteneurs                                                         |
| `make down`        | Arrête les conteneurs                                                          |
| `make reset`       | Recrée la base de développement et charge les fixtures                         |
| `make test`        | Lance les tests                                                                |
| `make e2e`         | Lance les tests de bout en bout (Playwright), après `make reset`               |
| `make screenshots` | Refait les captures d'écran de la page des fonctionnalités, après `make reset` |
| `make cs`          | Corrige le style du code                                                       |
| `make qa`          | Lance toutes les vérifications de la CI                                        |
| `make cli`         | Ouvre un shell dans le conteneur PHP                                           |
| `make clean`       | Arrête les conteneurs et supprime toutes les données                           |

## Déploiement

Chaque push sur `main` déploie l'application sur https://bosco.cdv-ardennes.fr,
une fois que les jobs de qualité, de tests, de tests de bout en bout et d'image
ont réussi. Le cluster Kubernetes du club est décrit dans
[CDV-Ardennes/kubernetes-cluster](https://github.com/CDV-Ardennes/kubernetes-cluster).
Les choix de déploiement sont dans
[l'ADR 0028](.docs/architecture/0028-deployment-on-kubernetes-with-helm.md).

- Le chart Helm est dans [`.infra/helm/bosco`](.infra/helm/bosco). Sa seule
  valeur est le tag de l'image (`sha-…`).
- Le chart déploie aussi Gotenberg, interne au cluster, pour les documents PDF.
- Un Job Helm exécute les migrations, une fois les nouveaux pods prêts. Une
  migration doit donc rester compatible avec le code de la version précédente.
- Si le déploiement échoue, Helm revient à la version précédente. Pour revenir
  en arrière à la main : `helm rollback bosco -n bosco`.
- Un CronJob remet la démo à zéro chaque nuit (`app:demo:reset`).

### Avant le premier déploiement

- Rendre public le package `ghcr.io/cdv-ardennes/bosco`.
- Créer le bucket `bosco` sur Scaleway Object Storage (région `fr-par`) et sa
  clé d'accès.
- Vérifier l'expéditeur `bosco@cdv-ardennes.fr` dans Brevo.
- Créer l'environnement GitHub `prod`, déployable depuis la branche `main`
  seulement, et ses secrets : `APP_SECRET`, `MERCURE_JWT_SECRET`,
  `CHAT_TOKEN_SECRET`, `S3_ACCESS_KEY` et `S3_SECRET_KEY`.
  `OIDC_CLIENT_SECRET` (le secret du client `bosco` de Coupée) est un secret du
  dépôt. `MISTRAL_API_KEY`, `MAILER_DSN` (Brevo), `HCAPTCHA_SITE_KEY`,
  `HCAPTCHA_SECRET` et les accès au cluster (`OKE_KUBECONFIG`, `OCI_*`) sont des
  secrets de l'organisation. Un secret de l'environnement remplace le secret du
  dépôt ou de l'organisation du même nom, et un secret du dépôt remplace celui
  de l'organisation.
- Dans Coupée (realm `coupee`, client `bosco`), accepter l'URL de retour
  `https://bosco.cdv-ardennes.fr/oidc/check` et les URL de déconnexion
  `https://bosco.cdv-ardennes.fr/` et `https://bosco.cdv-ardennes.fr/login`. Le realm doit vérifier les adresses e-mail :
  Bosco refuse une adresse que Coupée n'a pas vérifiée.
- Après le premier déploiement, créer la démo :
  `kubectl exec -n bosco deploy/web -- bin/console app:demo:reset --create`.

## Contribuer

### Langue

- Le code, les commentaires, les messages de commit, les pull requests et la
  documentation technique sont en anglais.
- Les issues peuvent être écrites en français.

### Processus

- Créez une branche pour chaque changement, puis ouvrez une pull request vers
  `main`. Personne ne pousse directement sur `main`.
- Les messages de commit suivent
  [Conventional Commits](https://www.conventionalcommits.org/fr/) : `feat:`,
  `fix:`, `chore:`, `docs:`...

### Architecture et données

- Les décisions d'architecture sont décrites dans des ADR, dans
  [`.docs/architecture/`](.docs/architecture/README.md). Lisez-les avant de
  modifier la structure du projet. Une nouvelle décision fait l'objet d'un
  nouvel ADR.
- Le modèle physique de données est dans [`.docs/mpd.mermaid`](.docs/mpd.mermaid).
  Mettez-le à jour dans la même pull request que chaque migration qui modifie
  le schéma.
- [`AGENTS.md`](AGENTS.md) contient les règles suivies par les agents de code.
  Elles s'appliquent aussi aux contributions humaines.

## Licence

Bosco est distribué sous licence
[GNU Affero General Public License v3.0 ou ultérieure](LICENSE).
