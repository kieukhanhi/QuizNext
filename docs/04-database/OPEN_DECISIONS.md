# Open decisions and handoff
| ID | Decision not assumed | Next gate |
|---|---|---|
| Q01 | Formula A/B, rounding, classification and historical output evidence | 11/14 |
| Q02 | Exemption and employment status mapping | 07/08 |
| Q03 | One/multiple active cycles, multi-exam per participant and revision allocation | 08/09 |
| Q04 | Retake count, chosen grade, historical duplicate log | 09/14 |
| Q05 | Role/scope, reviewer/approval route | 07/11 |
| Q06 | 9 criteria/360 and missing/historical template versions | 10/11 |
| Q07 | Passport period dates, threshold, confirmation semantics | 12 |
| Q08 | End midnight, source timezone, resume and deadline | 09/14 |
| Q09 | Article and users_view, actual production DDL | 14 (schema owner confirmation before relevant migration) |
| Q10 | Host/load, retention, data privacy and storage limits | 05/14/15 |
| Q11 | Public repositories and rotation | owner urgent, not changed |
| Q12 | Advanced KPI/360/SSO/additional types | separate approval |
## Phase 04 proposals requiring acceptance
B01 BIGINT, UTC, DECIMAL(18,6), collation; B02 candidate 69 app tables; framework tables separate; B03 FK RESTRICT, composite owner checks, versioning; B04 legacy archived attempt and no fabricated links; B05 explicit crosswalk/quarantine, reset-only default and protected archives; B06 data retention and historical reconciliation before go-live. Some cross-row invariants require application code, not database CHECK. Database actual compatibility and DDL tests in later steps, no migration now.
