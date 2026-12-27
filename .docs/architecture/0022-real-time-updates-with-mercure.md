# 0022. Real-time updates with Mercure

- Status: Accepted
- Date: 2026-12-14
- Amended: 2026-12-27 (impersonation, ADR 0036)

## Context

Issue #34 asks for real-time updates. During an inventory, several members
record sheets on the same session at the same time (ADR 0014), often on a phone.
A page shows the data of its load time: a member doesn't see the drafts of the
others, and an admin doesn't see a new notification (ADR 0020) until a reload.

FrankenPHP 1.13 embeds a Mercure hub (Mercure 1.1.6, protocol 1.0). The pages
are rendered on the server, and AssetMapper serves the JavaScript without a
build step (ADR 0016). Turbo is not installed.

The repositories flush on each save, and `TransactionRunner` wraps several saves
in one transaction (ADR 0014). The lifecycle events of ADR 0013 are dispatched
during the flush, before the commit.

## Decision

### The hub

- The hub runs in the `mercure` block of `.infra/docker/php/Caddyfile`, named
  `bosco` so that both addresses of the site (`php:80` and HTTPS) share it.
  FrankenPHP serves it on the origin of the app, at `/.well-known/mercure`, so
  the hub needs no CORS settings.
- One key signs the tokens of the publishers and of the subscribers, in one
  `issuer` block. The hub has no `anonymous` directive: every update is private.
- The default Bolt transport keeps the history in `/data/caddy/mercure.db`.
  Compose mounts `/data` as the `caddy-data` volume.
- The key is in the environment of the container (`MERCURE_JWT_SECRET`), read by
  the hub and by Symfony. It is not in the Symfony vault, because Caddy can't
  read the vault: two copies of the key could differ. `.env` holds the dev
  default, and Compose reads it too. Production sets its own key in the
  environment. The browser receives only the signed cookie.
- `MERCURE_ISSUER` is the `iss` of the tokens and the issuer of the hub.
  `MERCURE_PUBLIC_URL` is the URL of the browser and the `aud` of the tokens.
  The Makefile derives it from `HTTPS_PORT`.
- The dev override mounts the Caddyfile, so a change needs no image build.

### Publishing

- `symfony/mercure-bundle` publishes over HTTP to the internal URL
  `http://php/.well-known/mercure`, so the web process, the Messenger worker and
  the console commands can publish. The publication is synchronous.
- The port `Domain/Service/LiveUpdatePublisher` has two methods:
  `inventoryChanged()` and `notificationsChanged()`. Its adapter
  `Infrastructure/Mercure/MercureLiveUpdatePublisher` catches every failure and
  logs the type, the topics and the message of the exception. It never logs the
  exception object, whose trace holds the token, and never throws. The use case
  stays a success, and the other users see the change at their next page load.
- An update is a signal: a private update whose data is a JSON object with a
  type and ids (`{"type": "inventory_sheet.changed", "association": …,
  "inventory": …, "sheet": …}`). It holds no French text, no personal data and
  no HTML.

### After the commit

- `Infrastructure/Mercure/PublishInventoryUpdates` listens to `InventoryCreated`,
  `InventoryChanged`, `InventorySheetCreated`, `InventorySheetChanged` and
  `InventorySheetDeleted`. It covers every use case: the pages, the MCP tools
  (ADR 0021), the worker and the console.
- The listener runs during the flush, so it defers the publication to
  `Infrastructure/Doctrine/AfterCommit/AfterCommitQueue`. The DBAL middleware
  `AfterCommitMiddleware` wraps the driver connection: after `commit()` it runs
  the queue, and `rollBack()` drops it. DBAL calls the driver for the outermost
  transaction only (a nested transaction is a savepoint), so a subscriber never
  fetches data that isn't committed. This works for a plain flush and for the
  `TransactionRunner`.
- `LifecycleEvent` gets a `parentId`: the inventory of a sheet, the equipment of
  a unit, null for an aggregate root. The topic of a session needs the inventory
  of a sheet, and the row of a deleted sheet is gone after the commit. This
  extends the shape of the events of ADR 0013. The audit log doesn't store it.
- `NotifyAssociation` publishes after it saves the notification.
  `MarkNotificationAsRead` and `MarkAllNotificationsAsRead` publish after their
  save, so that the counts of the other admins go down. Their saves are already
  committed: they publish directly.

### Topics and authorization

- `Infrastructure/Mercure/Topics` builds the topics from ids, never from the
  slug, which can change. The base is `DEFAULT_URI`, the same in the web
  process, the worker and the console:
  - `{base}/associations/{association}/inventories`: the list of sessions of the
    dashboard;
  - `{base}/associations/{association}/inventories/{inventory}`: a session page;
  - `{base}/associations/{association}/notifications`: the admins only.
- An inventory update is published on the topic of its session and on the list.
- The layout sets the cookie on every page load of a member, with the `mercure()`
  Twig function. The grants cover the whole association, not only the topics of
  the page, so two tabs on different pages don't overwrite each other's access:
  every member gets the list (`exact`) and the sessions
  (`{base}/associations/{association}/inventories/:id`, `urlpattern`), and an
  admin (`AssociationVoter::ADMIN`) gets the notifications too. A super admin
  gets no cookie, except during an impersonation, without the chat topic of the
  user (ADR 0036).
- The cookie is the default of protocol 1.0, `__Secure-mercure_access_token`
  (the issue named the legacy `mercureAuthorization`): HttpOnly, Secure,
  SameSite=Strict, limited to the path of the hub. Its token expires after one
  hour. The bundle names it `mercure_access_token` in debug mode, so
  `config/packages/mercure.yaml` sets the name. The bundle clears it at logout.

### The page

- The layout opens at most one `EventSource` per page, in the Stimulus controller
  `assets/controllers/mercure_controller.js`. A page declares its topics in the
  `live_topics` Twig variable, and the layout adds the notifications for an
  admin, for the count of the sidebar. A page with no topic opens no connection.
- When an update arrives, the controller waits 300 ms (a burst costs one fetch),
  fetches the URL of the page with a normal GET, which runs the usual access
  checks, and morphs each element marked `data-live-region` with an `id` with
  idiomorph (added to the importmap). A refreshed region is the same as after a
  normal page load. The type and the ids of the update are not read.
- After a reconnection, the controller refreshes the regions, because the page
  may have missed updates. When the hub closes the stream (an expired token),
  the controller refreshes the page data, which sets a new cookie, then reopens
  the stream. A redirection (an ended session) stops it.
- The live regions: the content of the session page, the notification link of
  the sidebar, the notification button and the sessions of the dashboard, and
  the header and the first page of `/notifications`. A wrapper element that only
  marks a region has the class `live-region` (`display: contents`), so its
  children stay in the grid of the page.
- The dashboard gets a "Sessions in progress" section:
  `InventoryRepository::listInProgressByAssociation()` loads the sessions with
  their equipment, units and sheets in one query.

## Consequences

- Every page of an admin opens a connection, for the sidebar count. The sidebar
  runs one more query on each page of an admin (ADR 0020 is amended).
- A refresh fetches the whole page to update a few regions. The pages are small,
  and the debounce limits the fetches.
- A change outside a transaction that commits (a DQL update, a raw SQL query)
  publishes nothing, unless its use case publishes, as
  `MarkAllNotificationsAsRead` does.
- A functional test inside the rollback transaction of ADR 0001 sees no commit:
  the tests of the inventory updates rebuild the database (ADR 0023).
- The container must receive `MERCURE_JWT_SECRET`, `MERCURE_ISSUER`,
  `MERCURE_URL` and `MERCURE_PUBLIC_URL`. A Compose run without `make` and with
  another HTTPS port must set `MERCURE_PUBLIC_URL` itself.
- A new live page declares its topics and marks its regions. A new kind of
  change publishes through `LiveUpdatePublisher`.
