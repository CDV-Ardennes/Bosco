# 0038. Database backups

- Status: Accepted
- Date: 2026-12-29

## Context

ADR 0028 runs PostgreSQL with CloudNativePG: one instance, on one volume of one
node, and no backup. The loss of the volume, a wrong migration or a wrong
`DELETE` loses the data of every association. The other apps of the cluster are
in the same state.

The cluster has little spare CPU and memory, and no volume snapshots. The club
has one Scaleway bucket, `cdv08-terraform-state`, which holds the state of the
infrastructure.

A `ScheduledBackup` of CloudNativePG belongs to one `Cluster`: nothing schedules
the backups of every database of the Kubernetes cluster at once. The backup that
is built in CloudNativePG (`barmanObjectStore`) is deprecated since version 1.26.
The Barman Cloud plugin replaces it.

## Decision

### Method

- The cluster repository installs the Barman Cloud plugin once, in the namespace
  of the operator. Each app declares its own backups in its chart.
- The `Cluster` `bosco-db` enables the plugin with `isWALArchiver: true`. The
  plugin adds a sidecar to the pod of the database, which sends each WAL segment
  to the bucket. PostgreSQL closes a segment every 5 minutes at least
  (`archive_timeout`, the default of CloudNativePG).
- The `ScheduledBackup` `bosco-db-daily` makes a base backup every day at 01:00
  UTC, and one when it is created: the WAL archive alone can't be restored.
- The `ObjectStore` `bosco-db-backup` holds the bucket, the credentials and the
  retention. The WAL segments and the base backups are compressed with gzip: a
  segment is 16 MB before compression.
- The retention is `2w`: the database can be restored at any time of the last 14
  days, and the plugin deletes what is older. The plugin takes one period only,
  so "7 daily backups and 4 weekly ones" is not possible.

Three other methods were dropped:

- a `pg_dump` in a CronJob loses up to one day of data;
- the backups of Longhorn copy the volume while PostgreSQL writes, and can't
  restore at a chosen time;
- the volume snapshots of CloudNativePG need the snapshot CRDs, which the cluster
  doesn't have.

### Bucket and credentials

- The backups of every app of the cluster go to
  `s3://cdv08-terraform-state/postgres-backups/`. The plugin adds a folder with
  the name of the `Cluster`, here `bosco-db`.
- They use the key of the state, from the secrets `SCW_ACCESS_KEY` and
  `SCW_SECRET_KEY` of the GitHub organization. The deploy job writes it in the
  Secret `bosco-db-backup`, with the region.
- The key is not in the Secret `bosco`: the pods of the app load every key of
  `bosco` in their environment (ADR 0028). Only the `ObjectStore` reads
  `bosco-db-backup`.
- The deploy job stops when the key is empty, before `helm upgrade`.

### Restore

- A restore is never done in place. It creates a new `Cluster` with
  `bootstrap.recovery`, from the object store, at the latest state or at a
  chosen time (`recoveryTarget.targetTime`).
- The chart doesn't restore. An operator applies the new `Cluster` by hand, then
  points the app to it.

## Consequences

- A lost volume loses 5 minutes of data at most. A mistake can be undone for 14
  days.
- Enabling the plugin restarts the only instance of the database. The site is
  down during this restart.
- The sidecar requests 10 millicores and 64 MiB on the node of the database.
  These values are not measured yet.
- When the bucket can't be reached, or the key is refused, PostgreSQL keeps the
  WAL segments that are not archived. The 2 GiB volume then fills, and the
  database stops. Nothing alerts on a failed archive or a failed backup yet.
- The key of the backups can also read and delete the state of the
  infrastructure, and the key of the state can delete the backups. A bucket and
  a key for the backups only would separate them.
- The chart installs only on a cluster that has the plugin: without it,
  Kubernetes doesn't know the `ObjectStore` kind, and `helm upgrade` fails.
- A backup is proven by a restore only. A restore test follows the first
  backup, and nothing repeats it later.
- Out of scope: a standby instance, alerts, and a backup of the photos and of
  the usage guides in the bucket `cdv08-bosco`.
