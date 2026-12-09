# V2.02 — route migration (testing demo only)

- index.html is the login entry point; dashboard.html holds the existing demo dashboard.
- login.html is a compatibility redirect to index.html.
- Login is still a demonstration, not application authentication; retain Directory Privacy.
- The installed V2.01 sync runner only deploys index.html and login.html. Do not advance docs/testing-approved-commit.txt to a V2.02 layout until a reviewed three-file runner is installed and tested on GBNetwork.
- Before migration, disable the old cron entry, verify protected staging access, back up existing HTML outside public_html, install dashboard.html before replacing index.html, verify login/dashboard navigation and access controls, and update the runner/approval pin together before re-enabling cron.
- No PHP, live data, production configuration or production deployment is included.
