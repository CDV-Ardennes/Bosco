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

PHP et PostgreSQL tournent dans les conteneurs. Il n'est pas nécessaire de les
installer sur la machine.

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

`make reset` charge des comptes de démonstration. Leur mot de passe est
`!ChangeMe!`.

| Compte                            | Rôle                                                                                 |
|-----------------------------------|--------------------------------------------------------------------------------------|
| `admin@example.com`               | Super administrateur de la plateforme                                                |
| `cvvfcm@example.com`              | Administrateur du Club de Voile des Vieilles-Forges de Charleville-Mézières (CVVFCM) |
| `ski-lanildut@example.com`        | Administrateur du Ski club de Lanildut                                               |
| `membre-cvvfcm@example.com`       | Membre du CVVFCM, sans droit d'administration                                        |
| `membre-ski-lanildut@example.com` | Membre du Ski club de Lanildut, sans droit d'administration                          |

### Commandes utiles

| Commande     | Effet                                                            |
|--------------|------------------------------------------------------------------|
| `make help`  | Liste toutes les commandes                                       |
| `make up`    | Démarre les conteneurs                                           |
| `make down`  | Arrête les conteneurs                                            |
| `make reset` | Recrée la base de développement et charge les fixtures           |
| `make test`  | Lance les tests                                                  |
| `make e2e`   | Lance les tests de bout en bout (Playwright), après `make reset` |
| `make cs`    | Corrige le style du code                                         |
| `make qa`    | Lance toutes les vérifications de la CI                          |
| `make cli`   | Ouvre un shell dans le conteneur PHP                             |
| `make clean` | Arrête les conteneurs et supprime toutes les données             |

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
