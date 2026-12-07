# V1.65 — isolated database testing (proposed)

Reviewed schema-only SQL: 96 tables, 74 InnoDB and 22 MyISAM. No INSERT INTO detected. No database import or runtime test has been performed.

1. In cPanel verify quota and create a new database, proposed fixmobil_ai_test. Never select or alter production. Confirm actual cPanel-prefixed name.
2. Create separate test credentials. Restrict runtime grants to SELECT, INSERT, UPDATE, DELETE on the test database only. Use a separate temporary schema-import account with necessary test-only DDL permissions and revoke it afterward. Verify grants.
3. Confirm database is empty and review schema-only SQL before import. Verify table counts, engines, keys and zero business records. Use synthetic fixtures only. Keep original engines for baseline, then test InnoDB migration separately.
4. Use a separate protected test webroot, proposed /home/fixmobil/staging/fixmobile, and dev.fixmobile.my only after access controls are set. Confirm isolation with GBNetwork. Do not expose the repository. Block all outbound messaging and production integrations. Fail closed unless the exact test DB name is configured. Never reuse live credentials.
5. Test authorization, branch scoping, repair, stock, payments, refunds, warranty, commissions, HR, reports, duplicate transactions and rollback/reconciliation. Production release requires separate owner approval.

No database, user, subdomain or deployment has been created. No application source is approved for full import yet.
