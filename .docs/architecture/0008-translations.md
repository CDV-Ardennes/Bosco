# 0008. Translations

- Status: Accepted
- Date: 2026-12-10
- Amended: 2026-12-26 (the `help` domain, issue #53)

## Context

Bosco is for French associations, and its UI is in French only. The code, the
comments and the domain exceptions are in English (AGENTS.md). ADR 0005 says
that the reason of a `ValueObjectException` goes through the translator, but
`symfony/translation` was not installed, so the reasons were shown in English.

Some domain values have a French label in the UI. For example, the processing
mode `Pooled` of an equipment category is shown as "Unités identifiées".

## Decision

- `symfony/translation` translates the UI. The default locale is `fr`, and it is
  the only enabled locale.
- The translations are in `translations/`, in YAML, one file per domain:
  - `messages.fr.yaml`: the text of the pages and forms, with dotted keys
    (`category.index.title`). A key is grouped by feature, then by page.
  - `validators.fr.yaml`: the violation messages. As in the Symfony built-in
    translations, the key is the English message, for example the reason of a
    `ValueObjectException`. Symfony provides the French messages of its own
    constraints.
  - `help.fr.yaml`: the text of the public help pages (`/aide`), which is long.
    Their templates select it with `trans_default_domain`.
- Templates and form types use keys, not French text.
- The domain has no French text and no dependency on the translator. The label
  of an enum case is the key `<enum>.<value>` in the `messages` domain, for
  example `processing_mode.pooled`. Form types (`choice_label`) and templates
  (`|trans`) build this key in the Infrastructure layer.

## Consequences

- Each new text in the UI needs a key in `messages.fr.yaml`.
  `bin/console debug:translation fr --only-missing` lists the missing keys.
- Each new `ValueObjectException` reason that a user can see needs a French
  translation in `validators.fr.yaml`.
- Adding a second language later only needs new translation files and the
  locale in the URL or in the session.
