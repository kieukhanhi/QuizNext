# Release readiness — checklist and decision register
Status at Bước 14.8: NO-GO production. Phase 14 implementation package can be reviewed separately from final production readiness. Do not conflate acceptance of synthetic implementation with acceptance of production migration. No Phase 15 until explicit owner approval; a plan for Phase 15 is not a deployment authorization.
| Gate | Owner (proposed) | Evidence required to close | Status |
|---|---|---|---|
| G01 Exact SHA CI | technical | push + PR all gates success, reviewed dependency locks | PASS for 2f11d73; final SHA pending |
| G02 Business UAT | business owner/HR | 42 case outcomes, evidence, defects, retest; scoped roles | OPEN |
| G03 Q01 scoring / Q04 retake / Q06 criteria | business owner | signed formula/rounding/rating/selection and historical outputs; no default | OPEN |
| G04 Q02/Q03/Q05/Q07/Q08 | business owner | employment/exemption, cycle/exam, roles, Passport and time/deadline rules | OPEN |
| G05 Q09 source | data owner | authorized current schema (17 tables + users_view definition if applicable), read-only export allowlist, snapshot checksum, media manifest, timezone | OPEN |
| G06 Full ETL | technical/data owner | actual format/status maps, all required fields, archive/quarantine disposition, secure ID map and resumability; disposable MySQL ETL + independent reconciliation and owner signoff | OPEN |
| G07 Archive and privacy | security/data owner | encrypted restricted storage, retention/deletion, key rotation/recovery; actual PII not committed, authentic manifest, media scan | OPEN |
| G08 Q11 exposure | repo owner | verify repo visibility/secret/PII scan and rotate exposed credentials if applicable; no legacy edits without authorization | OPEN |
| G09 Production auth/security | security/technical | MFA/admin recovery, TLS/session/CSRF/headers, app least-privilege separate migration account, authorized security test; remediation or explicit bounded exception | OPEN |
| G10 Production routes | technical | DevelopmentOnly remains enabled as guard now; reviewed staging/production configuration and rollout security before any change, no blanket removal | OPEN |
| G11 Q10 capacity | operations/business | concurrency HTTP/load, latency, error budget, realistic report/Excel load, SQL EXPLAIN, volume, SLA approved | OPEN |
| G12 Backup/DR | operations | encrypted MySQL + private files + keys/config recovery, restore into isolated staging, verify checksums and reconciliation, approved RTO/RPO and rollback drill | OPEN |
| G13 Operations | operations | real SMTP approval, scheduler/queue/monitoring, alerts/log retention, incident runbook, rollback | OPEN |
| G14 Acceptance | project owner | sign UAT result + approve scope of Phase 14; final SHA CI; no automatic merge | OPEN |
Q12 advanced KPI/360/SSO/additional types excluded unless separately approved; owner records disposition. Do not introduce features to close Q12 without scope approval. Proposed owners are roles, not assignments to real people. Critical/high security or data-loss defects block release; any exception must be explicit, bounded, documented and approved. Missing source/policy and full restore cannot be closed by synthetic PASS. 
