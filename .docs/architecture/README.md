# Architecture Decision Records

Each file records one decision: its context, the decision, and its consequences.
An accepted ADR is not edited. To change a decision, write a new ADR that
supersedes the old one, and set the status of the old one to
`Superseded by NNNN`.

## Index

| #    | Title                                                        | Status   |
|------|--------------------------------------------------------------|----------|
| 0001 | [Layered DDD architecture](0001-layered-ddd-architecture.md) | Accepted |
| 0002 | [Docker Compose and Makefile](0002-docker-compose-and-makefile.md) | Accepted |
| 0003 | [Multi-tenancy](0003-multi-tenancy.md)                       | Accepted |
| 0004 | [Domain modelling conventions](0004-domain-modelling-conventions.md) | Accepted |
| 0005 | [Forms and validation](0005-forms-and-validation.md)         | Accepted |
| 0006 | [Continuous integration](0006-continuous-integration.md)     | Accepted |
| 0007 | [Tenant resolution](0007-tenant-resolution.md)               | Accepted |
| 0008 | [Translations](0008-translations.md)                         | Accepted |
| 0009 | [Uniqueness checks and reads](0009-uniqueness-checks-and-reads.md) | Accepted |
| 0010 | [Controllers](0010-controllers.md)                           | Accepted |
| 0011 | [Authentication and access to associations](0011-authentication-and-access-to-associations.md) | Accepted |
| 0012 | [Equipment lifecycle and processing modes](0012-equipment-lifecycle-and-processing-modes.md) | Accepted |
| 0013 | [Aggregate lifecycle events and audit log](0013-aggregate-lifecycle-events-and-audit-log.md) | Accepted |
| 0014 | [Inventory sessions](0014-inventory-sessions.md)             | Accepted |
| 0015 | [PHP configuration](0015-php-configuration.md)               | Accepted |
| 0016 | [Front-end assets and JavaScript](0016-frontend-assets-and-javascript.md) | Accepted |
| 0017 | [Public defect reporting](0017-public-defect-reporting.md) | Accepted |
| 0018 | [Logo in the QR codes](0018-logo-in-the-qr-codes.md)         | Accepted |
| 0019 | [Pagination](0019-pagination.md)                             | Accepted |
| 0020 | [Association notifications](0020-association-notifications.md) | Accepted |
| 0021 | [MCP server and personal access tokens](0021-mcp-server-and-personal-access-tokens.md) | Accepted |
| 0022 | [Real-time updates with Mercure](0022-real-time-updates-with-mercure.md) | Accepted |
| 0023 | [Test strategy](0023-test-strategy.md)                       | Accepted |
| 0024 | [Built-in chatbot](0024-built-in-chatbot.md)                 | Accepted |
| 0025 | [Mobile-first layout, installable app and accessibility](0025-mobile-first-pwa-and-accessibility.md) | Accepted |
| 0026 | [Maintenance](0026-maintenance.md)                           | Accepted |
| 0027 | [Custom attributes](0027-custom-attributes.md)               | Accepted |
| 0028 | [Deployment on Kubernetes with Helm](0028-deployment-on-kubernetes-with-helm.md) | Accepted |
| 0029 | [Public item page and short QR codes](0029-public-item-page-and-short-qr-codes.md) | Accepted |
| 0030 | [Aggregate value resolvers](0030-aggregate-value-resolvers.md) | Accepted |
| 0031 | [Platform contact form](0031-platform-contact-form.md)       | Accepted |
| 0032 | [PDF documents with Gotenberg](0032-pdf-documents-with-gotenberg.md) | Accepted |
| 0033 | [Public site and demo](0033-public-site-and-demo.md)         | Accepted |
| 0034 | [Single sign-on with OpenID Connect](0034-single-sign-on-with-openid-connect.md) | Accepted |
| 0035 | [Platform administration](0035-platform-administration.md) | Accepted |
| 0036 | [Impersonation](0036-impersonation.md)                   | Accepted |
| 0037 | [Usage guides](0037-usage-guides.md)                     | Accepted |
| 0038 | [Database backups](0038-database-backups.md)               | Accepted |

## Format

File name: `NNNN-kebab-case-title.md`, numbered in sequence. Add the new ADR to
the index above.

```markdown
# NNNN. Title

- Status: Proposed | Accepted | Superseded by NNNN
- Date: YYYY-MM-DD

## Context

## Decision

## Consequences
```
