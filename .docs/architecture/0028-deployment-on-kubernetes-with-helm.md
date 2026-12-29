# 0028. Deployment on Kubernetes with Helm

- Status: Accepted
- Date: 2026-12-15
- Amended: 2026-12-29 (database backups, ADR 0038)

## Context

Issue #62 asks to deploy Bosco at https://bosco.cdv-ardennes.fr. The club has a
Kubernetes cluster, provisioned by
[CDV-Ardennes/kubernetes-cluster](https://github.com/CDV-Ardennes/kubernetes-cluster):

- Oracle Cloud OKE, with 2 ARM64 workers.
- Traefik behind the Gateway API: Gateway `main` in the namespace `traefik`,
  with the listeners `web` (HTTP) and `websecure` (HTTPS, wildcard certificate
  `*.cdv-ardennes.fr`).
- The CloudNativePG operator. Each app declares its own `Cluster` on the
  StorageClass `longhorn-cnpg`.

Until now, the entrypoint of the image ran the migrations when FrankenPHP
started, the sessions were files in the container, and the app had no health
route. ADR 0006 built the image without pushing it.

## Decision

### The chart

- The chart is in `.infra/helm/bosco`, release `bosco`, namespace `bosco`.
- Its only value is `image.tag`, the `sha-…` tag of the commit. What doesn't
  change without a commit (host, S3 endpoint and bucket, resources, size of
  Postgres) is written in the templates. The names are fixed: Deployments `web`,
  `worker` and `gotenberg`, Services `web` and `gotenberg`, Cluster `bosco-db`,
  ConfigMap `bosco-config`, Secret `bosco`, Job `migrate`.
- Since ADR 0032, the Deployment `gotenberg` makes the PDF documents. Its
  Service is internal to the cluster, and the app calls it at
  `http://gotenberg:3000`. Chromium needs memory: the pod requests 512 MiB and
  is limited to 1 GiB.
- One replica of each pod: the web server, the worker and Postgres. No
  HorizontalPodAutoscaler, no PodDisruptionBudget.
- An `HTTPRoute` on the listener `websecure` sends `bosco.cdv-ardennes.fr` to
  the Service `web`. A second `HTTPRoute` on the listener `web` redirects HTTP
  to HTTPS. TLS ends at Traefik: FrankenPHP serves plain HTTP on port 80
  (`SERVER_NAME=":80"`), and the app trusts the private ranges
  (`SYMFONY_TRUSTED_PROXIES=private_ranges`), so the URLs it generates and its
  cookies use HTTPS.
- The worker publishes to Mercure and calls the MCP server through the Service
  `web` (`http://web/...`). `web` is in `MCP_ALLOWED_HOSTS`.

### The database

- A CloudNativePG `Cluster` `bosco-db`: `instances: 1`, Postgres 18 like dev,
  2 GiB on `longhorn-cnpg`. The WAL settings are lowered so that the WAL doesn't
  fill the volume.
- `DATABASE_URL` is built from the key `uri` of the Secret `bosco-db-app`, that
  the operator creates, plus `?serverVersion=18&charset=utf8`. No database
  credential passes through the CI.
- The `Cluster` has `helm.sh/resource-policy: keep`: `helm uninstall` keeps it
  and its data.
- There is no standby. ADR 0038 adds the backups.

### The migrations

- The pods never migrate. The entrypoint migrates only when `APP_ENV=dev`
  (compose), and amends ADR 0002.
- A Job runs `doctrine:migrations:migrate --all-or-nothing` as a Helm hook
  `post-install,post-upgrade`. The hook deletion policy is
  `before-hook-creation`, so the Job of the last release stays with its logs.
- `helm upgrade --wait` starts the hook only when the new pods are ready. So:
  - the readiness probe checks that the database answers, never the schema, or
    the first release would wait forever;
  - the new code runs on the old schema for a few seconds. **Each migration must
    stay compatible with the code of the previous release.** For example,
    rename a column in two releases: add the new column, then drop the old one
    in a later release;
  - when the Job fails, `--rollback-on-failure` rolls the release back, and
    `--all-or-nothing` leaves the schema unchanged.
- No migration creates the table of the Messenger messages: in dev,
  `composer reset` runs `messenger:setup-transports`. In production, the
  transport has `auto_setup=1`, and creates the table on its first use. Without
  it, the worker of the first release fails on the missing table, is never
  ready, and Helm never starts the migration Job.

### The probes

- Readiness: `GET /healthz` runs `SELECT 1` and answers 200, or 503 when the
  database doesn't answer. The route has its own firewall with
  `security: false`, so it starts no session. On an error, the action closes
  the connection, because the FrankenPHP worker keeps it between requests.
- Liveness: `curl` on the Caddy admin endpoint `localhost:2019/metrics`, like
  the `HEALTHCHECK` of the FrankenPHP image. The endpoint listens on localhost
  only, so the probe is an `exec`.
- The worker has no probe, like in compose.

### The sessions

The sessions are in Postgres, in every environment, with `PdoSessionHandler`
on `DATABASE_URL` (table `sessions`). A restart or a deploy no longer logs the
users out. The tests keep the mock storage of `framework.test`. In the test
environment, the handler takes the connection of Doctrine instead of
`DATABASE_URL`, which has no `_test` suffix: the schema listener of Doctrine
adds the `sessions` table only when the handler reaches the same database, and
the CI checks that the migrations give the schema of the test environment.

### Mercure

The hub stays in FrankenPHP. Its history (`/data`) is on an `emptyDir`, so a
restart loses it. The hub keeps its subscribers in memory: it can't have more
than one replica. During a rolling update, the old and the new pod run together
for a few seconds, and an update published on one of them doesn't reach the
subscribers of the other.

### The secrets

- The secrets are GitHub secrets: `APP_SECRET`, `MERCURE_JWT_SECRET`,
  `CHAT_TOKEN_SECRET`, `S3_ACCESS_KEY`, `S3_SECRET_KEY` in the environment
  `prod`, and `MISTRAL_API_KEY`, `MAILER_DSN` (Brevo) in the organisation. The
  deploy job runs in the environment `prod`, which only the branch `main` can
  deploy. A secret of the environment replaces the secret of the organisation
  with the same name. The deploy job writes them into the Secret `bosco` before
  `helm upgrade`. The chart only refers to this Secret.
- A change of the Secret alone doesn't restart the pods. Each deploy restarts
  them, because the image tag changes.
- The mailer uses `symfony/brevo-mailer`. `MAILER_FROM` must be a sender that
  Brevo has verified.

### The image and the CI

This section replaces the "image is not pushed" decision of ADR 0006.

- On a push to `main`, the image job builds `linux/amd64` and `linux/arm64`
  with QEMU, pushes `ghcr.io/cdv-ardennes/bosco` with the tags `latest` and
  `sha-…`, and gives the `sha-…` tag as an output. A pull request builds
  `linux/amd64` only, and doesn't push.
- The package is public, so the cluster pulls it with no pull secret. The
  repository is public (AGPL), and the image holds no secret.
- The `helm` job runs `helm lint` and `helm template` on every push and pull
  request.
- The `deploy` job runs on a push to `main`, after all the other jobs. It sets
  up the OCI CLI (the kubeconfig runs `oci ce cluster generate-token`), writes
  the Secret, and runs `helm upgrade --install --wait --rollback-on-failure
  --timeout 10m`. There is no approval step.
- A run on `main` is never cancelled, and the deploy job has its own
  concurrency group: a cancelled `helm upgrade` leaves the release in
  `pending-upgrade`, and every later deploy then fails.

## Consequences

- A merge on `main` reaches production once the checks pass.
- A migration that breaks the code of the previous release breaks production
  for the time of the deploy. Reviews check this rule.
- To roll back by hand: `helm rollback bosco -n bosco`. The schema is not rolled
  back.
- An arm64-only build failure appears only after the merge, and blocks the
  deploy.
- Out of scope: more than one replica, autoscaling, a staging environment,
  changes to the cluster repository. The database has a single copy on one
  node: ADR 0038 adds its backups.
