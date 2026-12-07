<style>
    .fq-organization-page > .fi-page-header-main-ctn > .fi-header {
        flex-direction: column;
        align-items: stretch;
    }
    .fq-organization-page > .fi-page-header-main-ctn > .fi-header .fi-header-heading {
        overflow-x: auto;
        white-space: nowrap;
        font-size: clamp(1rem, 3.5vw, 1.875rem);
    }
    .fq-organization-page > .fi-page-header-main-ctn > .fi-header .fi-header-actions-ctn {
        flex-wrap: wrap;
        margin-top: 0;
    }
    .fq-phase-heading { display:flex; justify-content:space-between; align-items:center; gap:.75rem; flex-wrap:wrap; margin-bottom:.7rem; }
    .fq-phase-heading h2 { font-size:1.1rem; font-weight:800; }
    .fq-phase-actions { display:flex; gap:.4rem; align-items:center; flex-wrap:wrap; }
    .fq-tournament-info{display:grid;grid-template-columns:auto repeat(5,minmax(0,1fr));gap:.7rem;align-items:center;margin-bottom:1rem;padding:.85rem 1rem;border:1px solid rgba(127,127,127,.25);border-radius:.85rem;background:rgba(127,127,127,.05)}
    .fq-tournament-logo{width:58px;height:58px;object-fit:contain}.fq-info-item small{display:block;color:#718096;font-size:.66rem;text-transform:uppercase;letter-spacing:.06em}.fq-info-item strong{display:block;margin-top:.15rem;font-size:.82rem}
    @media(max-width:950px){.fq-tournament-info{grid-template-columns:auto repeat(2,minmax(0,1fr))}}@media(max-width:560px){.fq-tournament-info{grid-template-columns:1fr 1fr}.fq-tournament-logo{grid-column:1/-1}}
    .fq-organization-page .tc-phase-tabs{gap:.55rem; border-bottom:0; margin:1rem 0; padding:0}
    .fq-organization-page .tc-phase-tabs button{min-width:10rem; border:1px solid rgba(59,130,246,.35); border-radius:.7rem; padding:.7rem .9rem; text-align:left}
    .fq-organization-page .tc-zone-tabs button{border:1px solid rgba(127,127,127,.3);border-radius:999px;padding:.45rem .75rem;font-size:.78rem;font-weight:800;white-space:nowrap}
    .fq-organization-page .tc-tabs button[aria-selected=true]{color:#fff;background:#173d7c;border-color:#173d7c}
    .fq-organization-page .tc-rubber.is-called{border-left:4px solid #e4a900;background:#fff5c7}
    .fq-organization-page .tc-rubber.is-live{border-left:4px solid #07844d;background:#dff7ea}
    .fq-organization-page .tc-pill.called{background:#e4a900;color:#17253a}.fq-organization-page .tc-pill.live{background:#07844d;color:#fff}
    .dark .fq-organization-page .tc-rubber.is-called{background:#3b3215;color:#fff4c2}.dark .fq-organization-page .tc-rubber.is-live{background:#11392a;color:#e5fff2}
</style>
