# 0031. Platform contact form

- Status: Accepted
- Date: 2026-12-16

## Context

Issue #57 asks for a way to reach the team of Bosco from the application. An
association that wants an account has no way to ask for one, and a user with a
question or a problem has no way to write. The form must be public, like the
defect report form (ADR 0017), so it can receive spam. The team reads the
messages in its mailbox: Bosco doesn't need to store them.

## Decision

### Pages

- The form is at `/contact` (route `contact`), and the confirmation page at
  `/contact/merci` (route `contact_confirmation`), after a Post/Redirect/Get.
  `access_control` gives `PUBLIC_ACCESS` to both. The controllers have no
  `#[IsGranted]`, like the public pages of ADR 0017. A logged-in user sees the
  same form.
- The fields are the name, the email, the subject, an optional association name
  and the message. The subject is the enum `ContactSubject`: `inscription`,
  `question`, `probleme` and `autre`. The query parameter `sujet` selects a
  subject when the form opens, so that a link can open the form with « Inscrire
  mon association » selected. An unknown value is ignored.
- The pages use the layout of the public pages, which no longer needs an
  association. The footer of the public pages (`public/_footer.html.twig`)
  links to the form, to the source code and to CDV Voile Ardennes. The login
  page shows the same footer, and links to the form with the subject
  `inscription`.

### The message

- `ContactMessage` is a value object of the domain, not an aggregate: nothing is
  stored in the database. It holds the fields of the form and the time of the
  message.
- The use case `Application/Contact/SendContactMessage` builds the message and
  calls the port `Domain/Service/ContactMailer`.
- `Infrastructure/Mailer/MailerContactMailer` sends one email with
  `MailerInterface`, to the address of the environment variable
  `CONTACT_EMAIL`. The title is « [Bosco] <sujet> : <association> », or the name
  of the sender when the association is empty. The `Reply-To` header is the
  email of the sender, and the `From` header stays the global `MAILER_FROM`.
  The email has a text and an HTML part, with every field and the date.
- Notifier is not used: the email has one fixed recipient, and no channel to
  choose (ADR 0020 uses Notifier for the admins of an association).
- The email is sent synchronously, like the notifications of ADR 0020. The
  sender receives no copy.

### hCaptcha

- The form has an hCaptcha challenge. `meteo-concept/hcaptcha-bundle` (4.5,
  which supports Symfony 8) gives the form type `HCaptchaType` and the
  constraint that checks the answer on the server, with the `strict` validation
  of the bundle: an error or a timeout of hCaptcha rejects the message.
- The bundle calls `https://hcaptcha.com/siteverify` through the PSR-18 client
  of `symfony/http-client`. It sends the answer of the challenge, the IP address
  of the visitor and the site key. The browser of the visitor loads the script
  of hCaptcha from `js.hcaptcha.com`, on this page only.
- hCaptcha is a third party. The form says so under the fields, with a link to
  the privacy policy and to the terms of hCaptcha. It has no consent checkbox.
- The form theme of the application renders the widget (`hcaptcha_row` in
  `templates/form/theme.html.twig`), instead of the Bootstrap theme of the
  bundle. The script is a plain `<script>` tag, with `hl=fr`: the application
  has no Turbo, so no Stimulus controller is needed. The widget has the
  `compact` size: the normal widget is 303 px wide, and makes a phone of 320 px
  scroll horizontally (ADR 0025).
- The site key and the secret are the environment variables `HCAPTCHA_SITE_KEY`
  and `HCAPTCHA_SECRET`. `.env` holds the test keys of hCaptcha, whose challenge
  always passes. The real keys are in `.env.dev.local` for dev, and in the
  GitHub secrets for the deployment, which writes them in the Secret `bosco`
  (ADR 0028).

### Rate limit

- The limiter `contact` of `symfony/rate-limiter` protects the submission: a
  sliding window of 3 submissions per 15 minutes, for each IP address. Like
  ADR 0017, it counts every POST, valid or not, so it also limits the calls to
  hCaptcha. Over the limit, the page answers 429 with a message, and nothing is
  checked or sent. Opening the form is not limited.

### Tests

- The functional tests don't call hCaptcha. In the test environment, a
  decorator replaces the verifier of the bundle with a verifier that uses the
  PSR-18 client `tests/Support/FakeHCaptchaClient`. This client accepts the answer `10000000-aaaa-bbbb-cccc-000000000001` (the answer of
  the test keys of hCaptcha) and rejects any other answer. This adds hCaptcha to
  the test doubles of external services of ADR 0023.

## Consequences

- Anyone can write to the team, and an association can ask for an account. The
  super admin still creates the association by hand.
- The messages exist only in the mailbox of `CONTACT_EMAIL`. Bosco keeps no
  trace of them, and can't list them in `/admin`.
- The IP address of each visitor who sends the form goes to hCaptcha, a third
  party.
- Visitors behind one IP address share the limit of 3 submissions per 15
  minutes. A visitor who makes two mistakes in the form has one try left.
- When hCaptcha is down, nobody can send the form.
