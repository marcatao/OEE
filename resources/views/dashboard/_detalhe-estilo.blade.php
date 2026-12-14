{{-- Estilo do "como chegamos neste número" (componentes.js item 7): o que é clicável e o quadro com os registros.
     Só variáveis do portal.css (temas claro e escuro). --}}
@once
  <style>
    [data-detalhe-url] { cursor:pointer; border-radius:.5rem; transition:box-shadow .15s, background-color .15s; }
    [data-detalhe-url]:hover { box-shadow:0 0 0 2px var(--primaria-suave); background-color:var(--primaria-suave); }
    [data-detalhe-url]:focus-visible { outline:3px solid var(--primaria); outline-offset:2px; }
    /* O medidor de OEE continua redondo (anel), como na Timeline: o destaque do clique acompanha o círculo. */
    .medidor[data-detalhe-url] { border-radius:50%; }
    .ph-clicavel:hover .ph-trilho, .ph-clicavel:focus .ph-trilho { stroke:var(--primaria); stroke-width:2; }
    .ph-clicavel:hover, .ph-clicavel:focus { box-shadow:none; background:none; outline:none; }
    .dialogo.dc-dialogo { width:min(72rem, 96vw); max-height:88vh; padding:0; overflow:hidden; display:flex; flex-direction:column; }
    .dialogo.dc-dialogo:not([open]) { display:none; }
    .dc-topo { display:flex; align-items:flex-start; justify-content:space-between; gap:1rem; padding:1rem 1.25rem .75rem; border-bottom:1px solid var(--borda); }
    .dc-topo h2 { margin:0; }
    .dc-topo p { margin:.15rem 0 0; }
    .dc-corpo { padding:1rem 1.25rem 1.25rem; overflow:auto; }
    .dc-conta { margin:.25rem 0 1rem; padding:.75rem 1rem; border-radius:.6rem; background:var(--primaria-suave); color:var(--texto); }
    .dc-conta p { margin:.2rem 0; }
    .dc-conta strong.dc-resultado { font-size:1.15rem; }
    .dc-partes { display:flex; flex-wrap:wrap; gap:.5rem; margin:.5rem 0 1rem; }
    .dc-partes > * { flex:1 1 11rem; padding:.6rem .8rem; border:1px solid var(--borda); border-radius:.6rem; }
    .dc-partes span { display:block; font-size:.8rem; color:var(--suave); }
    .dc-tabela td.num, .dc-tabela th.num { text-align:right; white-space:nowrap; }
    .dc-tabela tr.dc-fora td { color:var(--suave); }
    .dc-tabela tfoot td { font-weight:700; border-top:2px solid var(--borda-forte); }
    .dc-acoes { white-space:nowrap; }
    .dc-acoes > * + * { margin-left:.6rem; }
    /* Conferência ciclo a ciclo de um apontamento (dashboard._ciclos-apontamento). */
    .cic-topo-acoes { display:flex; gap:.5rem; flex-shrink:0; }
    .cic-fonte, .cic-limites { font-size:.85rem; margin:.1rem 0 .8rem; }
    .cic-legenda { margin-bottom:.2rem; }
    .cic-alternar { display:flex; flex-wrap:wrap; gap:.5rem; margin:.4rem 0 .8rem; }
    .cic-rolagem { max-height:55vh; overflow:auto; }
    .cic-tabela thead th { position:sticky; top:0; background:var(--cartao); z-index:1; }
    .cic-tabela time { font-variant-numeric:tabular-nums; white-space:nowrap; }
    .cic-nivel { display:inline-flex; align-items:center; gap:.4rem; white-space:nowrap; }
    .cic-tabela tr.cic-micro td { background:color-mix(in srgb, var(--alerta) 10%, transparent); }
    .cic-tabela tr.cic-parada td { background:color-mix(in srgb, var(--erro) 10%, transparent); }
    .cic-tabela tr.cic-sem-mudanca td { color:var(--suave); font-size:.85rem; }
    .apontamento-ciclos { display:flex; flex-wrap:wrap; align-items:center; gap:.5rem; }
    .apontamento-ciclos .botao { margin-left:auto; }
    .dc-carregando { padding:2rem; text-align:center; color:var(--suave); }
  </style>
@endonce
