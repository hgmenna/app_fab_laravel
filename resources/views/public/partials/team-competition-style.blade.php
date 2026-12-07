<style>
    .public-team .tc-root{--tc-bg:var(--surface);--tc-soft:var(--soft);--tc-line:var(--line);--tc-text:var(--ink);--tc-muted:var(--muted)}
    .public-team .tc-tabs{border-bottom:0}
    .public-team .tc-phase-tabs{display:flex;flex-wrap:nowrap;gap:7px;overflow:auto;padding:5px;background:var(--surface);border:1px solid var(--line);border-radius:14px;margin:0 0 15px}
    .public-team .tc-phase-tabs button{border:0;border-radius:10px;padding:10px 14px;color:var(--muted);white-space:nowrap;font-size:13px;font-weight:800}
    .public-team .tc-phase-tabs button[aria-selected=true]{background:var(--navy);color:#fff}
    .public-team .tc-zone-tabs{display:flex;flex-wrap:nowrap;gap:6px;overflow:auto;margin:0 0 12px;padding:0}
    .public-team .tc-zone-tabs button{border:1px solid var(--line);border-radius:999px;background:var(--surface);padding:7px 11px;white-space:nowrap;font-size:13px}
    .public-team .tc-zone-tabs button[aria-selected=true]{color:var(--blue);border-color:var(--blue);background:#eaf2ff}
    .public-team .tc-zone{padding:0;border:1px solid var(--line);border-radius:12px;background:var(--surface);overflow:hidden;margin:0 0 14px}
    .public-team .tc-zone>.tc-heading{background:var(--navy);color:#fff;padding:9px 12px;margin:0;gap:10px}
    .public-team .tc-zone>.tc-heading h2{font-size:15px}
    .public-team .tc-zone>.tc-heading .tc-caption{color:#dceaff;font-size:11px}
    .public-team .tc-zone>.tc-heading .tc-pill{background:#e4f7ed;color:var(--green)}
    .public-team .tc-encounters{padding:12px;gap:12px;grid-template-columns:repeat(auto-fit,minmax(min(100%,400px),1fr))}
    .public-team .tc-match{border:1px solid var(--line);border-radius:8px;background:var(--surface)}
    .public-team .tc-match-top{padding:9px 12px;background:var(--soft)}
    .public-team .tc-match-meta{font-size:10px}
    .public-team .tc-versus strong{font-size:12px;color:var(--navy)}
    .public-team .tc-aggregate{font-size:18px}
    .public-team .tc-rubber{border:1px solid var(--line);border-left:4px solid var(--blue);border-radius:8px;padding:7px;margin:8px;background:var(--soft);font-size:11px}
    .public-team .tc-rubber.is-called{border-color:var(--gold);background:#fff5c7;box-shadow:0 0 0 2px rgba(228,169,0,.2)}
    .public-team .tc-rubber.is-live{border-color:var(--green);background:#dff7ea;box-shadow:0 0 0 2px rgba(7,132,77,.2)}
    .public-team .tc-rubber-name{font-size:10px;color:var(--navy)}
    .public-team .tc-players{font-size:11px;line-height:1.4}
    .public-team .tc-score{display:inline-grid;place-items:center;min-width:21px;height:19px;padding:0 2px;border:1px solid var(--line);border-radius:0;background:var(--surface);font-weight:900}
    .public-team .tc-caption,.public-team .tc-pill{font-size:10px}
    .public-team .tc-root table{font-size:11px}
    .public-team .tc-root th,.public-team .tc-root td{padding:7px;border:1px solid var(--line);text-align:center}
    .public-team .tc-root th{background:var(--green);color:#fff}
    .public-team .tc-root td:nth-child(2){text-align:left;font-weight:800}
    .public-team .tc-zone>details,.public-team .tc-results{padding:0 12px 12px}
    .public-team .tc-results h3{font-size:12px;margin-bottom:7px;color:var(--muted)}
    .public-team .tc-section{background:var(--surface);border:1px solid var(--line);border-radius:12px}
    .public-team .tc-round>h3{padding:7px;background:var(--navy);color:#fff;border-radius:7px;font-size:11px}
    .public-team .tc-empty{padding:35px;text-align:center;background:var(--surface);border:1px dashed var(--line);border-radius:12px}
    #team-public-status:empty{display:none}
    @media(prefers-color-scheme:dark){.public-team .tc-versus strong,.public-team .tc-rubber-name{color:#8db7ff}.public-team .tc-rubber.is-called{background:#3b3215;color:#fff4c2}.public-team .tc-rubber.is-live{background:#11392a;color:#e5fff2}.public-team .tc-zone-tabs button[aria-selected=true]{background:#173358;color:#a9d1ff}}
    @media(max-width:760px){.public-team .tc-encounters{grid-template-columns:1fr}.public-team .tc-root table{min-width:580px}.public-team .tc-players{font-size:11px}}
</style>
