# 0020. Association notifications

- Status: Accepted
- Date: 2026-12-14

## Context

Issue #21 asks for a notification screen for the admins of an association. The
admins follow the events of the field, such as a new defect report (ADR 0017)
or a new draft inventory sheet (ADR 0014), without checking each page. Some
kinds of event also send an email to the admins. New kinds of event will come
later, and adding one must stay small.

ADR 0011 gives every member of an association the same access: the
`AssociationVoter` knows only `ASSOCIATION_MEMBER`. ADR 0008 says that the
domain holds no French text. ADR 0013 suggests a listener on the lifecycle
events to send a notification, but that listener runs inside the Doctrine
flush and can't save anything.

## Decision

### The Notification aggregate

- `Notification` is an aggregate root, in the table `notification`. It
  references its association (`ON DELETE CASCADE`, ADR 0003).
- It stores a title and a description as translation keys of the `messages`
  domain, and their parameters in a JSON column. The page and the email
  translate them, so the domain keeps no French text (ADR 0008).
- It stores the action as a route name and its parameters in a JSON column,
  without the slug of the association. The page adds the current slug when it
  generates the link, so a link still works after a change of slug.
- The read state belongs to the association: `read_at` is set the first time an
  admin marks the notification as read, and it is read for every admin.
- `Notification` is not followed by the audit log (ADR 0013). A notification
  is derived from a change that the audit log already records, and marking it
  as read is not a change of the equipment.

### One class per kind of event

- Each kind of event has a `final readonly` class in `Application/Notification/`
  that implements `Domain/Notification/AssociationNotificationPayload`. A named
  constructor builds it from the aggregate of the event:
  `NewDefectReportNotification::fromDefectReport()`,
  `NewDraftInventorySheetNotification::fromSheet()`.
- The contract gives the association, the title and description keys, their
  parameters, the action route and its parameters, and `shouldSendEmail()`.
- A new kind of event needs a payload class, its translations, and a call to
  `NotifyAssociation` in the use case of the event.

### Dispatch

- `Application/Notification/NotifyAssociation` is the single entry point. It
  saves the notification, then calls the port `Domain/Service/NotificationMailer`
  when `shouldSendEmail()` is true.
- The use cases call it explicitly, after their own change is saved:
  `SubmitDefectReport` after the report, `RecordInventorySheet` after a new
  draft. An update of a draft and a validated sheet notify nobody. A listener on
  the lifecycle events of ADR 0013 is not used: the intent of the use case is
  explicit, and the listener could not save the notification during the flush.
- `NotifyAssociation` logs a failure to save or to send, and never throws. The
  change of the use case is already committed, so it stays a success: the
  notification is lost, or saved without its email.

### Email

- `symfony/notifier` sends the email on the `email` channel, through the
  existing Mailer transport. Each notification sets its channel, so the
  configuration has no channel policy.
- `Infrastructure/Notifier/NotifierNotificationMailer` implements the port. It
  sends one email to each admin of the association (`Role::AssociationAdmin`),
  so an admin doesn't see the addresses of the others.
- `AssociationEmailNotification` implements `EmailNotificationInterface` and
  returns a `TemplatedEmail` with the templates `email/notification.*.twig`.
  The `NotificationEmail` of Symfony is not used, because it needs the Inky and
  CSS inliner extensions of Twig.
- The email is sent synchronously: no Messenger routing sends
  `SendEmailMessage` to the async transport. The global `From` header of the
  Mailer comes from `MAILER_FROM`.
- The button of the email links to `GET /{slug}/notifications/{id}`, like the
  list (see Access). A logged-out admin goes through the login first, then the
  firewall goes back to the link. A mail client that checks the links is
  anonymous, so it gets the login page and marks nothing as read.

### Access

- `AssociationVoter::ADMIN` (`ASSOCIATION_ADMIN`) grants access to a member of
  the association with the role `AssociationAdmin`. The notification pages have
  `#[IsGranted(AssociationVoter::ADMIN, subject: 'association')]`.
- The list is at `/{slug}/notifications`, paginated with 25 notifications per
  page, the most recent first (ADR 0019). `POST /{slug}/notifications/{id}/lue`
  marks one notification as read, `POST /{slug}/notifications/tout-lire` marks
  every unread notification of the association as read in one query.
- The title of a notification in the list links to `GET /{slug}/notifications/{id}`
  (`notification_open`). This route marks the notification as read, then
  redirects with a 303 to the page of the notification. It is a GET with a side
  effect, so that the link works in a new tab and from the email. It has no CSRF
  token: marking as read is idempotent and changes no equipment. A notification
  that is already read is not saved again and publishes no update.
- The dashboard shows a link with the unread count to the admins only. The
  sidebar shows the link with the unread count to the admins too, on every page:
  it runs one more query on each page of an admin. The hub keeps both counts up
  to date (ADR 0022).

## Consequences

- A member who is not an admin gets a 403 on the notification pages, and doesn't
  see the links.
- A failed email is only in the logs: nobody is told in the application.
- The link of a notification can lead to a page that no longer exists, for
  example when the equipment is deleted. Opening it still marks the
  notification as read, then the page gives a 404. The draft notification leads to the
  inventory session, not to the sheet, because the sheet can be validated or
  deleted first.
- Marking all as read updates the rows without loading the entities. A loaded
  `Notification` in the same request keeps its old `readAt`.
- The defect reports and the drafts created by the fixtures, which use the
  factories and not the use cases, notify nobody. The fixtures create their
  notifications with `NotificationFactory`.
