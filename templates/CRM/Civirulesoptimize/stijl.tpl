{*
  Shared styling for the dashboard and the check pages.

  Kept in one included template rather than a stylesheet asset so the extension
  stays a drop-in: no build step, no asset registration, nothing to flush.
  Everything is namespaced under .civirulesoptimize so it cannot leak into the
  CiviCRM screens around it, and the colours are semantic (critical / warning /
  clean) rather than decorative — the severity of a row is the information.
*}
{literal}
<style>
.civirulesoptimize {
  --cro-lijn: #dcdcdc;
  --cro-grijs: #6b6b6b;
  --cro-vlak: #fafafa;
  --cro-critical: #b3261e;
  --cro-error: #b3261e;
  --cro-warning: #a8630a;
  --cro-notice: #1f6feb;
  --cro-info: #6b6b6b;
  --cro-clean: #2e7d32;
  max-width: 68rem;
}

/* ── hero ─────────────────────────────────────────────────────────────── */
.civirulesoptimize .cro-hero {
  display: flex;
  flex-wrap: wrap;
  gap: 1.5rem;
  align-items: flex-start;
  justify-content: space-between;
  padding: 0 0 1.5rem;
  border-bottom: 1px solid var(--cro-lijn);
  margin-bottom: 2rem;
}
.civirulesoptimize .cro-hero-tekst { flex: 1 1 26rem; }
.civirulesoptimize .cro-lead { font-size: 1.0625rem; line-height: 1.6; margin: 0 0 0.75rem; max-width: 62ch; }
.civirulesoptimize .cro-stats { margin: 0; color: var(--cro-grijs); font-size: 0.9rem; }
.civirulesoptimize .cro-hero-actie { flex: 0 0 auto; text-align: right; }
.civirulesoptimize .cro-cijfer { font-size: 2.75rem; line-height: 1; font-weight: 700; }
.civirulesoptimize .cro-cat-cijfer { font-size: 1.75rem; line-height: 1; font-weight: 700; }
.civirulesoptimize .cro-cijfer-label {
  font-size: 0.7rem; text-transform: uppercase; letter-spacing: 0.08em;
  color: var(--cro-grijs); margin-bottom: 0.75rem;
}
.civirulesoptimize .cro-besparing {
  font-size: 0.8rem; color: var(--cro-grijs); margin-top: 0.4rem; white-space: nowrap;
}

/* ── categorieblok ────────────────────────────────────────────────────── */
.civirulesoptimize .cro-cat {
  border: 1px solid var(--cro-lijn);
  border-left: 4px solid var(--cro-lijn);
  border-radius: 3px;
  margin: 0 0 1.5rem;
  background: #fff;
}
.civirulesoptimize .cro-cat.cro-sev-critical,
.civirulesoptimize .cro-cat.cro-sev-error   { border-left-color: var(--cro-critical); }
.civirulesoptimize .cro-cat.cro-sev-warning { border-left-color: var(--cro-warning); }
.civirulesoptimize .cro-cat.cro-sev-notice  { border-left-color: var(--cro-notice); }
.civirulesoptimize .cro-cat.cro-sev-info,
.civirulesoptimize .cro-cat.cro-sev-clean   { border-left-color: var(--cro-clean); }

.civirulesoptimize .cro-cat-kop {
  display: flex;
  flex-wrap: wrap;
  gap: 1.5rem;
  justify-content: space-between;
  align-items: flex-start;
  padding: 1.25rem 1.5rem;
  background: var(--cro-vlak);
  border-bottom: 1px solid var(--cro-lijn);
}
.civirulesoptimize .cro-cat-kop h2 { margin: 0 0 0.5rem; font-size: 1.25rem; }
.civirulesoptimize .cro-cat-intro {
  margin: 0; color: #444; font-size: 0.9375rem; line-height: 1.6; max-width: 68ch;
}
.civirulesoptimize .cro-cat-meta { flex: 0 0 auto; text-align: right; min-width: 12rem; }

/* ── checklijst ───────────────────────────────────────────────────────── */
.civirulesoptimize .cro-checks { list-style: none; margin: 0; padding: 0; }
.civirulesoptimize .cro-check + .cro-check { border-top: 1px solid #eee; }
.civirulesoptimize .cro-check a {
  display: flex; justify-content: space-between; align-items: center; gap: 1rem;
  padding: 0.75rem 1.5rem; text-decoration: none; color: inherit;
}
.civirulesoptimize .cro-check a:hover { background: var(--cro-vlak); }
.civirulesoptimize .cro-check-titel { font-weight: 600; }
.civirulesoptimize .cro-check.cro-schoon .cro-check-titel { font-weight: 400; color: var(--cro-grijs); }
.civirulesoptimize .cro-check-telling { display: flex; align-items: center; gap: 0.6rem; white-space: nowrap; }
.civirulesoptimize .cro-badge {
  display: inline-block; min-width: 1.9rem; text-align: center;
  padding: 0.1rem 0.5rem; border-radius: 1rem; font-weight: 700; font-size: 0.8rem;
  background: #eee; color: #333;
}
.civirulesoptimize .cro-sev-critical .cro-badge,
.civirulesoptimize .cro-sev-error .cro-badge   { background: #fbe9e7; color: var(--cro-critical); }
.civirulesoptimize .cro-sev-warning .cro-badge { background: #fdf1e0; color: var(--cro-warning); }
.civirulesoptimize .cro-sev-notice .cro-badge  { background: #e8f1fd; color: var(--cro-notice); }
.civirulesoptimize .cro-fixbaar { font-size: 0.75rem; color: var(--cro-grijs); }
.civirulesoptimize .cro-ok { font-size: 0.8rem; color: var(--cro-clean); }

/* ── detailpagina ─────────────────────────────────────────────────────── */
.civirulesoptimize .cro-kruimel {
  font-size: 0.85rem; margin: 0 0 1rem;
  display: flex; gap: 1.25rem; align-items: center; flex-wrap: wrap;
}
.civirulesoptimize .cro-rescan { white-space: nowrap; }
.civirulesoptimize .cro-uitleg {
  background: var(--cro-vlak);
  border: 1px solid var(--cro-lijn);
  border-radius: 3px;
  padding: 1.25rem 1.5rem;
  margin: 0 0 1.5rem;
}
.civirulesoptimize .cro-uitleg p { margin: 0 0 0.9rem; line-height: 1.65; max-width: 70ch; }
.civirulesoptimize .cro-uitleg p:last-child { margin-bottom: 0; }
.civirulesoptimize .cro-balk {
  display: flex; flex-wrap: wrap; gap: 1rem; align-items: center;
  justify-content: space-between; margin: 0 0 1.5rem;
}

.civirulesoptimize .cro-balk-slot {
  margin: 1.5rem 0 1.5rem;
  padding: 1rem 1.25rem;
  background: var(--cro-vlak);
  border: 1px solid var(--cro-lijn);
  border-radius: 3px;
}

.civirulesoptimize .cro-tabel { width: 100%; border-collapse: collapse; }
.civirulesoptimize .cro-tabel th {
  text-align: left; font-size: 0.7rem; text-transform: uppercase; letter-spacing: 0.07em;
  color: var(--cro-grijs); padding: 0.6rem 1.5rem; border-bottom: 1px solid var(--cro-lijn);
}
.civirulesoptimize .cro-tabel td { padding: 0.85rem 1.5rem; border-top: 1px solid #eee; vertical-align: top; }
.civirulesoptimize .cro-tabel tbody tr:first-child td { border-top: 0; }
.civirulesoptimize .cro-nowrap { white-space: nowrap; }
.civirulesoptimize .cro-klein { font-size: 0.85rem; color: #555; }
.civirulesoptimize .cro-id { color: #999; font-size: 0.8rem; }
.civirulesoptimize .cro-grijs { color: var(--cro-grijs); font-style: italic; }
.civirulesoptimize tr.cro-ongedaan td { opacity: 0.55; }

.civirulesoptimize .cro-bevinding-melding { font-weight: 600; margin: 0 0 0.25rem; }

/* The evidence, as one running line rather than a two-column table: it saves
   four to six lines of height per finding, and on a list of forty that is the
   difference between scanning and scrolling. */
.civirulesoptimize .cro-feiten {
  margin: 0;
  font-size: 0.8125rem;
  color: #555;
  line-height: 1.5;
}
.civirulesoptimize .cro-feit-label { color: var(--cro-grijs); }
.civirulesoptimize .cro-scheid { color: #bbb; margin: 0 0.4rem; }

/* Rows get tighter too: the message and its evidence are two lines, not five. */
.civirulesoptimize .cro-tabel td { padding: 0.6rem 1.5rem; }

.civirulesoptimize .cro-knop-primair { margin-top: 0.25rem; }
.civirulesoptimize .cro-rapportlink { display: inline-block; font-size: 0.85rem; margin: 0.5rem 0; }
.civirulesoptimize .cro-plan { list-style: none; margin: 0 0 1rem; padding: 0; }
.civirulesoptimize .cro-plan li {
  display: flex; justify-content: space-between; gap: 1rem;
  padding: 0.4rem 0; border-bottom: 1px solid #eee;
}

@media (max-width: 45rem) {
  .civirulesoptimize .cro-hero-actie,
  .civirulesoptimize .cro-cat-meta { text-align: left; min-width: 0; }
  .civirulesoptimize .cro-check a { flex-direction: column; align-items: flex-start; gap: 0.35rem; }
  .civirulesoptimize .cro-tabel th,
  .civirulesoptimize .cro-tabel td { padding-left: 1rem; padding-right: 1rem; }
}
</style>
{/literal}
