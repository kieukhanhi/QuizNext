# Legacy formula reconciliation — read only
Source Quiz main, Report.php L159–234 (list), L352–426 (detail), L484–562 (export); cms_config.php L8–11 (80/20, score=1, percent=100); Dashboard.php L102–135, L195–225, L347–380; Attitude_results.php L212/299/374/414; Performances.php L225–232. No legacy code/data changed.
## A: list/export
K=round(round(correct score)/(configured question count*score)*100). Active: W=round(.7P+.3K); other statuses W=P. F=round(.7W+30*A/360). Nominal effective weights 49/21/30 (intermediate rounding means not exactly equivalent). W and F bands >=110 Game Changer, >=100 Differentiated Impact, >=95 Strong Contribution, >=85 Progressing, else Need Improvement. Attitude display list >=160 always, >=80 to <160 sometimes, <80 never; export >=161, >=80 to <160, <80 leaves 160 unclassified (and noninteger gap). Missing sales/quiz/attitude sometimes default to 0; no zero denominator guard; configured question count not attempt snapshot; no explicit approved-only attitude filter.
## B: detail
K=number_format(raw percentage,2); W=.8P+.2K; maternity W=P. number_format is string and legacy formatting risk. P lookup uses partial code without eid, unlike list/export; must not reproduce. Final categorical matrix:
| W | A<120 | 120<=A<280 | A>=280 |
|---|---|---|---|
| >125 | Differentiated Impact | Exceptional | Exceptional |
| >110 to <=125 | Becoming Effective | Differentiated Impact | Exceptional |
| >85 to <=110 | Becoming Effective | Effective | Differentiated Impact |
| >50 to <=85 | Need Improvement | Becoming Effective | Becoming Effective |
| <=50 | Need Improvement | Need Improvement | Need Improvement |
W labels respectively Exceptional, Differentiated Impact, Effective, Becoming Effective, Need Improvement. No final numeric F. Commented-out alternative matrices are not active code. Dashboard attitude levels 315/225/135 differ again. Nine raw criteria summed, official levels/360 not verified as business policy.
## Synthetic comparison
P=110,K=90,A=300: A W=104,F=98 Strong Contribution; B W=106, final Differentiated Impact. With A=120: A F=83 Need Improvement, B Effective. Exact W=110 belongs to B Effective row, not >110. A=160 export gap.
## QuizNext policy
Both families only reference simulation, no seeded/automatic rule or rating. Allowlisted weighted, staged, matrix configurations; explicit publication with business approval reference and distinct approval from draft author. No dynamic PHP/SQL/eval. Frozen version and inputs; missing data never silently zero. Use native actual-attempt percentage, explicit retake choice, approved source, correct participant/cycle; explicit exemption handling. Q01/Q02/Q04/Q05/Q06 still require business approval. No production use.