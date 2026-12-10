# Microfinance SaaS — Technical and Operational Reference

This document records the **system design described during development**, not a certification of the currently deployed code or database. Verify exact field names, routes and business rules against your installed application before relying on them in production.

## 1. Product overview

The platform is a web-based, shared-schema, multi-tenant microfinance management system implemented in Laravel and styled with Tabler. It has a **central platform administration context** and **institution/tenant workspaces**, which may contain multiple branches. Platform administrators manage institutions and platform operations. Institution owners and staff manage their institution's customers, financial products and transactions, subject to role and branch permissions.

## 2. Major modules

| Domain | Typical capabilities | Primary records / concepts |
|---|---|---|
| Platform | Institution onboarding, platform users, subscription plans, system monitoring | `tenant_institutions`, `sys_users`, `sub_plans`, `sub_subscriptions` |
| Institution | Tenant settings, branches, staff assignments | `tenant_users`, `branch_offices`, `branch_user_assignments` |
| Access control | Roles, direct permissions, branch scoping, approval limits | `sys_roles`, `sys_user_roles`, `sys_permissions`, `sys_user_permissions` |
| Client management | Client onboarding, KYC, documents, guarantors, collateral | `client_profiles` and related client records |
| Lending | Products, applications, appraisal, approvals, disbursement, schedules, accounts, repayments, recovery | `loan_applications`, `loan_accounts` and related tables |
| Savings | Products, savings accounts, deposits and withdrawals | `savings_accounts` and related transactions |
| Accounting | Chart of accounts, journals, cashboxes, bank movements and reconciliation | `acc_journal_entries` and related accounting records |
| Payments | Electronic payments, provider integration and reconciliation | Payment transaction records and integration configuration |
| Reporting | Portfolio, arrears, savings, accounting, regulatory monitoring, exports | `report_exports` and source business tables |
| Audit | Activity and security events | `audit_logs` and related records |
| Support | User guides, admin contact directory, support email, WhatsApp deep link | Configuration and `sys_users` |

The existence and exact shape of optional modules must be verified against your migrations.

## 3. Tenancy and access boundaries

- Every tenant-owned record should be constrained to the active tenant context. A user who can view one institution must not be able to query another institution's records.
- Branch users should see only records for their assigned or authorized branches. Institution owners may have cross-branch visibility within their own tenant.
- Approval decisions must enforce role, level, monetary limit, branch assignment and maker-checker rules server-side. A visible button does not grant permission.
- Platform administrators operate in the central context. Platform access should not implicitly grant a user unrestricted transactional authority inside every tenant.
- The profile page is informational. It cannot grant roles, modify ownership or elevate access.

## 4. Core lending lifecycle

1. Configure approved loan products and terms.
2. Register and verify a client, guarantors and any collateral.
3. Submit the application with requested amount and supporting documents.
4. Perform appraisal and record findings.
5. Route through configured approval levels and limits.
6. Disburse only after final approval and required pre-disbursement checks.
7. Create the loan account and repayment schedule.
8. Record repayments and reconcile them against the payment or bank ledger.
9. Monitor arrears, collections and any authorized rescheduling or write-off.

## 5. Savings lifecycle

1. Configure a savings product.
2. Open an account for a verified client.
3. Record authorized deposits, withdrawals and adjustments.
4. Maintain a reliable ledger and reconcile cash/bank movements.
5. Apply account closure and dormancy rules according to the institution's policies.

## 6. Accounting and reporting

Accounting records should support a balanced general ledger, traceable source documents, reconciliation and period review. Reporting users should verify scope (tenant, branch, currency, date range), report definitions and source-data freshness. An arrears snapshot is not automatically a historical as-of reconstruction. An internal regulatory monitoring report is not automatically a regulator-approved statutory return.

The existing `report_exports` table is used by the reporting module to record export requests, file paths, status and expiry. It should be protected with tenant scoping, authorization checks and appropriate storage retention controls.

## 7. API and integration expectations

- Authenticate integrations with scoped credentials and secure secret storage.
- Verify webhook signatures and ensure idempotent processing of provider events.
- Reconcile payment-provider confirmations with internal ledger postings.
- Record errors without exposing credentials, client secrets or sensitive financial payloads.
- Use retries with backoff and dead-letter/failed-job review for asynchronous tasks.

## 8. Security operations

- Apply least privilege and multi-factor authentication where available.
- Enforce strong passwords and secure sessions.
- Use CSRF protection for web forms and rate limiting for public or abuse-prone endpoints.
- Restrict sensitive exports and attachments to authenticated, authorized users.
- Audit privileged changes and financial decisions.
- Keep platform and tenant backups encrypted and test restoration procedures.
- Keep production dependencies patched and monitor application errors.

## 9. Support and incident handling

A user should first consult `/help/docs` and the troubleshooting guide. If unresolved, the user may submit an email via `/help/support` or open WhatsApp using the official support number. Include the affected module, time, expected/actual behavior, and a non-sensitive error message. Never share passwords, OTPs or provider secrets.

Support email in this module is an outbound message, not a ticket workflow. For a complete help desk, implement tenant-scoped tickets, categories, status transitions, ownership, audit events, attachments, and retention policies.

## 10. Release checklist

- Validate tenant/branch scoping for each role.
- Verify maker-checker and amount-limit enforcement.
- Test all supported report export formats and PDF branding.
- Verify SMTP delivery, support contact opt-in and WhatsApp destination.
- Verify backup restoration, access logs and operational alerts.
- Validate official accounting and regulatory calculations with qualified reviewers.
