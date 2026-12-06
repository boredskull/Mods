[b]GitHub Integration 1.1.1[/b]

Public GitHub repository dashboard for SMF 2.1.x. Public page visits never call GitHub directly; snapshots are refreshed by a scheduled task with a fixed request budget.

[b]Settings:[/b] Administration → Configuration → Modification Settings → GitHub Integration.

Existing 1.0.1 settings are preserved. Configured webhook secrets migrate to AES-256-GCM encryption (OpenSSL required). See README.md for the upgrade, scheduler, webhook retry and ecosystem details.

[size=11pt]Build your forum, your way![/size]
