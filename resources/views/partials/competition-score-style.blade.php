@once
<style>
.competition-score,.fq-set-point,.set-point{display:inline-grid;place-items:center;min-width:1.35rem;height:1.2rem;padding:0 .12rem;border:1px solid #9aa8ba;background:var(--surface,#fff);color:var(--ink,#17253a);font-size:.62rem;font-weight:800;font-variant-numeric:tabular-nums;white-space:nowrap}
.dark .competition-score,.dark .fq-set-point,.dark .set-point{border-color:#53627a;background:#111a28;color:#eef4ff}
.competition-score.is-set-winner,.fq-set-point.is-set-winner,.set-point.is-set-winner{border-color:#07844d;background:#dff7ea;color:#067647;font-weight:900}
.dark .competition-score.is-set-winner,.dark .fq-set-point.is-set-winner,.dark .set-point.is-set-winner{border-color:#278b64;background:#11392a;color:#5aeda7}
.competition-score.is-live,.fq-set-point-live,.set-point.is-live{border-color:#1c73ce;background:#dceeff;color:#103d73}
.dark .competition-score.is-live,.dark .fq-set-point-live,.dark .set-point.is-live{background:#13365e;color:#dceeff}
.competition-winner,.fq-match-player.is-winner,.line.winner{color:#07844d;font-weight:900}
.dark .competition-winner,.dark .fq-match-player.is-winner,.dark .line.winner{color:#5aeda7}
.competition-result-list{display:grid;gap:.4rem;width:max-content;margin-inline:auto;text-align:left}
.competition-result-row{display:grid;grid-template-columns:5.5rem 1.7rem .5rem 1.7rem;gap:.25rem;align-items:center;line-height:1.3}
.competition-result-label{font-size:.72rem;color:var(--muted,#65758b);font-weight:500}
.dark .competition-result-label{color:#a9b8ca}
.competition-result-divider{text-align:center;color:#65758b}
.competition-result-total{border-top:1px solid #d8e0ea;padding-top:.5rem;margin-top:.15rem}
.dark .competition-result-total{border-color:#2b3950}
.competition-result-total .competition-result-label{font-weight:800;color:inherit}
.competition-results-table thead th{padding:.8rem .65rem;background:#f4f7fb;border-bottom:2px solid #d8e0ea;font-size:.7rem;letter-spacing:.025em}
.dark .competition-results-table thead th{background:#182334;border-color:#2b3950}
.competition-results-table tbody td{padding:1rem .65rem}
.competition-results-table tbody tr:nth-child(even){background:rgba(127,127,127,.035)}
.competition-results-table tbody td:nth-child(2){font-weight:750;min-width:8rem}
/* La cantidad de rondas es un parámetro; ninguna modalidad reserva columnas de ancho fijo. */
.competition-bracket-viewport{position:relative;width:100%;max-width:100%;min-width:0}
.competition-bracket-viewport.is-fitted{height:var(--competition-fitted-height);overflow:clip}
.competition-bracket-viewport.is-fitted>.competition-bracket-canvas{position:absolute;inset:0 auto auto 0;width:calc(100% / var(--competition-scale,1));transform:scale(var(--competition-scale,1));transform-origin:top left}
.competition-bracket-canvas{width:100%;min-width:0}
.competition-bracket-viewport.is-fitted .competition-bracket{min-height:calc(var(--competition-fitted-height) / var(--competition-scale,1))}
.competition-bracket-viewport.is-measuring .competition-bracket{min-height:0}
@media print{.competition-bracket-viewport.is-fitted{height:auto}.competition-bracket-viewport.is-fitted>.competition-bracket-canvas{position:static;width:100%;transform:none}.competition-bracket-viewport.is-fitted .competition-bracket{min-height:0}}
.competition-bracket.competition-bracket{--competition-round-gap:clamp(.35rem,1vw,1.25rem);display:grid;grid-template-columns:repeat(var(--competition-rounds,1),minmax(0,1fr));gap:var(--competition-round-gap);width:100%;min-width:0;max-width:100%;align-items:stretch;box-sizing:border-box}
.competition-bracket>section{min-width:0;max-width:100%;width:auto;container-type:inline-size}
.competition-bracket :is(.tc-match,.fq-match,.match,.tc-ko-shell,.fq-match-shell){min-width:0;max-width:100%;box-sizing:border-box;overflow-wrap:anywhere}
.competition-bracket :is(.fq-match-player,.line){min-width:0;flex-wrap:wrap}
.competition-bracket :is(.fq-match-player,.line)>span{min-width:0;overflow-wrap:anywhere}
.competition-bracket .tc-round:not(:last-child) .tc-ko-shell:after{right:calc(-1 * var(--competition-round-gap));width:var(--competition-round-gap)}
/* La llave usa filas compactas; conserva nombres, resultados, horarios y controles sin repetir tarjetas altas de la fase de zonas. */
.competition-bracket.competition-bracket .tc-match-top{padding:.35rem .5rem}
.competition-bracket.competition-bracket .tc-match-meta{margin-bottom:.15rem}
.competition-bracket.competition-bracket .tc-match-tools{padding:.2rem .5rem}
.competition-bracket.competition-bracket .tc-rubber{display:grid;grid-template-columns:minmax(0,.7fr) minmax(0,2fr) auto;gap:.15em .4em;padding:.3em .5em;margin:.2em;align-items:center}
.competition-bracket.competition-bracket .tc-rubber-head{grid-column:1;grid-row:1;margin:0;gap:.25em}
.competition-bracket .tc-rubber-head>[data-team-status]{display:none}
.competition-bracket.competition-bracket .tc-rubber-foot{grid-column:3;grid-row:1;margin:0;gap:.25em}
.competition-bracket.competition-bracket .tc-players{grid-column:2;grid-row:1;line-height:1.25}
.competition-bracket.competition-bracket .tc-players>span{white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
@container(max-width:15rem){.competition-bracket .tc-ko-shell .tc-versus,.competition-bracket.competition-bracket .tc-players{display:flex;flex-direction:column;gap:.3rem;text-align:center}.competition-bracket .tc-ko-shell .tc-versus strong:last-child,.competition-bracket .tc-players>span:last-child{text-align:center}.competition-bracket.competition-bracket .tc-rubber{padding:.5rem}.competition-bracket.competition-bracket .tc-rubber-head{flex-wrap:wrap}.competition-bracket.competition-bracket .tc-rubber-foot{justify-content:center}.competition-bracket .tc-rubber-target{white-space:nowrap}}
</style>
@endonce
