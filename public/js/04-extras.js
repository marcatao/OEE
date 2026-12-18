
(function(){
  const $ = (s,r=document)=>r.querySelector(s), $$=(s,r=document)=>[...r.querySelectorAll(s)];
  /* ---------- Configuração do site (preparada para o gerenciador) ---------- */
  // O gerenciador pode injetar window.ALUMBRA_CONFIG antes deste script, ou chamar ALUMBRA.setConfig(nova).
  let CFG = window.ALUMBRA_CONFIG || ALUMBRA_DEFAULT;
  const BASE = document.documentElement.dataset.base || '', PATHMODE = !!BASE; const absRel = u => (PATHMODE && u && !/^(?:[a-z]+:|\/|data:)/i.test(u)) ? BASE + u : u; const mediaSrc = k => absRel((CFG.media && CFG.media[k]) || IMG[k] || '');
  const mqm = matchMedia('(max-width:760px)');
  function applyImages(root){ $$('[data-img]',root).forEach(el=>{ const k=(mqm.matches&&el.dataset.imgM)?el.dataset.imgM:el.dataset.img; el.classList.remove('img-missing'); const sl=el.closest&&el.closest('.slide'); if(sl && sl!==sl.parentElement.querySelector('.slide') && !sl.classList.contains('is-active') && el.dataset.srcPendente===undefined && el.dataset.carregado===undefined){ el.dataset.srcPendente=mediaSrc(k); el.removeAttribute('src'); } else { if(!el.hasAttribute('loading')) el.loading=el.closest('.top,.slide')?'eager':'lazy'; el.src=mediaSrc(k); el.dataset.carregado='1'; delete el.dataset.srcPendente; } }); }   /* lazy: imagens das páginas escondidas e abaixo da dobra só carregam quando aparecem */
  function carregaSlide(sl){ if(!sl) return; sl.querySelectorAll('img[data-src-pendente]').forEach(i=>{ i.src=i.dataset.srcPendente; i.dataset.carregado='1'; i.removeAttribute('data-src-pendente'); }); }
  function precarregaSlides(){ document.querySelectorAll('.slide.is-active').forEach(sl=>{ carregaSlide(sl); const n=sl.nextElementSibling; if(n&&n.classList&&n.classList.contains('slide')) carregaSlide(n); }); }
  document.addEventListener('error',e=>{ if(e.target&&e.target.tagName==='IMG') e.target.classList.add('img-missing'); },true);
  applyImages(document); new MutationObserver(precarregaSlides).observe(document.body,{subtree:true,attributes:true,attributeFilter:['class'],childList:true}); precarregaSlides(); if(mqm.addEventListener) mqm.addEventListener('change',()=>applyImages(document));
  function applyContacts(){
    const C=CFG.contacts||{};
    $$('[data-c]').forEach(el=>{
      const c=C[el.dataset.c]; if(!c) return;
      if(el.tagName==='A'){ el.href=c.href; if(c.external){ el.target='_blank'; el.rel='noopener noreferrer'; } }
      const L=$('[data-c-label]',el), N=$('[data-c-num]',el);
      if(L||N){ if(L) L.textContent=c.label; if(N) N.textContent=c.num; }
      else el.textContent = el.dataset.cFmt==='num' ? c.num : (c.label+' '+c.num); if(el.dataset.c==='fone'){ const h=el.closest('li')||el; h.hidden=!!(C.sac && c.href===C.sac.href); } }); }
  applyContacts();

  const CATS = ['Interruptores e tomadas','Automação e mobilidade','Quadros','Comando e proteção','Acessórios de instalação'];
  const P = [
    {id:'murano',name:'Murano',cat:CATS[0],alt:'Placas Murano em acabamentos escuro, branco e cobre',d:'Placas em acabamentos escuro, branco e cobre, para quem quer dar destaque à parede.'},
    {id:'siena_matte',name:'Siena Matte',cat:CATS[0],alt:'Placas Siena Matte em preto, branco e grafite',d:'Placas de acabamento fosco em preto, branco e grafite.'},
    {id:'graciamaxx',name:'Gracia Maxx',cat:CATS[0],alt:'Placa branca Gracia Maxx com duas tomadas',d:'Uma das maiores placas do mercado, em branco.'},
    {id:'gracia',name:'Gracia',cat:CATS[0],alt:'Placa branca Gracia com tomada',d:'Placa branca de linhas arredondadas.'},
    {id:'blisspro',name:'Bliss Pro',cat:CATS[0],alt:'Placa branca Bliss Pro com três teclas',d:'Linha branca com módulos de teclas.'},
    {id:'biancopro',name:'Bianco Pro',cat:CATS[0],alt:'Placa branca Bianco Pro com interruptor e tomada',d:'Linha branca com interruptor e tomada na mesma placa.'},
    {id:'inovapro',name:'Inova Pro',cat:CATS[0],alt:'Placa branca Inova Pro com interruptor e tomada',d:'Linha branca de traços retos com interruptor e tomada na mesma placa.'},
    {id:'class',name:'Inova Pro Class',cat:CATS[0],alt:'Placa preta brilhante Inova Pro Class',d:'Placa de acabamento preto brilhante para ambientes de visual sofisticado.'},
    {id:'siena',name:'Siena',cat:CATS[0],alt:'Placa branca Siena com dois interruptores e tomada',tag:'Um clássico de vendas.',d:'Placa acetinada, na cor branca, com tratamento antiaderente à sujeira. Linha presente em diversos empreendimentos residenciais e hoteleiros.'},
    {id:'modulospro',name:'Módulos Pro',cat:CATS[0],alt:'Módulos Pro: tomada, USB e interruptor',tag:'Mecanismos para 8 linhas de acabamento.',d:'Mecanismos projetados para serem funcionais, simples de instalar e com alta qualidade, compatíveis com 8 linhas de acabamento. Bornes com passagem livre e parafusos imperdíveis aceleram a instalação.'},
    {id:'bari',name:'Bari',cat:CATS[0],alt:'Placa branca Bari com dois interruptores e tomada',tag:'Resistente e durável.',d:'Linha monobloco, produzida em termoplástico de engenharia de alta durabilidade e na cor branca, que já vem pronta para ser instalada. Tem parafusos embutidos na placa, com tratamento antiferrugem, e desempenho ideal para locais com grande fluxo de pessoas.'},
    {id:'graciafacil',name:'Gracia Fácil',cat:CATS[0],alt:'Caixas de sobrepor Gracia Fácil nas cores preta e branca',tag:'Amplie sem quebrar paredes.',d:'Placas com caixa de sobrepor para ampliar a rede elétrica, de dados, imagem e som sem quebrar paredes. Instalação simples, compatível com canaletas, com certificação IP-30 e material antichama. Nas cores branco e preto.'},
    {id:'modulosgracia',name:'Módulos Gracia e Gracia Maxx',cat:CATS[0],alt:'Módulos de tomada e interruptor das linhas Gracia',tag:'Módulos compatíveis com as linhas Gracia.',d:'Interruptores, tomadas, conexão USB e módulos de comunicação compatíveis com as linhas Gracia, Gracia Maxx e Gracia Maxx Black. Bornes com passagem livre e parafusos imperdíveis aceleram a instalação.'},
    {id:'condulete',name:'Placas para condulete',cat:CATS[0],alt:'Placas para condulete em alto brilho',tag:'Até 6 circuitos.',d:'Permitem instalações com até 6 circuitos e se adaptam a conduletes de 1/2 e 3/4. Compatíveis com as linhas Módulos Pro e Inova Pro Class (Black Piano), com acabamento polido em alto brilho.'},
    {id:'profacil',name:'Pro Fácil',cat:CATS[0],alt:'Caixas de sobrepor Pro Fácil nas cores branca e preta',tag:'Ampliação sem quebrar paredes.',d:'Amplia a rede elétrica, de dados, imagem e som sem quebrar paredes. Placas e caixa para até três módulos, com fita autoadesiva para canaletas e pré-cortes internos que facilitam a inserção de canaletas de diferentes tamanhos.'},
    {id:'movelpro',name:'Móvel Pro',cat:CATS[0],alt:'Placas Móvel Pro em champagne e preto, com módulo USB',tag:'Compacta para áreas pequenas.',d:'Dimensões reduzidas para instalação em áreas pequenas, como batentes, divisórias e painéis. O suporte traz gabarito, a instalação usa serra copo de 35 mm e as placas têm 1 ou 2 módulos, com tratamento antiaderente à sujeira.'},
    {id:'vdi',name:'VDI Networking',cat:CATS[0],alt:'Canaleta e tomadas da linha VDI Networking',tag:'Cabeamento organizado.',d:'Conduz fios e cabos separadamente, reduzindo interferências eletromagnéticas, e protege contra dobras e torções. Placas de 3 e 5 módulos, em conformidade com a norma de cabeamento estruturado EIA/TIA 568B e 569A.'},
    {id:'vivax',name:'Vivax',cat:CATS[1],alt:'Interruptor Vivax sensível ao toque',d:'Interruptor sensível ao toque. Aciona por app (Wi-Fi), Bluetooth e comando de voz, em 5 opções de cores. Compatível com Alexa e Google Assistant.'},
    {id:'evcharger',name:'EV Charger',cat:CATS[1],alt:'Carregador EV Charger para veículos elétricos',d:'Carregador para veículos elétricos.'},
    {id:'quadro',name:'Quadros de embutir e sobrepor',cat:CATS[2],alt:'Quadro de distribuição de embutir com porta transparente',d:'Quadro de embutir com porta transparente para organizar os disjuntores.'},
    {id:'disjuntor',name:'Disjuntor caixa moldada',cat:CATS[3],alt:'Disjuntor de caixa moldada',d:'Proteção de circuitos em instalações de maior porte.'},
    {id:'contator',name:'Contatores de potência',cat:CATS[3],alt:'Contator de potência',d:'Comando de cargas e motores em painéis elétricos.'},
    {id:'dps',name:'DPS',cat:CATS[3],alt:'Dispositivo de proteção contra surtos',d:'Dispositivo de proteção contra surtos elétricos.'},
    {id:'albr3',name:'Disjuntores ALBR3 e ALBR6',cat:CATS[3],alt:'Disjuntor termomagnético ALBR bipolar',tag:'Proteção sob medida.',d:'Disjuntores termomagnéticos projetados com tecnologia Alumbra. Protegem as instalações elétricas e o patrimônio contra curto-circuito e sobrecarga, com dupla proteção.'},
    {id:'idr',name:'IDR',cat:CATS[3],alt:'IDR, interruptor diferencial residual bipolar',tag:'Proteção para a vida humana.',d:'Produzidos sob rigoroso sistema de qualidade e em conformidade com a norma NBR IEC 61008, os IDRs protegem as pessoas contra os efeitos de choques e fugas de corrente (30 mA).'},
    {id:'chave',name:'Chave de partida direta',cat:CATS[3],alt:'Chave de partida direta com botões liga e desliga',tag:'Comando e proteção em um só dispositivo.',d:'Desenvolvida para atuar na manobra e na proteção de motores elétricos monofásicos e trifásicos, com instalação e utilização simples.'},
    {id:'dmotor',name:'Disjuntor motor',cat:CATS[3],alt:'Disjuntor motor',tag:'Proteção de motores.',d:'Consulte o Catálogo Geral 2026 para ver as especificações.'},
    {id:'reles',name:'Relés térmicos',cat:CATS[3],alt:'Relé térmico',tag:'Proteção contra sobrecarga de motores.',d:'Consulte o Catálogo Geral 2026 para ver as especificações.'},
    {id:'barramentos',name:'Barramentos',cat:CATS[3],alt:'Barramento para quadro elétrico',tag:'Montagem organizada de quadros.',d:'Acessórios de montagem essencial para qualquer quadro elétrico, tornando a instalação mais prática, segura e organizada. Em versões tipo pino e tipo borne.'},
    {id:'dpi',name:'Caixa de proteção individual',cat:CATS[3],alt:'Caixa de proteção individual Smart Tec',tag:'Smart Tec.',d:'Design compacto e discreto, em material antichamas com classificação IP-30 e duas entradas para canaletas e eletrodutos. Ideal para ar-condicionado, micro-ondas, lava-louças e lavadoras.'},
    {id:'plugues',name:'Plugues e adaptadores',cat:CATS[4],alt:'Adaptador de tomada Alumbra',tag:'Padrão NBR 14136.',d:'Uma linha completa de plugues e adaptadores projetados para proporcionar a máxima segurança na conexão elétrica, no padrão ABNT NBR 14136.'},
    {id:'fitas',name:'Fitas isolantes',cat:CATS[4],alt:'Fita isolante em PVC',tag:'Isolação de emendas.',d:'Fitas isolantes em PVC para isolação de emendas e identificação de fios e cabos elétricos de baixa tensão, com passagem de energia de até 600 V. Há também a versão autofusão e as fitas antichamas.'},
    {id:'abracadeiras',name:'Abraçadeiras',cat:CATS[4],alt:'Abraçadeira de nylon preta',tag:'Nylon 6.6.',d:'Abraçadeiras em nylon 6.6, que formam um sistema de amarração com flexibilidade, resistência e segurança, para separar e organizar fios e cabos elétricos.'},
    {id:'alvenaria',name:'Caixas de embutir para alvenaria',cat:CATS[4],alt:'Caixa de embutir amarela para alvenaria',tag:'Estrutura reforçada.',d:'Caixa com estrutura reforçada que não deforma, alça de fixação reforçada e parafuso protegido, sem contato com a fiação. Nas cores amarela e preta.'}
  ];
  const DOCS_INFO = {"murano": {"d": "A Murano apresenta cores que seguem as últimas tendências de decoração, com design sofisticado e acabamento refinado em cada detalhe. Placa com microtextura em 5 cores (Branco, Inox, Corten, Ônix e Preto Matte), nas versões convencional e inteligente. A versão inteligente tem interruptor touch, Wi-Fi e Bluetooth e é controlada por comando de voz (Google Assistente e Alexa) e pelo App Alumbra Vivax.", "label": "Folder", "file": "FOLDER_MURANO_2024_DIGITAL_ 3.pdf"}, "siena_matte": {"d": "A linha Siena evolui com um acabamento fosco elegante e uma proposta contemporânea, combinando design atemporal, funcionalidade e sofisticação.", "label": "Flyer", "file": "0295_FLYER_SIENA_MATTE_A4_V02.pdf"}, "graciamaxx": {"d": "Uma das maiores placas do mercado: o tamanho maior ajuda a cobrir imperfeições da parede. O suporte permite fixação direta em drywall e divisórias, sem caixinha. Módulos compactos, design ultrafino e remoção frontal dos módulos. Agora também na cor Black.", "label": null, "file": null}, "gracia": {"d": "Placa ultrafina e rente à parede, com instalação em drywall sem caixinhas especiais, remoção frontal dos módulos, parafusos de rosca dupla (até 57% menos tempo de fixação) e tratamento antiaderente à sujeira.", "label": "Catálogo", "file": "ALUMBRA_CatalogoOnline_SolucoesInfraestruturaPredialeIndustrial.pdf"}, "blisspro": {"d": "Design robusto e sofisticado, com curvas suaves e branco mais branco. Inspirada na indústria automobilística alemã, é compatível com Módulos Pro e tem placa robusta para melhor cobertura de imperfeições na parede.", "label": "Catálogo", "file": "catalogoBliss2.pdf"}, "biancopro": {"d": "Placa em alto brilho, com tratamento antiaderente à sujeira, inspirada em um projeto de grande sucesso da Alumbra. Sistema modular que dá liberdade para montar os conjuntos conforme cada necessidade e é compatível com os Módulos Pro.", "label": null, "file": null}, "inovapro": {"d": "Design moderno inspirado na Escola de Arquitetura Bauhaus, com ângulos retos. Placa branca em alto brilho, com tratamento antiaderente à sujeira e tamanho maior, que ajuda a cobrir imperfeições da parede. Sistema modular, compatível com os Módulos Pro.", "label": null, "file": null}, "class": {"d": "O toque de classe que seu ambiente merece. Segue o design da Inova Pro, inspirado na Escola Alemã de Arquitetura Bauhaus, com quatro opções de cores: Black Piano, Grafite, Titanium e Champagne.", "label": "Catálogo", "file": "classDigita2.pdf"}, "vivax": {"d": "Interruptor Smart Wi-Fi sensível ao toque, nas versões 4x2 e 4x4, em 5 cores: Preto Ébano, Grafite, Champagne, Titanium e Branca. Controle pelo App Alumbra Vivax, por comando de voz (Alexa e Google Assistente), Wi-Fi e Bluetooth. A linha inclui o Smart Plug Wi-Fi e o Controle Universal Infravermelho.", "label": "Folder", "file": "VIVAX - FOLDER A4_WEB.pdf"}, "evcharger": {"d": "Os carregadores veiculares da Alumbra unem alta tecnologia e design resistente. Têm seleção de corrente, plug padrão NBR 14136 e ativação por Plug & Play, cartão RFID ou aplicativo. Versões monofásica e bifásica, de 220 a 240 V, com 16 A ou 32 A.", "label": "Flyer", "file": "FLYER_EV_CHARGER_WEB 2.pdf"}, "quadro": {"d": "Quadros de distribuição ensaiados segundo a norma NBR IEC 60670-1. Estrutura reforçada em ABS antichama IP40, com furos oblongos na tampa para ajuste de altura, tampa com sistema de travamento, bom espaço interno e design discreto.", "label": null, "file": null}, "disjuntor": {"d": "Disjuntores CM-S, termomagnéticos fixos. A estrutura em caixa moldada suporta altas correntes de curto-circuito, para distribuição de energia predial ou industrial.", "label": "Catálogo", "file": "CatalogoAlumbra_disjuntor_caixa_moldada.pdf"}, "contator": {"d": "Componente para manobrar cargas elétricas, com comandos manuais ou automáticos. Liga ou desliga cargas a partir de um circuito de comando à distância.", "label": "Catálogo", "file": "cat_alumbra_contatores_2015_21x31cm_11-25-2015.pdf"}, "dps": {"d": "Desvia os surtos de tensão para o aterramento do circuito, evita a queima de aparelhos e protege contra descargas atmosféricas em sistemas de baixa tensão.", "label": "Catálogo", "file": "CatalogoAlumbra_DPS.pdf"}};
  const CAT26='https://www.alumbra.com.br/arquivos/catalogos/catalogo-geral.pdf';
  P.forEach(p=>{const x=DOCS_INFO[p.id]; if(x){p.d=x.d; if(x.file){p.doc=x.label; p.file=x.file;}}});
  const LC = {murano:'#CC4F21',siena_matte:'#C72227',graciamaxx:'#E9C23F',gracia:'#E9C23F',blisspro:'#6B2371',biancopro:'#219AD5',inovapro:'#EE842E',class:'#1B314E',vivax:'#423C78',evcharger:'#248D78',albr3:'#0667AA',bari:'#87BE49',graciafacil:'#E9C23F',modulosgracia:'#E9C23F',condulete:'#EE842E',profacil:'#EE842E',movelpro:'#EF832C',vdi:'#6E4A8C',plugues:'#4C9A3F',fitas:'#4C9A3F',abracadeiras:'#4C9A3F',alvenaria:'#4C9A3F',idr:'#0667AA',chave:'#0667AA',dmotor:'#0667AA',reles:'#0667AA',barramentos:'#0667AA',dpi:'#0667AA',siena:'#037C4A',modulospro:'#5E6A73',lampada:'#97C23D',controlador:'#97C23D',quadro:'#0E6AAC',disjuntor:'#0667AA',contator:'#0366AB',dps:'#0667AA'};
  function lite(hex){const n=parseInt(hex.slice(1),16),r=n>>16&255,g=n>>8&255,b=n&255,mx=Math.max(r,g,b)/255,mn=Math.min(r,g,b)/255,d=mx-mn;let h=0,s=0,l=(mx+mn)/2;
    if(d){s=l>.5?d/(2-mx-mn):d/(mx+mn);if(mx===r/255)h=((g-b)/255/d)+(g<b?6:0);else if(mx===g/255)h=((b-r)/255/d)+2;else h=((r-g)/255/d)+4;h/=6;}
    l=Math.max(l,.56);s=Math.max(s,.55);return `hsl(${Math.round(h*360)} ${Math.round(s*100)}% ${Math.round(l*100)}%)`;}
  P.forEach(p=>{p.lc=LC[p.id]||'#00A63B'; p.lcd=lite(p.lc);});
  const byId = Object.fromEntries(P.map(p=>[p.id,p]));
  // Linhas agrupadas: abrem a janela lateral com a lista de opções (mesmo padrão das demais linhas)
  const GROUPS=[{id:'protecao',name:'Comando e proteção',cat:'Linha de produtos',alt:'Disjuntor, IDR, DPS e disjuntor de caixa moldada Alumbra',img:'prot_cut',lc:'#0667AA',
    d:'Soluções integradas em materiais elétricos, comando e proteção para projetos de diferentes segmentos, tamanhos e complexidades.',
    options:['quadro','disjuntor','albr3','idr','dps','contator','chave','dmotor','reles','barramentos','dpi']},
    {id:'acessorios',name:'Acessórios de instalação',cat:'Linha de produtos',alt:'Adaptador, fita isolante e caixas de embutir Alumbra',img:'acess_cut',lc:'#4C9A3F',
    d:'Plugues e adaptadores, fitas isolantes, abraçadeiras e caixas de embutir para alvenaria: o que a obra precisa para uma instalação elétrica prática, segura e organizada.',
    options:['plugues','fitas','abracadeiras','alvenaria']}];
  GROUPS.forEach(g=>{ g.lcd=lite(g.lc); byId[g.id]=g; g.options.forEach(o=>{ if(byId[o]) byId[o].parent=g.id; }); });
  
  /* ---------- Selo de garantia (arte do catálogo Alumbra) e galeria de imagens ---------- */
  function descreverGarantia(m){ m=Number(m); const anos=m%12===0, n=anos?m/12:m; const un=anos?(n===1?'ANO':'ANOS'):(n===1?'MÊS':'MESES'); return {n,un,texto:n+' '+un.toLowerCase()}; }
  const WARRANTY_ELE_DEFAULT={"murano": 12, "smarttec": 12};   /* faixa "ELETRÔNICOS N ANO*": sugerida onde o catálogo a mostra; o gerenciador liga, desliga ou edita em cada linha */
  const BADGES_DEFAULT={"murano": ["selo_uv_verde"], "siena_matte": ["selo_uv_verde"], "vivax": ["selo_uv_verde"], "class": ["selo_uv_verde"], "graciafacil": ["selo_uv_verde"], "modulosgracia": ["selo_uv_verde"], "gracia": ["selo_uv_verde"], "graciamaxx": ["selo_uv_verde"], "modulospro": ["selo_uv_verde"], "condulete": ["selo_uv_verde"], "inovapro": ["selo_uv_verde"], "blisspro": ["selo_uv_verde"], "biancopro": ["selo_uv_verde"], "profacil": ["selo_uv_verde"], "movelpro": ["selo_uv_verde"], "siena": ["selo_uv_verde"], "bari": ["selo_uv_verde"], "quadro": ["selo_antichama", "selo_ip40"], "smarttec": ["selo_antichama"]};   /* selos extras ao lado da garantia, do catálogo 2026; o gerenciador muda por linha */
  const SELO_QUADRADO={selo_antichama:1,selo_ip40:1}, SELO_REDONDO={selo_garantia_24_canaletas:1};   /* redondo = mesmo tamanho do selo de garantia */
  const ALT_BADGE={"selo_uv":"Proteção contra raios UV","selo_uv_verde":"Proteção contra raios UV","selo_antichama":"Material anti chama","selo_ip40":"IP40, grau de proteção","selo_garantia_24_canaletas":"Selo 2 anos de garantia para canaletas"};
  function showSeal(p,ctx){ if(p&&p.semSelo) return false; const s=p&&p.sealShow; return !s||s[ctx]!==false; }
  function showBadge(p,k,ctx){ const b=p&&p.badgeShow&&p.badgeShow[k]; return b?b[ctx]!==false:true; }   /* selos extras (UV, antichama, IP40, canaletas) também nas fotos da lista desde 15/12/2026 */
  function specsHTML(p){ const l=p&&p.specs; return l&&l.length?'<section class="d-specs" aria-labelledby="dSpecs"><h3 id="dSpecs">Especificações</h3><dl>'+l.map(x=>'<dt>'+escH(x.label)+'</dt><dd>'+escH(x.value)+'</dd>').join('')+'</dl></section>':''; }
  function badgesHTML(p,ctx){ const l=((p&&p.badges)||[]).filter(k=>!ctx||showBadge(p,k,ctx)); return l.map(k=>'<img class="selo-extra'+(SELO_QUADRADO[k]?' selo-quadrado':'')+(SELO_REDONDO[k]?' selo-redondo':'')+'" src="'+mediaSrc(k)+'" alt="'+escH(((typeof CFG!=='undefined'&&CFG&&CFG.mediaAlt)||{})[k]||ALT_BADGE[k]||'Selo')+'">').join(''); }
  const CAT_COR_DEFAULT={"Interruptores e tomadas":"#00A03A","Automação e mobilidade":"#423C78","Quadros":"#0E6AAC","Comando e proteção":"#0667AA","Acessórios de instalação":"#4C9A3F"};
  function corSelo(p){ return '#00A03A'; }
  function eleTxt(p){ const g=(typeof CFG!=='undefined'&&CFG&&CFG.site&&CFG.site.selos&&CFG.site.selos.faixa)||''; return (p&&p.warrantyEleText)||g||'ELETRÔNICOS {prazo}*'; }
  function faixaTxt(e,txt){ return escH(String(txt||'ELETRÔNICOS {prazo}*').replace('{prazo}',e.n+' '+e.un)); }
  /* Selos oficiais da Alumbra (dez/2026): o selo de garantia é a ARTE do Marketing (img/selos) para o prazo da linha;
     só um prazo sem arte cai no selo desenhado abaixo. */
  const SELO_ARTE={'12|0':'selo_garantia_12','24|0':'selo_garantia_24','60|0':'selo_garantia_60','60|12':'selo_garantia_60_12'};
  function seloSVG(meses,larg,ele,cor,txt){ { const k=SELO_ARTE[Number(meses)+'|'+(Number(ele)||0)]; if(k){ const d=descreverGarantia(meses), e=ele?descreverGarantia(ele):null; return '<img class="selo-garantia selo-arte" src="'+mediaSrc(k)+'" alt="Selo '+d.texto+' de garantia'+(e?', eletrônicos '+e.texto:'')+'" width="'+larg+'" decoding="async">'; } } const d=descreverGarantia(meses), dig=String(d.n).length, F='Outfit,Poppins,Segoe UI,system-ui,sans-serif', cp=larg<48, e=ele?descreverGarantia(ele):null, fx=!!e&&!cp, tl=!!e&&cp, K=/^#[0-9A-Fa-f]{6}$/.test(cor||'')?cor:'#00A03A'; const tam=dig===1?98:dig===2?56:34, x=dig===1?26:dig===2?16:10, fs=d.un.length>4?13:15, c=' font-family="'+F+'" font-weight="800" fill="#fff" text-rendering="geometricPrecision"'; const H=fx?148:(tl?150:120), VW=tl?180:120, SW=tl?Math.round(larg*1.5):larg; return '<svg class="selo-garantia" viewBox="0 0 '+VW+' '+H+'" width="'+SW+'" height="'+Math.round(SW*H/VW)+'" role="img" aria-label="Garantia de '+d.texto+(e?'. Itens eletrônicos: '+e.texto:'')+'" focusable="false">' +'<rect x="2" y="2" width="116" height="116" rx="17" fill="'+K+'"/>' +'<text x="'+x+'" y="104" font-family="'+F+'" font-size="'+tam+'" font-weight="800" fill="#fff" transform="skewX(-9)">'+d.n+'</text>' +(cp?'<text'+c+' transform="translate(108 108) rotate(-90)" font-size="'+(d.un.length>4?25:31)+'" letter-spacing=".5">'+d.un+'</text>' :'<text'+c+' transform="translate(93 108) rotate(-90)" font-size="'+fs+'" letter-spacing=".3">'+d.un+' DE</text><text'+c+' transform="translate(111 108) rotate(-90)" font-size="'+fs+'" letter-spacing=".3">GARANTIA</text>') +(tl?'<rect x="0" y="124" width="176" height="26" rx="13" fill="'+K+'"/><text'+c+' x="88" y="143" font-size="16.5" text-anchor="middle" textLength="160" lengthAdjust="spacingAndGlyphs">'+faixaTxt(e,txt)+'</text>':'') +(fx?'<rect x="6" y="124" width="108" height="22" rx="11" fill="'+K+'"/><text'+c+' x="60" y="139.8" font-size="11" text-anchor="middle" textLength="100" lengthAdjust="spacingAndGlyphs">'+faixaTxt(e,txt)+'</text>':'')+'</svg>'; } const escH=s=>String(s==null?'':s).replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
  const GaleriaLib = (function(){
// Galeria de imagens da linha (detalhe do produto). Sem dependências: o mesmo código roda na prévia do gerenciador e no site.
// Cada imagem tem: transição (como entra: fade, slide, zoom, none) e apresentação (como é mostrada: contain, cover, zoom-in, zoom-out).
const cria = (tag, classe, attrs = {}) => { const e = document.createElement(tag); if (classe) e.className = classe; for (const [k, v] of Object.entries(attrs)) e.setAttribute(k, v); return e; };

const TRANSICOES = { fade: 'Esmaecer', slide: 'Deslizar', zoom: 'Zoom suave', none: 'Corte seco' };
const APRESENTACOES = { contain: 'Inteira, ajustada à moldura', cover: 'Preencher a moldura', 'zoom-in': 'Zoom lento, aproximando', 'zoom-out': 'Zoom lento, afastando' };

/**
 * cfg = { itens: [{ url, alt, legenda, transicao, apresentacao, duracao_s }], autoplay: bool, intervalo_s: número }
 * Devolve { el, ir(n), pausar(), destruir() }.
 */
function montarGaleria(cfg, opcoes = {}) {
  const itens = (cfg.itens || []).filter((i) => i && i.url);
  const reduz = typeof matchMedia === 'function' && matchMedia('(prefers-reduced-motion: reduce)').matches;
  const autoplay = !!cfg.autoplay && !reduz && itens.length > 1;
  const intervalo = Math.min(20, Math.max(2, Number(cfg.intervalo_s) || 5));
  const raiz = cria('div', 'gal', { role: 'group', 'aria-roledescription': 'carrossel', 'aria-label': opcoes.rotulo || 'Imagens do produto', tabindex: itens.length > 1 ? '0' : '-1' });
  const palco = cria('div', 'gal-stage'); raiz.append(palco);
  let atual = -1, timer = null, pausado = false, destruida = false, ultimaDirecao = 1;

  const slides = itens.map((it) => {
    const fig = cria('figure', 'gal-slide');
    fig.dataset.tr = reduz ? 'none' : (it.transicao || 'fade');
    fig.dataset.ap = reduz && (it.apresentacao || '').startsWith('zoom') ? 'contain' : (it.apresentacao || 'contain');
    fig.style.setProperty('--gal-dur', `${Number(it.duracao_s) || intervalo}s`);
    const img = cria('img', '', { alt: it.alt || it.legenda || '', decoding: 'async', draggable: 'false' });
    img.src = it.url; fig.append(img);
    palco.append(fig);
    return fig;
  });
  const legendaEl = cria('p', 'gal-legenda', { 'aria-live': 'polite' }); if (itens.some((i) => i.legenda)) raiz.append(legendaEl);

  let pontos = [], miniaturas = [], faixa = null, btnPausa = null;
  if (itens.length > 1) {
    const ant = cria('button', 'gal-btn gal-ant', { type: 'button', 'aria-label': 'Imagem anterior' }); ant.textContent = '‹';
    const prox = cria('button', 'gal-btn gal-prox', { type: 'button', 'aria-label': 'Próxima imagem' }); prox.textContent = '›';
    ant.addEventListener('click', () => ir(atual - 1, true)); prox.addEventListener('click', () => ir(atual + 1, true));
    palco.append(ant, prox);
    const barra = cria('div', 'gal-barra');
    const dots = cria('div', 'gal-pontos');
    pontos = itens.map((_, i) => { const b = cria('button', 'gal-ponto', { type: 'button', 'aria-label': `Ir para a imagem ${i + 1} de ${itens.length}` }); b.addEventListener('click', () => ir(i, true)); dots.append(b); return b; });
    barra.append(dots);
    if (autoplay) {
      btnPausa = cria('button', 'gal-pausa', { type: 'button', 'aria-label': 'Pausar a passagem automática' }); btnPausa.textContent = 'Pausar';
      btnPausa.addEventListener('click', () => { pausado = !pausado; btnPausa.textContent = pausado ? 'Continuar' : 'Pausar'; btnPausa.setAttribute('aria-label', pausado ? 'Continuar a passagem automática' : 'Pausar a passagem automática'); pausado ? parar() : agendar(); });
      barra.append(btnPausa);
    }
    // faixa de miniaturas (o carrossel das imagens menores): clicar leva à imagem; a atual fica destacada
    if (opcoes.miniaturas !== false) {
      faixa = cria('div', 'gal-thumbs', { role: 'group', 'aria-label': 'Miniaturas das imagens' });
      miniaturas = itens.map((it, i) => {
        const b = cria('button', 'gal-thumb', { type: 'button', 'aria-label': `Ver a imagem ${i + 1} de ${itens.length}${it.legenda ? ': ' + it.legenda : ''}` });
        const im = cria('img', '', { alt: '', decoding: 'async', loading: 'lazy', draggable: 'false' }); im.src = it.url; b.append(im);
        b.addEventListener('click', () => ir(i, true)); faixa.append(b); return b;
      });
      raiz.append(faixa);
    }
    raiz.append(barra);
    raiz.addEventListener('keydown', (e) => { if (e.key === 'ArrowLeft') { e.preventDefault(); ir(atual - 1, true); } else if (e.key === 'ArrowRight') { e.preventDefault(); ir(atual + 1, true); } });
    let x0 = null;
    palco.addEventListener('touchstart', (e) => { x0 = e.touches[0].clientX; }, { passive: true });
    palco.addEventListener('touchend', (e) => { if (x0 == null) return; const dx = e.changedTouches[0].clientX - x0; x0 = null; if (Math.abs(dx) > 40) ir(atual + (dx < 0 ? 1 : -1), true); });
    raiz.addEventListener('mouseenter', () => { if (autoplay) parar(); }); raiz.addEventListener('mouseleave', () => { if (autoplay && !pausado) agendar(); });
    raiz.addEventListener('focusin', () => { if (autoplay) parar(); }); raiz.addEventListener('focusout', () => { if (autoplay && !pausado) agendar(); });
  }
  const visivel = () => { if (typeof document !== 'undefined' && document.hidden) parar(); else if (autoplay && !pausado) agendar(); };
  if (autoplay && typeof document !== 'undefined') document.addEventListener('visibilitychange', visivel);

  function parar() { clearTimeout(timer); timer = null; }
  function agendar() {
    parar(); if (!autoplay || pausado || destruida || atual < 0) return;
    const seg = Number(itens[atual].duracao_s) || intervalo;
    timer = setTimeout(() => ir(atual + 1, false), seg * 1000);
  }
  function ir(n, manual) {
    if (!slides.length || destruida) return;
    const proximo = ((n % slides.length) + slides.length) % slides.length;
    if (proximo === atual) return;
    ultimaDirecao = n < atual ? -1 : 1;
    palco.dataset.dir = String(ultimaDirecao);
    slides.forEach((s, i) => { if (i === atual) { s.classList.remove('on'); s.classList.add('saiu'); } else if (i !== proximo) s.classList.remove('on', 'saiu'); });
    const entra = slides[proximo]; entra.classList.remove('saiu'); void entra.offsetWidth; entra.classList.add('on');
    const saiu = atual >= 0 ? slides[atual] : null; if (saiu) setTimeout(() => saiu.classList.remove('saiu'), 900);
    atual = proximo;
    pontos.forEach((b, i) => { if (i === atual) b.setAttribute('aria-current', 'true'); else b.removeAttribute('aria-current'); });
    miniaturas.forEach((b, i) => { if (i === atual) b.setAttribute('aria-current', 'true'); else b.removeAttribute('aria-current'); });
    if (faixa && miniaturas[atual]) { const b = miniaturas[atual]; faixa.scrollTo({ left: Math.max(0, b.offsetLeft - (faixa.clientWidth - b.clientWidth) / 2), behavior: reduz ? 'auto' : 'smooth' }); }
    legendaEl.textContent = itens[atual].legenda || '';
    if (manual && autoplay && !pausado) agendar(); else if (!manual) agendar();
  }
  ir(0, false);
  return { el: raiz, ir: (n) => ir(n, true), pausar: parar, destruir() { destruida = true; parar(); if (typeof document !== 'undefined') document.removeEventListener('visibilitychange', visivel); raiz.remove(); } };
}

    return { montarGaleria: montarGaleria };
  })();
  let galAtual=null;
  document.addEventListener('close',function(e){ if(e.target&&e.target.id==='drawer'&&galAtual){ galAtual.destruir(); galAtual=null; } },true);
  const WARRANTY_DEFAULT={"murano": 60, "siena_matte": 60, "graciamaxx": 60, "gracia": 60, "blisspro": 60, "biancopro": 60, "inovapro": 60, "class": 60, "siena": 60, "modulospro": 60, "bari": 60, "graciafacil": 60, "modulosgracia": 60, "condulete": 60, "profacil": 60, "movelpro": 60, "vdi": 60, "vivax": 60, "evcharger": 24, "quadro": 12, "disjuntor": 60, "contator": 12, "dps": 60, "albr3": 60, "idr": 12, "chave": 60, "dmotor": 60, "reles": 60, "barramentos": 60, "dpi": 60, "plugues": 60, "fitas": 60, "abracadeiras": 60, "alvenaria": 60, "smarttec": 60, "sensores": 12, "tampas": 12, "caixaspassagem": 12, "quadrosdist": 12};   /* prazos informados pela Alumbra; o gerenciador pode mudar cada um */
  const WARRANTY_NOTE_DEFAULT={"murano": "Contra defeitos de fabricação.", "siena_matte": "Contra defeitos de fabricação.", "graciamaxx": "Contra defeitos de fabricação.", "gracia": "Contra defeitos de fabricação.", "blisspro": "Contra defeitos de fabricação.", "biancopro": "Contra defeitos de fabricação.", "inovapro": "Contra defeitos de fabricação.", "class": "Contra defeitos de fabricação.", "siena": "Contra defeitos de fabricação.", "modulospro": "Contra defeitos de fabricação.", "bari": "Contra defeitos de fabricação.", "graciafacil": "Contra defeitos de fabricação.", "modulosgracia": "Contra defeitos de fabricação.", "condulete": "Contra defeitos de fabricação.", "profacil": "Contra defeitos de fabricação.", "movelpro": "Contra defeitos de fabricação.", "vdi": "Contra defeitos de fabricação.", "vivax": "Contra defeitos de fabricação.", "quadro": "Contra defeitos de fabricação.", "disjuntor": "Contra defeitos de fabricação.", "dps": "Contra defeitos de fabricação.", "albr3": "Contra defeitos de fabricação.", "idr": "Contra defeitos de fabricação.", "chave": "Contra defeitos de fabricação.", "dmotor": "Contra defeitos de fabricação.", "reles": "Contra defeitos de fabricação.", "barramentos": "Contra defeitos de fabricação.", "dpi": "Contra defeitos de fabricação.", "plugues": "Contra defeitos de fabricação.", "fitas": "Contra defeitos de fabricação.", "abracadeiras": "Contra defeitos de fabricação.", "alvenaria": "Contra defeitos de fabricação.", "smarttec": "Contra defeitos de fabricação.", "sensores": "Contra defeitos de fabricação.", "tampas": "Contra defeitos de fabricação.", "caixaspassagem": "Contra defeitos de fabricação.", "quadrosdist": "Contra defeitos de fabricação."};
  const GALLERY_DEFAULT={"murano": ["murano", "murano_plate_cut", "murano_relevo"], "siena_matte": ["siena_matte", "siena_matte_cut"], "evcharger": ["evcharger", "ev_cut"], "vivax": ["vivax", "vivax_cut"], "class": ["class", "class_cut"], "graciafacil": ["graciafacil", "graciafacil_cut"], "gracia": ["gracia", "gracia_cut"], "graciamaxx": ["graciamaxx", "hero_room"], "modulospro": ["modulospro", "modulos_cut"], "condulete": ["condulete", "condulete_cut"], "inovapro": ["inovapro", "inova_cut"], "blisspro": ["blisspro", "bliss_cut"], "biancopro": ["biancopro", "bianco_cut"], "profacil": ["profacil", "profacil_cut"], "movelpro": ["movelpro", "movel_cut"], "vdi": ["vdi", "vdi_cut"], "siena": ["siena", "siena_cut"], "bari": ["bari", "bari_cut"], "tradicional": ["tradicional", "tradicional_2", "tradicional_3"], "infoline": ["infoline", "infoline_2", "infoline_3"], "sensorpresenca": ["sensorpresenca"], "autofusao": ["autofusao", "autofusao_2"]};
  const MEDIA_ALT={"murano_relevo": "Detalhe ampliado da microtextura em relevo da placa Murano, com uma tecla e o indicador luminoso azul"};
  function galleryOf(p){
    if(p.gallery&&p.gallery.items&&p.gallery.items.length) return p.gallery;
    const ks=GALLERY_DEFAULT[p.id]||[p.img||p.id];
    return {autoplay:true,interval:5,items:ks.map(k=>({media:k,alt:MEDIA_ALT[k],transition:'fade',fit:k==='hero_room'?'cover':'contain'}))};
  }

  /* Regra dos selos (Marketing, 15/12/2026). g = garantia em meses, e = faixa "eletrônicos" em meses, b = selos extras.
     Linha fora da regra fica SEM selo (o texto da garantia na página continua). */
  const SELOS_REGRA=(()=>{ const r={}, cinco=['murano','siena_matte','class','graciafacil','modulosgracia','gracia','graciamaxx','modulospro','inovapro','blisspro','biancopro','profacil','movelpro','vdi','siena','bari','smarttec','plugues'],
      uv=['murano','siena_matte','class','graciafacil','modulosgracia','gracia','graciamaxx','modulospro','inovapro','blisspro','biancopro','profacil','movelpro'],
      um=['vivax','sensores','quadro','quadrosdist','albr3','idr','dps','chave','disjuntor','barramentos','dpi','alvenaria'];
    cinco.forEach(id=>{ r[id]={g:60,e:12,b:[]}; }); um.forEach(id=>{ r[id]={g:12,e:null,b:[]}; });
    uv.forEach(id=>{ r[id].b.push('selo_uv_verde'); });
    ['quadro','quadrosdist'].forEach(id=>{ r[id].b.push('selo_antichama','selo_ip40'); });
    r.evcharger={g:24,e:null,b:[]};
    return r; })();
  function aplicarSelosOficiais(){ Object.keys(byId).forEach(id=>{ const p=byId[id], r=SELOS_REGRA[id];
    if(!r){ p.semSelo=true; p.badges=[]; return; }
    p.semSelo=false; p.warranty=r.g; p.warrantyEle=r.e; p.warrantyEleText=null; p.badges=r.b.slice(); p.sealShow=null; p.badgeShow=null;
    if(r.e&&!p.warrantyNote) p.warrantyNote='Contra defeitos de fabricação.'; }); }
  let PALL=null, customIds=[];
  function applyProducts(){
    if(!PALL) PALL=P.slice();
    const o=(CFG&&CFG.products)||{}, ocultos=new Set((CFG&&CFG.hiddenProducts)||[]);
    if(CFG&&CFG.categories&&CFG.categories.length){ CATS.length=0; CFG.categories.forEach(c=>CATS.push(c)); }   /* ordem e nomes das categorias vêm do gerenciador */
    customIds.forEach(id=>{ delete byId[id]; }); customIds=[];
    Object.keys(byId).forEach(id=>{ const p=byId[id]; if(p.lc0===undefined) p.lc0=p.lc; p.lc=p.lc0; if(p.lc) p.lcd=lite(p.lc);
      if(p.options0===undefined&&p.options) p.options0=p.options.slice(); if(p.options0) p.options=p.options0.slice();
      p.warranty=WARRANTY_DEFAULT[id]||null; p.warrantyEle=WARRANTY_ELE_DEFAULT[id]||null; p.badges=(BADGES_DEFAULT[id]||[]).slice(); p.warrantyEleText=null; p.sealShow=null; p.badgeShow=null; p.specs=null; p.warrantyNote=WARRANTY_NOTE_DEFAULT[id]||null; p.gallery=null; p.hidden=ocultos.has(id); });
    /* linhas e grupos criados no gerenciador (ids que o site não conhece), na ordem definida lá */
    Object.keys(o).filter(id=>!byId[id]&&o[id]&&o[id].name).sort((a,b)=>(o[a].order||0)-(o[b].order||0)).forEach(id=>{
      const v=o[id], lc=v.color||'#26804B';
      const np={id, name:escH(v.name), cat:(CATS.indexOf(v.cat)>=0?v.cat:CATS[0]), alt:escH(v.name), d:escH(v.d||''), tag:escH(v.tag||''), lc, lcd:lite(lc), img:v.img||id, custom:true, hidden:ocultos.has(id)};
      if(v.group) np.options=[]; byId[id]=np; customIds.push(id); });
    Object.keys(o).forEach(id=>{ const p=byId[id], v=o[id]; if(!p||!v) return; if(v.name) p.name=escH(v.name); if(v.tag!==undefined) p.tag=escH(v.tag); if(v.d) p.d=escH(v.d);   /* texto do gerenciador entra escapado: os modelos do site usam innerHTML */
      if(v.cat&&(CATS.indexOf(v.cat)>=0||v.cat==='Linha de produtos')) p.cat=v.cat; if(v.img) p.img=v.img;
      if(v.color){ p.lc=v.color; p.lcd=lite(v.color); }
      if(v.group&&Array.isArray(v.options)) p.options=v.options.filter(x=>byId[x]&&x!==id);
      if(v.d!==undefined||v.name){ p.warranty=v.warranty||null; p.warrantyEle=v.warrantyEle||null; p.badges=Array.isArray(v.badges)?v.badges:[]; p.warrantyEleText=v.warrantyEleText||null; p.sealShow=v.sealShow||null; p.badgeShow=v.badgeShow||null; p.specs=Array.isArray(v.specs)?v.specs:null; p.warrantyNote=v.warrantyNote?escH(v.warrantyNote):null; p.gallery=v.gallery||null; }   /* entrada completa do gerenciador: vale como veio */
      else { if(v.warranty!==undefined) p.warranty=v.warranty||null; if(v.warrantyEle!==undefined) p.warrantyEle=v.warrantyEle||null; if(Array.isArray(v.badges)) p.badges=v.badges; if(v.warrantyEleText!==undefined) p.warrantyEleText=v.warrantyEleText||null; if(v.sealShow) p.sealShow=v.sealShow; if(v.badgeShow) p.badgeShow=v.badgeShow; if(Array.isArray(v.specs)) p.specs=v.specs; if(v.warrantyNote!==undefined) p.warrantyNote=v.warrantyNote?escH(v.warrantyNote):null; if(v.gallery) p.gallery=v.gallery; } });
    aplicarSelosOficiais();
    Object.keys(byId).forEach(id=>{ delete byId[id].parent; });
    Object.keys(byId).forEach(gid=>{ const g=byId[gid]; if(g.options) g.options.forEach(oid=>{ if(byId[oid]) byId[oid].parent=gid; }); });
    /* lista visível: na ordem definida no gerenciador (sem ela, a original), sem as removidas */
    const catIx=p=>{ const i=CATS.indexOf(p.cat); return i<0?99:i; }; const ordem=p=>{ const v=o[p.id]; return v&&v.order!=null?v.order:100000+PALL.indexOf(p); };
    P.length=0; PALL.concat(customIds.map(id=>byId[id])).filter(p=>!p.hidden).sort((a,b)=>(catIx(a)-catIx(b))||(ordem(a)-ordem(b))).forEach(p=>P.push(p));
  }
  const TAGS={murano:'Cores da decoração, com microtextura.',siena_matte:'Acabamento matte em três cores.',graciamaxx:'Uma das maiores placas do mercado.',gracia:'Design ultrafino, rente à parede.',blisspro:'Design robusto e sofisticado.',biancopro:'Alto brilho e sistema modular.',inovapro:'Design moderno e sempre limpa.',class:'O design da Inova Pro em novas cores.',vivax:'Automação residencial.',evcharger:'Mobilidade elétrica.',quadro:'Organização e proteção do circuito.',disjuntor:'Proteção para altas correntes.',contator:'Manobra de cargas elétricas.',dps:'Proteção contra surtos.',siena:'Um clássico de vendas.'};
  Object.keys(TAGS).forEach(k=>{ if(byId[k]&&!byId[k].tag) byId[k].tag=TAGS[k]; });
  applyProducts();
  const PAGES = {inicio:'Início',produtos:'Produtos',empresa:'Empresa',eco:'Alumbra ECO',representantes:'Representantes',contato:'Contato',documentos:'Catálogos e manuais',manuais:'Manuais',privacidade:'Política de privacidade',trabalhe:'Trabalhe conosco'};
  const PATHS={inicio:'',produtos:'produtos',empresa:'empresa',eco:'eco',representantes:'representantes',contato:'contato',documentos:'documentos',manuais:'manuais',privacidade:'politica-privacidade-alumbra',trabalhe:'trabalhe-conosco'};
  const PGPATH=Object.fromEntries(Object.entries(PATHS).map(([k,v])=>[v,k]));
  const slugify=s=>(s||'').normalize('NFD').replace(/[\u0300-\u036f]/g,'').toLowerCase().replace(/[^a-z0-9]+/g,'-').replace(/^-+|-+$/g,'');
  const UFNOME={AC:'Acre',AL:'Alagoas',AM:'Amazonas',AP:'Amapá',BA:'Bahia',CE:'Ceará',DF:'Distrito Federal',ES:'Espírito Santo',GO:'Goiás',MA:'Maranhão',MG:'Minas Gerais',MS:'Mato Grosso do Sul',MT:'Mato Grosso',PA:'Pará',PB:'Paraíba',PE:'Pernambuco',PI:'Piauí',PR:'Paraná',RJ:'Rio de Janeiro',RN:'Rio Grande do Norte',RO:'Rondônia',RR:'Roraima',RS:'Rio Grande do Sul',SC:'Santa Catarina',SE:'Sergipe',SP:'São Paulo',TO:'Tocantins'};
  const hrefDe=(pg,extra)=>PATHMODE?BASE+(PATHS[pg]?PATHS[pg]+'/':'')+(extra?extra+'/':''):'#'+pg;
  function rotaDePath(p){ let rel=p.startsWith(BASE)?p.slice(BASE.length):null; if(rel===null) return null; const seg=rel.split('/').filter(Boolean); if(!seg.length) return {page:'inicio'}; if(seg[0]==='produtos'&&seg.length===2) return {page:'produtos',produto:seg[1]}; if((seg[0]==='manuais'||seg[0]==='documentos')&&seg.length===2) return {page:'documento',doc:seg[1],base:seg[0]}; if(seg[0]==='representantes'&&seg.length===2) return {page:'representantes',uf:seg[1]}; if(seg.length===1&&seg[0]==='politica-privacidade-alumbra') return {page:'privacidade',lang:'pt'}; if(seg.length===1&&seg[0]==='politica-privacidad-alumbra') return {page:'privacidade',lang:'es'}; if(seg.length===1&&seg[0]==='policy-privacy-alumbra') return {page:'privacidade',lang:'en'}; if(seg.length===1&&PGPATH[seg[0]]) return {page:PGPATH[seg[0]]}; return null; }
  const PRIVPATH={pt:'politica-privacidade-alumbra',es:'politica-privacidad-alumbra',en:'policy-privacy-alumbra'};
  function rotaAtual(){ if(!PATHMODE){ const hh=(location.hash||'#inicio').slice(1); return {page:PAGES[hh]?hh:'inicio'}; } const r=rotaDePath(location.pathname)||{page:'inicio'}; const gh=(location.hash||'').slice(1); if(r.page==='inicio'&&PAGES[gh]&&gh!=='inicio') return {page:gh,legado:true}; return r; }
  function navegar(p){ history.pushState({},'',p); route(); }
  function irPara(pg){ if(PATHMODE){ const u=hrefDe(pg); if(location.pathname===u) route(); else navegar(u); } else if(location.hash==='#'+pg) route(); else location.hash='#'+pg; }
  window.__rotaAtual=rotaAtual; window.__irPara=irPara; window.__ehPagina=p=>rotaAtual().page===p;

  const hrefProd = p => PATHMODE ? BASE+'produtos/'+slugify(p.name.replace(/&amp;/g,'&'))+'/' : '#produtos';
  const tcls = p => (p.id==='lampada'||p.id==='controlador')?' eco':(p.id==='vivax'?' bleed':'');
  const seloTile=(p,ctx)=>{ const sg=p.warranty&&showSeal(p,ctx), bd=badgesHTML(p,ctx); return (sg||bd)?`<span class="tile-selo">${sg?seloSVG(p.warranty,34,p.warrantyEle,corSelo(p),eleTxt(p)):''}${bd}</span>`:''; }; const tile = (p,ctx) => `<a class="tile" href="${hrefProd(p)}" data-open="${p.id}" style="--lc:${p.lc};--lcd:${p.lcd}"><span class="tile-media${tcls(p)}"><img src="${mediaSrc(p.img||p.id)}" alt="${p.alt}" loading="lazy" decoding="async">${seloTile(p,ctx)}</span><span class="tile-name">${p.name}</span><span class="tile-cat">${p.cat}</span></a>`;

  /* ---------- Categorias com página própria, título único (um <h1> por endereço) ---------- */
  const CATSLUG={'Quadros':'quadros-de-distribuicao'}, CATNOME={'Quadros':'Quadros de distribuição'};
  const slugCat=c=>CATSLUG[c]||slugify(c), nomeCat=c=>CATNOME[c]||c;
  const catPorSlug=s=>CATS.find(c=>slugCat(c)===s);
  const semTags=s=>String(s||'').replace(/<[^>]+>/g,'').replace(/&amp;/g,'&').replace(/&quot;/g,'"').replace(/&#39;/g,"'").replace(/&lt;/g,'<').replace(/&gt;/g,'>');
  const produtosDaCat=c=>P.filter(p=>p.cat===c&&slugify(semTags(p.name))!==slugCat(c));
  function descCat(c){ const g=P.concat(GROUPS).find(p=>p.options&&slugify(semTags(p.name))===slugCat(c)); if(g) return semTags(g.d); return nomeCat(c)+' da Alumbra: '+produtosDaCat(c).map(p=>semTags(p.name)).join(', ')+'. Veja cada linha, os catálogos em PDF e encontre o representante da sua cidade.'; }
  function trocaTag(el,tag){ if(!el||el.tagName===tag) return; const n=document.createElement(tag); Array.from(el.attributes).forEach(a=>n.setAttribute(a.name,a.value)); while(el.firstChild) n.append(el.firstChild); el.replaceWith(n); }
  const secaoVisivel=()=>{ const s=$$('[data-page]').find(x=>!x.hidden); return s?s.dataset.page:''; };
  function titulos(ro){
    const T=(CFG&&CFG.texts)||{}, base=el=>T[el.dataset.t]||el.dataset.t0||el.dataset.padrao||el.textContent;
    const hp=document.querySelector('[data-page="produtos"] [data-h1]'), cat=ro.page==='produtos'&&ro.produto?catPorSlug(ro.produto):null;
    if(hp) hp.textContent=cat?nomeCat(cat):base(hp);
    const cs=$('#catSub'); if(cs) cs.hidden=!!cat;
    const dc=$('#catDesc'); if(dc){ dc.hidden=!cat; dc.textContent=cat?descCat(cat):''; }
    const hr=document.querySelector('[data-page="representantes"] [data-h1]'), uf=ro.page==='representantes'&&ro.uf?ro.uf.toUpperCase():'';
    if(hr) hr.textContent=uf&&UFNOME[uf]?'Representantes Alumbra em '+UFNOME[uf]+' ('+uf+')':base(hr);
    const rr=$('#repResumo'); if(rr) rr.hidden=!rr.firstElementChild||(rr.dataset.uf||'')!==uf;
    const vis=secaoVisivel(); $$('[data-page]').forEach(s=>{ const h=s.querySelector('[data-h1]'); trocaTag(h,s.dataset.page===vis?'H1':'H2'); });
  }

  /* ---------- Lista de catálogos por produto ---------- */
  const urlSegura = u => /^(https?:\/\/|\/)/i.test(String(u||'')) ? escH(u) : '#';
  const ePdf = u => /\.pdf(\?|#|$)/i.test(String(u||''));
  const docsLista = () => (CFG.documents||[]);
  const geralUrl = () => { const g=docsLista().find(d=>d.group==='geral'); return g?urlSegura(g.url):CAT26; };
  const docsDeLinha = id => docsLista().filter(d=>d.group==='produto'&&d.product===id);
  function renderDocs(){
    const docs=docsLista(), dl='<svg class="ico"><use href="#i-dl"/></svg>';
    const g=docs.find(d=>d.group==='geral'), feat=document.querySelector('.doc-feat.main');
    if(feat&&g){ feat.href=urlSegura(g.url); const h3=feat.querySelector('h3'); if(h3) h3.textContent=g.title; }
    $('#docList').innerHTML=docs.filter(d=>d.group==='produto'&&d.type!=='Manual').map(d=>{ const p=d.product?byId[d.product]:null; if(p&&p.hidden) return '';
      const thumb=p?`<div class="dthumb tile-media${tcls(p)}"><img src="${mediaSrc(p.img||p.id)}" alt="${p.alt}"></div>`:'<div class="dthumb tile-media"></div>';
      return `<li>${thumb}<div class="dn">${p?p.name:escH(d.title)}<small>${p?p.cat:'PDF'}</small></div><span class="tag" style="color:var(--ink2);font-size:.88rem">${escH(d.type)}</span><a class="dl" href="${urlSegura(d.url)}" target="_blank" rel="noopener noreferrer">${dl}Baixar PDF</a></li>`; }).join('');
    $('#manList').innerHTML=docs.filter(d=>d.type==='Manual').map(d=>`<li><div class="dn">${PATHMODE?`<a href="${BASE}manuais/${slugify(d.title)}/">${escH(d.title)}</a>`:escH(d.title)}<small>${ePdf(d.url)?'Manual em PDF':'Manual de instalação e uso'}</small></div><a class="dl" href="${urlSegura(d.url)}" target="_blank" rel="noopener noreferrer">${dl}${ePdf(d.url)?'Baixar PDF':'Abrir manual'}</a></li>`).join('');
    const inst=$('#instList'); if(inst) inst.innerHTML=docs.filter(d=>d.group==='institucional').map(d=>`<li><div class="dn">${escH(d.title)}<small>${ePdf(d.url)?'PDF':'Página oficial da Alumbra'}</small></div><a class="dl" href="${urlSegura(d.url)}" target="_blank" rel="noopener noreferrer">${ePdf(d.url)?dl+'Baixar':'Ler'}</a></li>`).join('');
  }
  renderDocs();

  /* ---------- Lista de manuais (do site oficial) ---------- */
  const MANUAIS=[['Variador de velocidade e luminosidade','variador-de-velocidade-e-luminosidade'],['Tomada USB 2A','tomada-usb-2a'],['Tomada USB-C','tomada-usb-c'],['Smart Plugue','smart-plugue'],['Interruptor Smart','interruptor-smart'],['Controle universal infravermelho Wi-Fi','controle-universal-infravermelho-wi-fi'],['EV Charger','ev-charger'],['Campainha eletrônica Duetto','campainha-eletrônica-duetto'],['RJ45 Cat5e','rj45-cat5e'],['RJ45 Cat6','rj45-cat6']];
  /* a lista de manuais vem de CFG.documents (renderDocs) */

  /* ---------- Carrossel (montado a partir de CFG.carousel) ---------- */
  const reduce = matchMedia('(prefers-reduced-motion: reduce)').matches;
  const car=$('#car'), stage=$('#carStage'), bar=$('.bar',car), pauseBtn=$('#carPause');
  let slides=[], segs=[], fills=[];
  const DUR = reduce ? 9000 : 7000;
  let ci=0, elapsed=0, last=null, userPaused=false, hover=false, hidden=document.hidden, onHome=true, swipeX=null;
  const esc=t=>String(t==null?'':t).replace(/[&<>"]/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]));
  const paused=()=>userPaused||hover||hidden||!onHome;
  function sync(){ car.dataset.paused=paused(); }
  function paint(){ fills.forEach((f,i)=>{ f.style.transform='scaleX('+(i<ci?1:(i===ci?Math.min(1,elapsed/DUR):0))+')'; }); }
  function ctaHTML(c){
    const cls='btn '+(c.style==='line'?'btn-line':'btn-primary');
    if(c.product) return `<button class="${cls}" data-open="${esc(c.product)}">${esc(c.label)}</button>`;
    return `<a class="${cls}" href="${esc(c.href)}"${c.external?' target="_blank" rel="noopener noreferrer"':''}${c.subject?` data-subject="${esc(c.subject)}"`:''}>${esc(c.label)}</a>`;
  }
  const seloSl = sl => { if(!sl.warranty) return ''; const pid=((sl.ctas||[]).find(c=>c.product)||{}).product, p=pid?byId[pid]:null, daLinha=p&&p.warranty; const sg=!daLinha||showSeal(p,'carousel'), bd=p?badgesHTML(p,'carousel'):''; if(!sg&&!bd) return ''; return '<span class="selo-slide">'+(sg?seloSVG(daLinha?p.warranty:sl.warranty,96,daLinha?p.warrantyEle:sl.warrantyEle,p?corSelo(p):'#00A03A',p?eleTxt(p):''):'')+bd+'</span>'; };
  function slideHTML(sl,i,total){
    const m=sl.media||{}, H='h2';
    const copy=`<div class="copy">${sl.tag?`<span class="tag">${esc(sl.tag)}</span>`:''}<${H}${i===0?' class="big"':''}>${esc(sl.title)}</${H}><p class="lead">${esc(sl.lead)}</p><div class="cta">${(sl.ctas||[]).map(ctaHTML).join('')}</div></div>`;
    const aria=`role="group" aria-roledescription="slide" aria-label="${i+1} de ${total}: ${esc(sl.label||sl.title)}" style="--accent:${esc(sl.accent||'#26804B')}"`;
    const img=`<img data-img="${esc(m.desktop)}"${m.mobile?` data-img-m="${esc(m.mobile)}"`:''} alt="${esc(m.alt)}">`;
    switch(sl.type){
      case 'cutout': return `<div class="slide sM" ${aria}><div class="bg"><img class="plates ${esc(m.fit||'wide')}" data-img="${esc(m.desktop)}" alt="${esc(m.alt)}"></div>${copy}${seloSl(sl)}</div>`;
      case 'banner': { const c0=(sl.ctas||[])[0]||{}; return `<div class="slide s2" ${aria}><div class="bg blur"><img data-img="${esc(m.desktop)}" alt=""></div><div class="bg fit">${img}</div><button class="hit" ${c0.product?`data-open="${esc(c0.product)}"`:''} aria-label="${esc(c0.label||sl.title)}"></button>${copy}${seloSl(sl)}</div>`; }
      case 'photo-dark': return `<div class="slide s4" ${aria}><div class="bg">${img}</div><div class="shade"></div>${copy}${seloSl(sl)}</div>`;
      default: return `<div class="slide s1" ${aria}><div class="bg">${img}</div><div class="shade"></div>${copy}${seloSl(sl)}</div>`;
    }
  }
  function show(n){
    n=(n+slides.length)%slides.length; elapsed=0;
    if(n!==ci){
      const prev=slides[ci]; prev.classList.remove('is-active'); prev.classList.add('is-leaving');
      setTimeout(()=>prev.classList.remove('is-leaving'),1350);
      ci=n; slides[ci].classList.remove('is-leaving'); slides[ci].classList.add('is-active');
    }
    segs.forEach((g,i)=>{ if(i===ci) g.setAttribute('aria-current','true'); else g.removeAttribute('aria-current'); g.classList.toggle('cur',i===ci); });
    { const cc=$('#carCount'); if(cc) cc.textContent=(ci+1)+' / '+slides.length; }
    slides.forEach((sl,i)=>sl.setAttribute('aria-hidden',i!==ci));
    paint();
  }
  function slideNoAr(x){ const a=x.start?Date.parse(x.start):null, b=x.end?Date.parse(x.end):null, n=Date.now(); return !(a!=null&&n<a)&&!(b!=null&&n>=b); }
  function renderCarousel(){ const list=(CFG.carousel||[]).filter(x=>x.active!==false&&slideNoAr(x)).sort((a,b)=>(a.order||0)-(b.order||0)); window.__carSig=list.map(x=>x.id).join();
    stage.innerHTML=list.map((x,i)=>slideHTML(x,i,list.length)).join('');
    $$('.seg',bar).forEach(x=>x.remove());
    list.forEach((x,i)=>{ const b=document.createElement('button'); b.className='seg'; b.setAttribute('aria-label','Ir para o slide '+(i+1)+': '+(x.label||x.title)); b.innerHTML='<i></i>'; b.addEventListener('click',()=>show(i)); bar.insertBefore(b,pauseBtn); });
    slides=$$('.slide',stage); segs=$$('.seg',bar); fills=segs.map(g=>g.querySelector('i'));
    const many=list.length>8; bar.classList.toggle('many',many); const cc=$('#carCount'); cc.hidden=!many;
    ci=0; elapsed=0; if(slides[0]) slides[0].classList.add('is-active');
    applyImages(stage); show(0);
  }
  function tick(t){
    if(last===null) last=t; const dt=Math.min(120,t-last); last=t;
    if(slides.length>1&&!paused()){ elapsed+=dt; if(elapsed>=DUR) show(ci+1); else paint(); }
    requestAnimationFrame(tick);
  }
  $('#carNext').onclick=()=>show(ci+1); $('#carPrev').onclick=()=>show(ci-1);
  pauseBtn.onclick=()=>{
    userPaused=!userPaused; sync();
    pauseBtn.setAttribute('aria-label',userPaused?'Retomar o carrossel':'Pausar o carrossel');
    $('#icoPause').innerHTML=userPaused?'<path d="M7 5l12 7-12 7z"/>':'<path d="M9 5v14M15 5v14"/>';
  };
  car.addEventListener('pointerenter',e=>{ if(e.pointerType==='mouse'){hover=true;sync();} });
  car.addEventListener('pointerleave',e=>{ if(e.pointerType==='mouse'){hover=false;sync();} });
  car.addEventListener('focusin',e=>{ if(e.target.matches(':focus-visible')){hover=true;sync();} });
  car.addEventListener('focusout',()=>{ hover=false; sync(); });
  document.addEventListener('visibilitychange',()=>{hidden=document.hidden;sync();});
  car.addEventListener('keydown',e=>{ if(e.key==='ArrowRight'){show(ci+1);} else if(e.key==='ArrowLeft'){show(ci-1);} });
  stage.addEventListener('pointerdown',e=>{swipeX=e.clientX;});
  stage.addEventListener('pointerup',e=>{ if(swipeX===null)return; const dx=e.clientX-swipeX; swipeX=null; if(Math.abs(dx)>60){ show(ci+(dx<0?1:-1)); } });
  window.__carHome=v=>{onHome=v;sync();};
  renderCarousel(); sync(); requestAnimationFrame(tick);

  /* ---------- API para o gerenciador de imagens e catálogos ---------- */
  window.ALUMBRA={
    get config(){ return CFG; },
    get products(){ return P.concat(GROUPS).map(p=>({id:p.id,name:p.name,cat:p.cat,tag:p.tag||'',d:p.d,group:!!p.options,img:p.img||p.id})); },
    setConfig(next){ CFG=next; if(typeof applyRep==='function') applyRep(); applyContacts(); applyProducts(); renderCarousel(); applyImages(document); if(typeof renderCatalog==='function') renderCatalog(); renderRail(); renderDocs(); renderSite(); renderAvisos(paginaAtual()); },   // troca toda a configuração
    setMedia(key,url){ CFG.media=CFG.media||{}; CFG.media[key]=url; applyImages(document); }, // aponta uma chave de mídia para um novo arquivo/URL
    refresh(){ if(typeof applyRep==='function') applyRep(); applyContacts(); applyProducts(); renderCarousel(); applyImages(document); if(typeof renderCatalog==='function') renderCatalog(); renderRail(); renderDocs(); renderSite(); renderAvisos(paginaAtual()); }
  };

  /* ---------- Perfis ---------- */
  const PERFIS = [
    {t:'Escolha pelo acabamento e pelo ambiente.',p:'Placas, tomadas e interruptores em várias linhas, do branco clássico ao acabamento escuro. Veja as opções e leve a referência para a sua loja.',
     cta:['Ver linhas residenciais','#produtos',{cat:CATS[0]}],
     links:[['Interruptores e tomadas','Placas em vários acabamentos','#produtos',{cat:CATS[0]}],['Automação residencial','Vivax, com app, voz e toque','#produtos',{cat:CATS[1]}],['Carregador para carro elétrico','EV Charger','#produtos',{cat:CATS[1]}]]},
    {t:'Especifique com catálogos e manuais à mão.',p:'Baixe o Catálogo Geral 2026, os catálogos de cada produto e os manuais. Para dúvidas de projeto, fale com o suporte técnico.',
     cta:['Ver catálogos e manuais','#documentos',{}],
     links:[['Catálogo Geral 2026','Todas as linhas, atualizado','https://www.alumbra.com.br/arquivos/catalogos/catalogo-geral.pdf',{ext:1}],['Manuais de produtos','Instruções de instalação e uso','#manuais',{}],[CFG.contacts.sac.label,CFG.contacts.sac.num,CFG.contacts.sac.href,{ext:1,tel:1}]]},
    {t:'Peça uma cotação para a obra.',p:'Construtoras e instaladoras têm um canal próprio de cotação. Conte o que você precisa e a equipe retorna.',
     cta:['Pedir cotação','#contato',{subject:'Cotações (Construtoras e instaladoras)'}],
     links:[['Disjuntores e proteção','Caixa moldada e DPS','#produtos',{cat:CATS[3]}],['Contatores e comando','Contatores de potência','#produtos',{cat:CATS[3]}],['Quadros de distribuição','Organização do circuito','#produtos',{cat:CATS[2]}]]},
    {t:'Fale com o representante da sua região.',p:'Escolha o estado e veja quem atende a sua loja. Para saldos e ofertas, visite também o Outlet.',
     cta:['Encontrar representante','#representantes',{}],
     links:[['Representantes por cidade','24 estados atendidos','#representantes',{}],['Outlet Alumbra','Site de ofertas','https://www.alumbraoutlet.com.br/',{ext:1}],['Fale com a Alumbra','Representantes e cotações','#contato',{subject:'Representantes'}]]}
  ];
  let tabIdx=0;
  function aAttrs(href,o){ let s=`href="${href}"`; if(o&&o.ext&&!o.tel) s+=' target="_blank" rel="noopener noreferrer"'; if(o&&o.cat) s+=` data-cat="${o.cat}"`; if(o&&o.subject) s+=` data-subject="${o.subject}"`; return s; }
  function renderTab(){
    const f=PERFIS[tabIdx], panel=$('#tabpanel');
    panel.setAttribute('aria-labelledby','tab-'+tabIdx);
    panel.innerHTML = `<div><h3>${f.t}</h3><p>${f.p}</p><a class="btn btn-primary" ${aAttrs(f.cta[1],f.cta[2])}>${f.cta[0]}</a></div>
      <ul class="quick">${f.links.map(l=>`<li><a ${aAttrs(l[2],l[3])}><span>${l[0]}<small>${l[1]}</small></span><svg class="ico"><use href="#i-chev"/></svg></a></li>`).join('')}</ul>`;
    $$('.tab').forEach((b,i)=>b.setAttribute('aria-selected', i===tabIdx));
  }
  $('.tabs').addEventListener('click',e=>{ const b=e.target.closest('.tab'); if(!b) return; tabIdx=+b.dataset.tab; renderTab(); });
  $('.tabs').addEventListener('keydown',e=>{
    if(e.key!=='ArrowRight'&&e.key!=='ArrowLeft') return;
    tabIdx=(tabIdx+(e.key==='ArrowRight'?1:-1)+4)%4; renderTab(); $('#tab-'+tabIdx).focus();
  });
  renderTab();

  /* ---------- Trilho de linhas ---------- */
  { const ds=$('#docSobre'); if(ds&&PATHMODE&&!ds.firstElementChild) ds.innerHTML=`<a href="${BASE}documentos/catalogo-geral/">Resumo do Catálogo Geral antes de baixar</a>`; }
  function renderRail(){ $('#rail').innerHTML = P.filter(p=>p.cat===CATS[0]||p.cat===CATS[1]).map(p=>tile(p,'home')).join(''); }
  renderRail();
  const rail=$('#rail');
  $('#railPrev').onclick=()=>rail.scrollBy({left:-rail.clientWidth*.8,behavior:reduce?'auto':'smooth'});
  $('#railNext').onclick=()=>rail.scrollBy({left:rail.clientWidth*.8,behavior:reduce?'auto':'smooth'});
  /* Barra de progresso fina no lugar da barra de rolagem do navegador (15/12/2026): mostra onde está, clica ou arrasta para ir */
  { const bar=document.createElement('div'); bar.className='rail-progresso'; bar.setAttribute('aria-hidden','true'); bar.innerHTML='<span></span>';
    rail.after(bar); const th=bar.firstChild, pv=$('#railPrev'), nx=$('#railNext'); let raf=0;
    const upd=()=>{ raf=0; const max=rail.scrollWidth-rail.clientWidth, r=Math.min(1,rail.clientWidth/Math.max(1,rail.scrollWidth));
      bar.classList.toggle('sem',max<=2); th.style.width=(r*100)+'%';
      th.style.transform=`translateX(${max>0?(rail.scrollLeft/max)*(1/r-1)*100:0}%)`;
      if(pv) pv.disabled=rail.scrollLeft<=2; if(nx) nx.disabled=rail.scrollLeft>=max-2; };
    const pede=()=>{ if(!raf) raf=requestAnimationFrame(upd); };
    rail.addEventListener('scroll',pede,{passive:true}); addEventListener('resize',pede);
    if(window.ResizeObserver) new ResizeObserver(pede).observe(rail);
    const irPara=(x,suave)=>{ const b=bar.getBoundingClientRect(), r=rail.clientWidth/rail.scrollWidth, tw=b.width*r;
      const f=Math.max(0,Math.min(1,(x-b.left-tw/2)/Math.max(1,b.width-tw)));
      rail.scrollTo({left:f*(rail.scrollWidth-rail.clientWidth),behavior:suave&&!reduce?'smooth':'instant'}); };
    let arr=false;
    bar.addEventListener('pointerdown',e=>{ arr=true; bar.classList.add('arrastando'); bar.setPointerCapture(e.pointerId); rail.style.scrollSnapType='none'; irPara(e.clientX,e.target!==th); });
    bar.addEventListener('pointermove',e=>{ if(arr) irPara(e.clientX,false); });
    const solta=()=>{ if(!arr) return; arr=false; bar.classList.remove('arrastando'); rail.style.scrollSnapType=''; };
    bar.addEventListener('pointerup',solta); bar.addEventListener('pointercancel',solta);
    upd(); setTimeout(upd,600); }

  /* Entrada suave dos blocos ao rolar (15/12/2026): só o que ainda está fora da tela; sem animação para quem pediu menos movimento */
  if(!reduce && 'IntersectionObserver' in window){
    const io=new IntersectionObserver(es=>es.forEach(e=>{ const el=e.target;
      if(e.isIntersecting){ if(el.classList.contains('rv')) el.classList.add('rv-in'); io.unobserve(el); }
      else if(!el.classList.contains('rv')) el.classList.add('rv'); }),{rootMargin:'0px 0px -8% 0px',threshold:.08});
    document.querySelectorAll('section.sec > .wrap > *, .eco-band > *, .br > *, .lanc-card').forEach((el,i)=>{
      if(el.classList.contains('lanc-card')) el.style.setProperty('--rv-atraso',(Array.prototype.indexOf.call(el.parentNode.children,el)*70)+'ms');
      io.observe(el); });
  }

  /* ---------- Catálogo ---------- */
  const state={cat:'Todos',q:'',subject:null};
  function renderChips(){
    $('#chips').innerHTML=['Todos',...CATS].map(c=>`<button class="chip" aria-pressed="${state.cat===c}" data-chip="${c}">${c}</button>`).join('');
  }
  function renderCatalog(){
    if(state.cat!=='Todos'&&CATS.indexOf(state.cat)<0) state.cat='Todos';
    renderChips();
    const q=state.q.trim(); const list=(state.cat==='Todos'?P:produtosDaCat(state.cat)).filter(p=>!q||matchP(p,q));
    $('#catGrid').innerHTML = list.length ? list.map(p=>tile(p,'grid')).join('') : `<p class="empty">Nenhum produto encontrado. Tente outro nome ou escolha “Todos”.</p>`;
    $('#catCount').textContent = list.length + (list.length===1?' produto':' produtos'); const cd=$('#catDocs'); if(cd){ const ds=q?docsBusca(q).slice(0,6):[]; cd.hidden=!ds.length; cd.innerHTML=ds.length?`<h3>Também em catálogos e manuais</h3><ul>${ds.map(d=>{ const p=d.product?byId[d.product]:null; return `<li><a href="${urlSegura(d.url)}" target="_blank" rel="noopener noreferrer"><svg class="ico"><use href="#i-dl"/></svg><span>${escH(d.title)}<small>${escH(d.type)}${p?' · '+p.name:''}</small></span></a></li>`; }).join('')}</ul>`:''; } }
  $('#chips').addEventListener('click',e=>{ const b=e.target.closest('[data-chip]'); if(!b) return; state.cat=b.dataset.chip; renderCatalog(); if(PATHMODE){ history.replaceState({},'',state.cat==='Todos'?hrefDe('produtos'):BASE+'produtos/'+slugCat(state.cat)+'/'); const ro=rotaAtual(); titulos(ro); cabeca(ro); } });
  $('#catQ').addEventListener('input',e=>{ state.q=e.target.value; renderCatalog(); });

  /* ---------- Gaveta de produto ---------- */
  const drawer=$('#drawer');
  let lastPointer=false;
  addEventListener('pointerdown',()=>{lastPointer=true;},true); addEventListener('keydown',()=>{lastPointer=false;},true);
  drawer.addEventListener('close',()=>{ const a=document.activeElement; if(lastPointer&&a&&a.classList&&a.classList.contains('tile')) a.blur(); });
  let abertoId=null; function openProduct(id,de,sem,pagina){ const p=byId[id]; if(!p||p.hidden) return; abertoId=id; const alvo=$(pagina?'#produtoBody':'#drawerBody'); $(pagina?'#drawerBody':'#produtoBody').innerHTML=''; const origem=(de&&byId[de]&&byId[de].options&&byId[de].options.indexOf(id)>=0)?de:null;
    alvo.style.setProperty('--lc',p.lc); alvo.style.setProperty('--lcd',p.lcd);
    const optsHTML = p.options ? `<div class="opts-d"><h3>Opções da linha</h3>${p.options.filter(oid=>byId[oid]&&!byId[oid].hidden).map(oid=>{ const o=byId[oid]; return `<button class="opt-row" data-open="${oid}"><span class="th"><img src="${mediaSrc(oid)}" alt=""></span><span class="nm">${o.name}<small>${o.tag||o.cat}</small></span><svg class="ico"><use href="#i-chev"/></svg></button>`; }).join('')}</div>` : '';
    const pai = origem||p.parent; const back = pai&&byId[pai] ? `<button class="back-d" data-open="${pai}">‹ ${byId[pai].name}</button>` : '';
    const acts = p.options
      ? `<a class="btn btn-primary" href="#contato" data-subject="Cotações (Construtoras e instaladoras)" data-close-link>Pedir cotação para a obra</a>
         <a class="btn btn-line" href="#representantes" data-close-link>Encontrar representante</a>`
      : `<a class="btn btn-primary" href="#representantes" data-close-link>Encontrar representante</a>
         <a class="btn btn-line" href="#contato" data-subject="Especificações do produto / Onde comprar" data-close-link>Pedir especificações</a>`;
    const own = p.options ? [p].concat(p.options.filter(oid=>byId[oid]&&!byId[oid].hidden).map(oid=>byId[oid])) : [p];
    const dlIc='<span class="ic"><svg class="ico"><use href="#i-dl"/></svg></span>';
    const docs = own.flatMap(o=>docsDeLinha(o.id).map(d=>`<a href="${urlSegura(d.url)}" target="_blank" rel="noopener noreferrer">${dlIc}<span>${escH(d.type)} de ${o.name}<small>${ePdf(d.url)?'PDF':'Página'}</small></span></a>`)).join('');
    alvo.innerHTML = `<div class="drawer-top">${pagina?`<nav class="migalhas" aria-label="Você está em"><a href="#produtos">Produtos</a> › <span>${p.cat}</span></nav>`:`<span class="tile-cat">${p.cat}</span><button class="icon-btn" data-close aria-label="Fechar"><svg class="ico"><use href="#i-x"/></svg></button>`}</div>
      ${back}
      <div class="d-media"><div id="dGal"></div>${(()=>{ const sg=p.warranty&&showSeal(p,'detail'), bd=badgesHTML(p,'detail'); return (sg||bd)?`<div class="d-selo" id="dSelo">${sg?seloSVG(p.warranty,92,p.warrantyEle,corSelo(p),eleTxt(p)):''}${bd}</div>`:''; })()}</div>
      <${pagina?'h1 data-h1':'h2'} id="drawerTitle">${p.name}</${pagina?'h1':'h2'}>
      ${p.warranty?`<div class="gar-faixa" id="dGarantia"><div><b>Garantia de ${descreverGarantia(p.warranty).texto}</b><small>${p.warrantyNote?p.warrantyNote+' ':'Prazo de garantia desta linha. '}${p.warrantyEle?'*Itens eletrônicos: garantia de '+descreverGarantia(p.warrantyEle).texto+'. ':''}Para saber as condições, fale com o SAC.</small></div><a href="#contato" data-subject="Garantia dos produtos" data-close-link>Falar com o SAC</a></div>`:''}
      <p class="d">${p.d}</p> ${optsHTML} ${specsHTML(p)} <div class="acts">${acts}</div>
      <div class="docs-d"><h3>Documentos</h3>
        <a href="${geralUrl()}" target="_blank" rel="noopener noreferrer">${dlIc}<span>Catálogo Geral 2026<small>Todas as linhas, atualizado para 2026</small></span></a>
        ${docs}
        <a href="#manuais" data-close-link>${dlIc}<span>Manuais de instalação e uso<small>Ver todos os manuais</small></span></a>
      </div>`;
    if(galAtual){ galAtual.destruir(); galAtual=null; }
    const gc=galleryOf(p);
    galAtual=GaleriaLib.montarGaleria({autoplay:gc.autoplay!==false,intervalo_s:gc.interval||5,itens:gc.items.map(i=>({url:mediaSrc(i.media),alt:i.alt||MEDIA_ALT[i.media]||p.alt,legenda:i.caption,transicao:i.transition,apresentacao:i.fit,duracao_s:i.duration}))},{rotulo:'Imagens de '+p.name});
    $('#dGal').appendChild(galAtual.el);
    if(pagina) return;
    $('#drawer').scrollTop=0;
    if(!drawer.open) drawer.showModal();
  }

  /* ---------- Anos de história (desde 1963) ---------- */
  $$('[data-anos]').forEach(e=>{ e.textContent=Math.max(0,new Date().getFullYear()-1963); });

  /* ---------- Representantes (consulta sob demanda) ----------
     A base de representantes NÃO vem inteira para o navegador: a lista de cidades chega primeiro (sem contatos) e os contatos
     só quando a pessoa escolhe a cidade, em páginas. Fonte: a API do gerenciador (CFG.representantes.endpoint ou data-rep-api no <html>);
     sem gerenciador (cópia de teste), arquivos por estado em dados/representantes/. */
  const SEGL = {'Mat.Eletrico':'Material elétrico','Construção Civil':'Construção civil'};
  const reduceMo = matchMedia('(prefers-reduced-motion: reduce)').matches;
  const norm = t => String(t).normalize('NFD').replace(/[̀-ͯ]/g,'').toLowerCase().replace(/\s+/g,' ').trim();
  const tc = t => String(t).toLowerCase().replace(/(^|[\s\-'’])(\p{L})/gu,(m,a,b)=>a+b.toUpperCase()).replace(/\s(De|Da|Do|Das|Dos|E)(?=\s)/g,(m,w)=>' '+w.toLowerCase());
  const REPAPI = () => (CFG.representantes&&CFG.representantes.endpoint) || document.documentElement.dataset.repApi || '';
  const REPDIR = () => absRel('dados/representantes/');
  const POR_PAGINA = 10;
  const repCache = new Map();
  function repJson(u){
    if(!repCache.has(u)) repCache.set(u, fetch(u,{headers:{Accept:'application/json'}}).then(r=>{ if(!r.ok) throw Object.assign(new Error('HTTP '+r.status),{status:r.status}); return r.json(); }).catch(e=>{ repCache.delete(u); throw e; }));
    return repCache.get(u);
  }
  const repIndice = () => repJson(REPAPI() || REPDIR()+'indice.json');
  async function repBusca(uf,seg,key,bairro,pagina){
    const api=REPAPI();
    if(api){ const q=new URLSearchParams({uf,seg,cidade:key,pagina}); if(bairro) q.set('bairro',bairro); return repJson(api+(api.includes('?')?'&':'?')+q); }
    const d=await repJson(REPDIR()+uf.toLowerCase()+'.json'), cidades=(d.index&&d.index[seg])||{};
    let bairros={}, ids=[];
    Object.keys(cidades).filter(raw=>norm(raw)===key).forEach(raw=>{ const v=cidades[raw]; if(Array.isArray(v)) ids.push(...v); else Object.keys(v).forEach(b=>{ (bairros[b]=bairros[b]||[]).push(...v[b]); }); });
    const nomes=Object.keys(bairros).sort((a,b)=>a.localeCompare(b,'pt'));
    if(nomes.length) ids=bairro?(bairros[bairro]||[]):[];
    ids=[...new Set(ids)].filter(i=>d.reps[i]);
    const paginas=Math.max(1,Math.ceil(ids.length/POR_PAGINA)), p=Math.min(Math.max(1,pagina),paginas);
    return {bairros:nomes,total:ids.length,pagina:p,paginas,itens:ids.slice((p-1)*POR_PAGINA,p*POR_PAGINA).map(i=>d.reps[i])};
  }
  let UFS=[], CI={}, ALL=[], repPronto=false, repCarregando=null;
  function repCarregar(){
    if(repPronto) return Promise.resolve();
    if(repCarregando) return repCarregando;
    return repCarregando=repIndice().then(j=>{
      const cid=j.cidades||{}; UFS=Object.keys(cid).sort(); CI={}; ALL=[];
      UFS.forEach(uf=>{ CI[uf]={}; Object.keys(cid[uf]).forEach(seg=>{
        const m=new Map();
        cid[uf][seg].forEach(raw=>{ const k=norm(raw); if(!m.has(k)) m.set(k,{key:k,name:tc(raw.trim())}); if(/[^\x00-\x7F]/.test(raw)) m.get(k).name=tc(raw.trim()); });
        const arr=[...m.values()].sort((a,b)=>a.key.localeCompare(b.key,'pt')); CI[uf][seg]=arr; arr.forEach(c=>ALL.push({uf,seg,key:c.key,name:c.name}));
      }); });
      repPronto=true; repCarregando=null; repRender();
    }).catch(()=>{ repCarregando=null; repAviso('Não foi possível carregar a lista de representantes agora. Fale com o SAC.'); });
  }
  const R={uf:'',seg:'',city:'',bairro:'',pagina:1};
  const soon=el=>{ if(!el) return; const r=el.getBoundingClientRect(); if(r.top>innerHeight*.62||r.top<60) el.scrollIntoView({behavior:reduceMo?'auto':'smooth',block:'start'}); };
  function repAviso(msg){ const el=$('#repResults'); if(el) el.innerHTML=`<div class="step"><p class="sub">${escH(msg)}</p></div>`; }
  function phoneLinks(t){
    return (t||[]).map(([lab,val,dg,note])=>{
      const d=String(dg||'').replace(/\D/g,'');
      const wa=(lab==='Celular'&&d.length>=10)?` <a class="wa" href="https://wa.me/55${d}" target="_blank" rel="noopener noreferrer" aria-label="Chamar no WhatsApp ${escH(val)}">WhatsApp</a>`:'';
      const num=d?`<a href="tel:+55${d}">${escH(val)}</a>`:escH(val);
      return `<li><span class="lab">${escH(lab)}</span>${num}${note?` <em>${escH(String(note).toLowerCase())}</em>`:''}${wa}</li>`;
    }).join('');
  }
  function repCard(r,segLabel){
    return `<article class="rep-card"><header><h3>${escH(r.n)}</h3>${r.c?`<span class="code">Código ${escH(r.c)}</span>`:''}</header><span class="rep-badge">${escH(segLabel)}</span><ul class="rep-contacts">${phoneLinks(r.t)}${(r.es&&r.es.length?r.es:(r.e?[[r.e,'']]:[])).map(([m,n])=>`<li><span class="lab">E-mail</span><a href="mailto:${escH(m)}">${escH(m)}</a>${n?` <small>(${escH(n)})</small>`:''}</li>`).join('')}</ul></article>`;
  }
  function renderCityList(){
    if(!CI[R.uf]||!CI[R.uf][R.seg]) return;
    const q=norm($('#cityQ').value), list=CI[R.uf][R.seg].filter(c=>!q||c.key.includes(q));
    $('#cityList').innerHTML=list.length?list.map(c=>`<button class="chip" data-city="${escH(c.key)}" aria-pressed="${R.city===c.key}">${escH(c.name)}</button>`).join(''):'<p class="note">Nenhuma cidade encontrada com esse nome.</p>';
  }
  let repVez=0;
  async function repRender(){
    if(!repPronto) return;
    const vez=++repVez;
    $('#ufGrid').innerHTML=UFS.map(u=>`<button class="uf-btn" data-uf="${escH(u)}" aria-pressed="${R.uf===u}">${escH(u)}</button>`).join('');
    const segs=R.uf?Object.keys(CI[R.uf]):[];
    if(R.uf&&!R.seg&&segs.length===1) R.seg=segs[0];
    $('#stSeg').hidden=!(R.uf&&segs.length>1);
    if(!$('#stSeg').hidden) $('#segCards').innerHTML=segs.map(sg=>`<button class="seg-card" data-seg="${escH(sg)}" aria-pressed="${R.seg===sg}"><b>${escH(SEGL[sg]||sg)}</b><small>${CI[R.uf][sg].length} cidades atendidas</small></button>`).join('');
    const showCity=!!(R.uf&&R.seg); $('#stCity').hidden=!showCity; if(showCity) renderCityList();
    const cidade=showCity&&R.city?CI[R.uf][R.seg].find(c=>c.key===R.city):null;
    const migalhas=()=>{ const c=[]; if(R.uf) c.push(R.uf); if(R.seg&&segs.length>1) c.push(SEGL[R.seg]||R.seg); if(cidade) c.push(cidade.name); if(R.bairro) c.push(tc(R.bairro));
      $('#repCrumb').innerHTML=c.length?c.map(t=>`<span class="crumb">${escH(t)}</span>`).join('')+'<button class="link-btn crumb-clear" data-clear>Limpar escolha</button>':''; };
    migalhas();
    const res=$('#repResults');
    if(!cidade){ $('#stBairro').hidden=true; res.innerHTML=''; return; }
    let r;
    try{ r=await repBusca(R.uf,R.seg,R.city,R.bairro,R.pagina); }
    catch(e){ if(vez===repVez) repAviso(e.status===429?'Muitas consultas em pouco tempo. Aguarde um instante e tente de novo.':'Não foi possível consultar agora. Tente de novo ou fale com o SAC.'); return; }
    if(vez!==repVez) return;
    $('#stBairro').hidden=!r.bairros.length;
    if(r.bairros.length) $('#bairroList').innerHTML=r.bairros.map(b=>`<button class="chip" data-bairro="${escH(b)}" aria-pressed="${R.bairro===b}">${escH(tc(b))}</button>`).join('');
    res.innerHTML='';
    if(r.bairros.length&&!R.bairro){ soon($('#stBairro')); return; }
    const sl=SEGL[R.seg]||R.seg, where=escH(cidade.name+' · '+R.uf+(R.bairro?' · '+tc(R.bairro):''));
    const nav=r.paginas>1?`<nav class="rep-pag" aria-label="Páginas de resultados"><button type="button" class="chip" data-pag="${r.pagina-1}" ${r.pagina<=1?'disabled':''}>Anterior</button><span>Página ${r.pagina} de ${r.paginas}</span><button type="button" class="chip" data-pag="${r.pagina+1}" ${r.pagina>=r.paginas?'disabled':''}>Próxima</button></nav>`:'';
    const sac=CFG.contacts.sac, wa=CFG.contacts.wa;
    res.innerHTML=r.itens.length
      ? `<div class="step"><h2 class="h3">${r.total>1?'Representantes':'Representante'} em ${where}</h2><div class="rep-cards">${r.itens.map(i=>repCard(i,sl)).join('')}</div>${nav}</div>`
      : `<div class="step"><h2 class="h3">Ainda sem representante em ${where}</h2><p class="sub">Fale com a equipe da Alumbra pelo <a href="${escH(sac.href)}">SAC ${escH(sac.num)}</a>, pelo <a href="${escH(wa.href)}" target="_blank" rel="noopener noreferrer">WhatsApp ${escH(wa.num)}</a> ou pelo <a href="#contato" data-subject="Representantes">formulário de contato</a>.</p></div>`;
    soon(res.firstElementChild);
  }
  function applyRep(){ const api=REPAPI(); if(applyRep.api===api) return; applyRep.api=api; repCache.clear(); repPronto=false; repCarregando=null; R.uf=R.seg=R.city=R.bairro=''; R.pagina=1; if(window.__ehPagina&&window.__ehPagina('representantes')) repCarregar(); }
  applyRep.api=REPAPI();
  function pickCity(e){ R.uf=e.uf; R.seg=e.seg; R.city=e.key; R.bairro=''; R.pagina=1; $('#cityQ').value=''; repRender(); }
  function bindSearch(input,ul){
    let items=[], sel=-1;
    const close=()=>{ ul.hidden=true; input.setAttribute('aria-expanded','false'); sel=-1; };
    const mark=()=>{ $$('button',ul).forEach((b,i)=>b.setAttribute('aria-selected',i===sel)); };
    input.addEventListener('input',()=>{
      const q=norm(input.value); if(q.length<2){ close(); return; }
      if(!repPronto){ repCarregar().then(()=>{ if(repPronto) input.dispatchEvent(new Event('input')); }); return; }
      const a=[],b=[]; for(const e of ALL){ const i=e.key.indexOf(q); if(i===0) a.push(e); else if(i>0) b.push(e); if(a.length>=8) break; }
      items=[...a,...b].slice(0,8); sel=-1;
      ul.innerHTML=items.length?items.map((e,i)=>`<li role="option"><button type="button" data-i="${i}" aria-selected="false"><b>${escH(e.name)}</b><span>${escH(e.uf)} · ${escH(SEGL[e.seg]||e.seg)}</span></button></li>`).join(''):'<li class="none">Nenhuma cidade encontrada. Tente outro nome.</li>';
      ul.hidden=false; input.setAttribute('aria-expanded','true');
    });
    input.addEventListener('keydown',e=>{
      if(e.key==='ArrowDown'||e.key==='ArrowUp'){ if(!items.length) return; e.preventDefault(); sel=(sel+(e.key==='ArrowDown'?1:-1)+items.length)%items.length; mark(); }
      else if(e.key==='Enter'){ e.preventDefault(); const it=items[sel>=0?sel:0]; if(it&&!ul.hidden){ close(); input.value=''; pickCity(it); } }
      else if(e.key==='Escape'){ close(); }
    });
    ul.addEventListener('click',e=>{ const bt=e.target.closest('button[data-i]'); if(bt){ const it=items[+bt.dataset.i]; close(); input.value=''; pickCity(it); } });
    document.addEventListener('click',e=>{ if(!e.target.closest('.rs-wrap')) close(); });
  }
  bindSearch($('#repQ'),$('#repSug'));
  $('#cityQ').addEventListener('input',renderCityList);
  $('#ufGrid').addEventListener('click',e=>{ const b=e.target.closest('[data-uf]'); if(!b) return; R.uf=b.dataset.uf; R.seg=''; R.city=''; R.bairro=''; R.pagina=1; repRender(); setTimeout(()=>soon($('#stSeg').hidden?$('#stCity'):$('#stSeg')),60); });
  $('#segCards').addEventListener('click',e=>{ const b=e.target.closest('[data-seg]'); if(!b) return; R.seg=b.dataset.seg; R.city=''; R.bairro=''; R.pagina=1; repRender(); setTimeout(()=>soon($('#stCity')),60); });
  $('#cityList').addEventListener('click',e=>{ const b=e.target.closest('[data-city]'); if(!b) return; R.city=b.dataset.city; R.bairro=''; R.pagina=1; repRender(); });
  $('#bairroList').addEventListener('click',e=>{ const b=e.target.closest('[data-bairro]'); if(!b) return; R.bairro=b.dataset.bairro; R.pagina=1; repRender(); });
  $('#repResults').addEventListener('click',e=>{ const b=e.target.closest('[data-pag]'); if(!b||b.disabled) return; R.pagina=+b.dataset.pag; repRender(); });
  $('#repCrumb').addEventListener('click',e=>{ if(e.target.closest('[data-clear]')){ R.uf=R.seg=R.city=R.bairro=''; R.pagina=1; $('#cityQ').value=''; repRender(); window.scrollTo({top:0,behavior:reduceMo?'auto':'smooth'}); } });

  /* ---------- Contato ---------- */
  const form=$('#form');
  const TS={chave:'',id:null,token:'',espera:null};
  function prepararVerificacao(){
    const f=siteCfg().formulario||{}; if(!f.turnstile||!f.endpoint||TS.chave===f.turnstile) return; TS.chave=f.turnstile;
    const caixa=document.createElement('div'); caixa.className='ts-box'; form.querySelector('button[type=submit]').parentElement.before(caixa);
    window.__tsPronto=()=>{ TS.id=window.turnstile.render(caixa,{sitekey:TS.chave,appearance:'interaction-only',language:'pt-br',callback:t=>{ TS.token=t; if(TS.espera) TS.espera(t); },'expired-callback':()=>{ TS.token=''; },'error-callback':()=>{ TS.token=''; if(TS.espera) TS.espera(''); }}); };
    const s=document.createElement('script'); s.src='https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit&onload=__tsPronto'; s.async=true; document.head.append(s);
  }
  const tokenVerificacao=()=>TS.token?Promise.resolve(TS.token):new Promise(ok=>{ const t=setTimeout(()=>{ TS.espera=null; ok(''); },15000); TS.espera=v=>{ clearTimeout(t); TS.espera=null; ok(v); }; });
  form.addEventListener('focusin',prepararVerificacao);
  form.addEventListener('submit',async e=>{
    e.preventDefault();
    if(!form.checkValidity()){ $('#formErr').textContent='Preencha os campos obrigatórios e aceite a política de privacidade.'; form.reportValidity(); return; }
    const ep=(siteCfg().formulario||{}).endpoint||'/contato/enviar';   /* sem gerenciador: grava na base de leads do próprio site (site_contatos) */
    if(!ep){ $('#formErr').textContent='O envio de mensagens ainda não está configurado neste site. Fale conosco pelo SAC ou pelo WhatsApp.'; return; }
    const btn=form.querySelector('button[type=submit]'); btn.disabled=true; $('#formErr').textContent='';
    const fd=new FormData(); fd.append('nome',form.nome.value); fd.append('telefone',form.tel.value); fd.append('email',form.email.value); fd.append('cidade',form.cidade.value);
    const op=form.objetivo.selectedOptions[0]; fd.append('assunto_id',op&&op.dataset.id?op.dataset.id:''); fd.append('mensagem',form.msg.value); fd.append('lgpd',form.lgpd.checked?'1':''); fd.append('assunto',op&&op.value?op.textContent.trim():''); fd.append('perfil',form.perfil?form.perfil.value:''); fd.append('pagina',location.pathname); fd.append('website',form.website?form.website.value:'');
    try{
      prepararVerificacao(); if(TS.chave) fd.append('cf-turnstile-response',await tokenVerificacao());
      const r=await fetch(ep,{method:'POST',body:fd});
      if(r.ok){ form.hidden=true; $('#sucesso').hidden=false; $('#sucesso h2').focus?.(); }
      else { let msg='Não foi possível enviar agora. Tente de novo em instantes ou fale pelo SAC.'; try{ const j=await r.json(); if(j.itens&&j.itens.length) msg=j.itens.join(' '); else if(j.mensagem) msg=j.mensagem; }catch(_){} $('#formErr').textContent=msg; }
    }catch(_){ $('#formErr').textContent='Sem conexão com o servidor de mensagens. Tente de novo ou fale pelo SAC.'; }
    finally{ btn.disabled=false; if(TS.id!==null&&window.turnstile){ TS.token=''; window.turnstile.reset(TS.id); } }
  });
  $('#novoContato').onclick=()=>{ form.reset(); form.hidden=false; $('#sucesso').hidden=true; };

  /* ---------- Trabalhe conosco (janela lateral) ---------- */
  $('#copyMail').addEventListener('click',async()=>{
    const t=$('#jobEmail').textContent; let ok=false;
    try{ await navigator.clipboard.writeText(t); ok=true; }catch(_){ const r=document.createRange(); r.selectNodeContents($('#jobEmail')); const sel=getSelection(); sel.removeAllRanges(); sel.addRange(r); try{ ok=document.execCommand('copy'); }catch(__){} }
    $('#copyOk').textContent=ok?'E-mail copiado.':'Selecione o e-mail e copie com Ctrl+C.';
  });

  $('#copyMail2').addEventListener('click',async()=>{ const t=$('#jobEmail2').textContent; let ok=false; try{ await navigator.clipboard.writeText(t); ok=true; }catch(_){ const r=document.createRange(); r.selectNodeContents($('#jobEmail2')); const sel=getSelection(); sel.removeAllRanges(); sel.addRange(r); try{ ok=document.execCommand('copy'); }catch(__){} } $('#copyOk2').textContent=ok?'E-mail copiado.':'Selecione o e-mail e copie com Ctrl+C.'; });
  /* ---------- Avisos (lembretes) vindos do gerenciador ---------- */
  const AvisoLib = (function(){
// Cartão de aviso (lembrete). A mesma peça é usada no site e na prévia do gerenciador.
// Recebe os dados no formato da configuração publicada: { id, style, title, text, linkLabel, linkHref, duration, closable }.
// Sem dependências. O tempo na tela pausa quando a pessoa passa o mouse ou foca no aviso (acessibilidade).
const NS = 'http://www.w3.org/2000/svg';

const ESTILOS = { info: 'Informativo', alerta: 'Atenção', sucesso: 'Positivo' };

function cria(tag, classe, attrs = {}) {
  const e = document.createElement(tag);
  if (classe) e.className = classe;
  for (const [k, v] of Object.entries(attrs)) e.setAttribute(k, v);
  return e;
}

function icone(estilo) {
  const s = document.createElementNS(NS, 'svg');
  s.setAttribute('viewBox', '0 0 24 24'); s.setAttribute('width', '22'); s.setAttribute('height', '22'); s.setAttribute('aria-hidden', 'true'); s.setAttribute('class', 'aviso-ico');
  const traco = { fill: 'none', stroke: 'currentColor', 'stroke-width': '2', 'stroke-linecap': 'round', 'stroke-linejoin': 'round' };
  const add = (tag, attrs) => { const n = document.createElementNS(NS, tag); for (const [k, v] of Object.entries({ ...traco, ...attrs })) n.setAttribute(k, v); s.append(n); };
  if (estilo === 'alerta') { add('path', { d: 'M12 3l10 18H2L12 3z' }); add('path', { d: 'M12 10v5M12 18v.01' }); }
  else if (estilo === 'sucesso') { add('circle', { cx: '12', cy: '12', r: '9' }); add('path', { d: 'M8 12.5l3 3 5-6' }); }
  else { add('circle', { cx: '12', cy: '12', r: '9' }); add('path', { d: 'M12 11v6M12 7.5v.01' }); }
  return s;
}

/**
 * Monta o cartão. Devolve { el, iniciar(aoAcabar), destruir() }.
 * aoFechar: chamado quando a pessoa clica em fechar. iniciar(): começa a contagem do tempo na tela (se houver).
 */
function montarAviso(a, { aoFechar } = {}) {
  const estilo = ['info', 'alerta', 'sucesso'].includes(a.style) ? a.style : 'info';
  const el = cria('div', `aviso aviso-${estilo}`, { role: estilo === 'alerta' ? 'alert' : 'status' });
  if (a.id) el.dataset.id = a.id;
  el.append(icone(estilo));
  const corpo = cria('div', 'aviso-corpo');
  if (a.title) { const t = cria('strong', 'aviso-t'); t.textContent = a.title; corpo.append(t); }
  const p = cria('p', 'aviso-x'); p.textContent = a.text || ''; corpo.append(p);
  // só endereços seguros viram link (a API já valida, mas a configuração pode vir de outro lugar)
  if (a.linkLabel && a.linkHref && /^(https?:|mailto:|tel:|#|\/)/i.test(String(a.linkHref).trim())) {
    const l = cria('a', 'aviso-link'); l.textContent = a.linkLabel; l.href = a.linkHref;
    if (/^https?:/i.test(a.linkHref)) { l.target = '_blank'; l.rel = 'noopener noreferrer'; }
    corpo.append(l);
  }
  el.append(corpo);
  if (a.closable !== false) {
    const x = cria('button', 'aviso-fechar', { type: 'button', 'aria-label': 'Fechar aviso' });
    x.innerHTML = '<svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M6 6l12 12M18 6L6 18"/></svg>';
    x.addEventListener('click', () => { if (aoFechar) aoFechar(); });
    el.append(x);
  }
  let timer = null, restante = 0, comecou = 0, rodando = false, acabou = null;
  const rodar = () => { comecou = Date.now(); timer = setTimeout(() => { timer = null; rodando = false; if (acabou) acabou(); }, restante); el.classList.remove('pausado'); };
  const pausar = () => { if (!rodando || !timer) return; clearTimeout(timer); timer = null; restante -= Date.now() - comecou; el.classList.add('pausado'); };
  const retomar = () => { if (!rodando || timer) return; rodar(); };
  el.addEventListener('pointerenter', pausar); el.addEventListener('pointerleave', retomar);
  el.addEventListener('focusin', pausar); el.addEventListener('focusout', retomar);
  return {
    el,
    iniciar(aoAcabar) {
      const s = Number(a.duration);
      if (!s) return;
      const barra = cria('div', 'aviso-tempo'); barra.append(cria('i')); el.append(barra);
      el.style.setProperty('--dur', s + 's'); el.classList.add('com-tempo');
      restante = s * 1000; acabou = aoAcabar; rodando = true; rodar();
    },
    destruir() { clearTimeout(timer); timer = null; rodando = false; el.remove(); },
  };
}

    return { montarAviso: montarAviso };
  })();
  const avisosEl = document.createElement('div'); avisosEl.className = 'avisos'; avisosEl.id = 'avisos'; avisosEl.setAttribute('role', 'region'); avisosEl.setAttribute('aria-label', 'Avisos'); document.body.append(avisosEl);
  const avisoVivos = new Map(); let avisoVistos = new Set(), avisoPagina = null; const avisoFechadosMem = new Set();
  const paginaAtual = () => rotaAtual().page;
  const avisoChave = n => { let h = 0; const s = (n.text || '') + '|' + (n.title || ''); for (let k = 0; k < s.length; k++) h = (h * 31 + s.charCodeAt(k)) | 0; return 'alumbra-aviso:' + n.id + ':' + h; };
  const avisoFechado = n => { const k = avisoChave(n); try { if (sessionStorage.getItem(k) === '1') return true; } catch (e) {} return avisoFechadosMem.has(k); };
  const avisoLembrar = n => { const k = avisoChave(n); avisoFechadosMem.add(k); try { sessionStorage.setItem(k, '1'); } catch (e) {} };
  function avisoAplica(n, pagina, agora) {
    const ini = n.start ? Date.parse(n.start) : null, fim = n.end ? Date.parse(n.end) : null;
    if (ini != null && agora < ini) return false;
    if (fim != null && agora >= fim) return false;
    if (n.pages && n.pages.length && n.pages.indexOf(pagina) < 0) return false;
    return true;
  }
  function avisoRemover(id, imediato) {
    const v = avisoVivos.get(id); if (!v) return; avisoVivos.delete(id);
    if (imediato) { v.destruir(); return; }
    v.el.classList.add('saindo'); setTimeout(() => v.destruir(), 230);
  }
  /* pagina informada = a pessoa chegou a uma página (ou a configuração mudou): recomeça; sem pagina = só reavalia datas */
  function renderAvisos(pagina) {
    if (pagina !== undefined) { avisoPagina = pagina; avisoVistos = new Set(); Array.from(avisoVivos.keys()).forEach(id => avisoRemover(id, true)); }
    if (!avisoPagina) avisoPagina = paginaAtual();
    const agora = Date.now(), lista = (CFG.notices || []).filter(n => n && n.id && n.text);
    Array.from(avisoVivos.keys()).forEach(id => { const n = lista.find(x => x.id === id); if (!n || !avisoAplica(n, avisoPagina, agora)) avisoRemover(id); });
    lista.forEach(n => {
      if (avisoVivos.has(n.id) || avisoVistos.has(n.id) || !avisoAplica(n, avisoPagina, agora) || avisoFechado(n)) return;
      avisoVistos.add(n.id);
      const v = AvisoLib.montarAviso(n, { aoFechar() { avisoLembrar(n); avisoRemover(n.id); } });
      avisoVivos.set(n.id, v); avisosEl.append(v.el);
      if (n.duration) v.iniciar(() => avisoRemover(n.id));
    });
  }
  setInterval(() => renderAvisos(), 30000);


  /* ---------- Estrutura vinda do gerenciador: textos, menu, rodapé, redes, Outlet, títulos e formulário ---------- */
  const ICONES_REDES = {"instagram": "i-ig", "facebook": "i-fb", "youtube": "i-yt", "site": "i-globe", "linkedin": "i-in"};
  const linkOk = u => /^(https?:|mailto:|tel:|#|\/)/i.test(String(u||'').trim());
  const siteCfg = () => (CFG&&CFG.site)||{};
  function applyTexts(){
    const T=(CFG&&CFG.texts)||{};
    document.querySelectorAll('[data-t]').forEach(el=>{
      if(el.dataset.t0===undefined) el.dataset.t0=el.dataset.padrao||el.textContent;
      const o=el.dataset.t0, v=T[el.dataset.t];
      if(v){ const m=o.match(/^(\s*)[\s\S]*?(\s*)$/); el.textContent=m[1]+v+m[2]; } else if(el.textContent!==o) el.textContent=o;
    });
  }
  function itemHTML(it, rodape){
    const lab=escH(it.rotulo||''), d=String(it.destino||''), cel=(!rodape&&it.so_celular)?' mobile-only':'';
    let h='';
    switch(it.tipo){
      case 'pagina': h=`<a href="#${escH(d)}"${cel?` class="${cel.trim()}"`:''}>${lab}</a>`; break;
      case 'categoria': h=`<a href="#produtos" data-cat="${escH(d)}"${cel?` class="${cel.trim()}"`:''}>${lab}</a>`; break;
      case 'link': h=linkOk(d)?`<a href="${escH(d)}"${/^https?:/i.test(d)?' target="_blank" rel="noopener noreferrer"':''}${cel?` class="${cel.trim()}"`:''}>${lab}</a>`:''; break;
      case 'outlet': { const o=siteCfg().outlet||{}; h=o.url&&linkOk(o.url)?`<a href="${escH(o.url)}" target="_blank" rel="noopener noreferrer"${cel?` class="${cel.trim()}"`:''}>${escH(it.rotulo||o.rotulo||'Outlet')}</a>`:''; break; }
      case 'boletos': { const o=siteCfg().boletos||{}; h=o.url&&linkOk(o.url)?`<a href="${escH(o.url)}" target="_blank" rel="noopener noreferrer"${cel?` class="${cel.trim()}"`:''}>${escH(it.rotulo||o.rotulo||'Portal de boletos')}</a>`:''; break; }
      case 'contato': h=`<a data-c="${escH(d)}"${(!rodape&&d==='fone')?' data-c-fmt="num"':''} href="#"${cel?` class="${cel.trim()}"`:''}></a>`; break;
      case 'acao': { const at=d==='trabalhe'?'data-open-jobs':d==='golpes'?'data-open-alert':d==='busca'?'data-open-search':''; if(d==='trabalhe'){ h=rodape?`<a href="#trabalhe">${lab}</a>`:`<a class="ml${cel}" href="#trabalhe">${lab}</a>`; break; } if(!at) return ''; h=rodape?`<button class="link-btn" ${at}>${lab}</button>`:`<button class="ml${cel}" ${at}>${lab}</button>`; break; }
    }
    return h;
  }
  /* Menu "Produtos por linha" (dez/2026, como na Alumbra Store): cada categoria com as linhas dela. No computador as
     categorias ficam abertas lado a lado; no celular cada uma abre e fecha. As linhas vêm da lista de produtos (P),
     então linha nova no catálogo entra no menu sozinha. */
  const MQ_MEGA = matchMedia('(min-width:1021px)');
  function megaLinhasHTML(){
    const aberto=MQ_MEGA.matches?' open':'';
    const cats=CATS.map(c=>{ const l=produtosDaCat(c); if(!l.length) return '';
      return `<details class="mega-cat"${aberto}><summary>${escH(nomeCat(c))}</summary><div class="mega-cat-l"><a class="mega-cat-todos" href="${BASE}produtos/${slugCat(c)}/" data-cat="${escH(c)}">Ver todos</a>${l.map(p=>`<a href="${hrefProd(p)}" data-open="${escH(p.id)}">${escH(semTags(p.name))}</a>`).join('')}</div></details>`; }).join('');
    return `<div class="mega-prod"><div class="mega-prod-h"><h4>Produtos por linha</h4><a href="${hrefDe('produtos')}" data-cat="Todos">Todos os produtos</a></div><div class="mega-cats">${cats}</div></div>`;
  }
  if(MQ_MEGA.addEventListener) MQ_MEGA.addEventListener('change',()=>document.querySelectorAll('.mega-cat').forEach(d=>{ d.open=MQ_MEGA.matches; }));
  function renderMenu(){
    const cols=siteCfg().menu, box=document.querySelector('#megaMenu .mega-in'); if(!cols||!box) return;
    box.innerHTML=cols.map(c=>/^produtos$/i.test(String(c.titulo||'').trim())?megaLinhasHTML():`<div${c.so_celular?' class="mega-col-cel"':''}><h4>${escH(c.titulo)}</h4>${(c.itens||[]).map(it=>itemHTML(it,false)).join('')}</div>`).join('');
    box.querySelectorAll('[data-open-search]').forEach(b=>{ b.onclick=()=>{ const s=$('#openSearch'); if(s) s.click(); }; });
    applyContacts();
  }
  function redesHTML(){
    const l=(siteCfg().redes||[]).filter(r=>r&&r.url&&/^https?:/i.test(r.url)&&ICONES_REDES[r.rede]); if(!l.length) return '';
    return `<h4 class="soc-h" role="heading" aria-level="2">Redes sociais</h4><div class="social">${l.map(r=>`<a href="${escH(r.url)}" target="_blank" rel="noopener noreferrer" aria-label="${escH(r.rotulo||r.rede)}"><svg class="ico"><use href="#${ICONES_REDES[r.rede]}"/></svg></a>`).join('')}</div>`;
  }
  function renderFooter(){
    const f=siteCfg().rodape, grid=document.querySelector('.foot-grid'); if(!f||!grid) return;
    Array.prototype.slice.call(grid.children,1).forEach(x=>x.remove());
    const cols=f.colunas||[];
    cols.forEach((c,i)=>{ const div=document.createElement('div'); div.innerHTML=`<h4 role="heading" aria-level="2">${escH(c.titulo)}</h4><ul>${(c.itens||[]).map(it=>{ const x=itemHTML(it,true); return x?`<li>${x}</li>`:''; }).join('')}</ul>`+(i===cols.length-1?redesHTML():''); grid.append(div); });
    if(!cols.length&&redesHTML()){ const div=document.createElement('div'); div.innerHTML=redesHTML(); grid.append(div); }
    const lg=document.querySelector('.legal > span:last-child'); if(lg&&f.legal_links) lg.innerHTML=f.legal_links.map(it=>itemHTML(it,true)).filter(Boolean).join(' &nbsp;·&nbsp; ');
    document.querySelectorAll('.foot-grid [data-open-search]').forEach(b=>{ b.onclick=()=>{ const s=$('#openSearch'); if(s) s.click(); }; });
    applyContacts();
  }
  function renderBoletos(){ const o=siteCfg().boletos, a=document.querySelector('a[data-boletos]'); if(!a) return; if(!o||!o.url||!linkOk(o.url)){ a.hidden=true; return; } a.hidden=false; a.href=o.url; const st=a.querySelector('[data-boletos-rot]'); if(st&&o.rotulo) st.textContent=o.rotulo; }
  function renderOutlet(){ const o=siteCfg().outlet; if(!o) return; document.querySelectorAll('a.outlet-btn').forEach(a=>{ if(o.url&&linkOk(o.url)) a.href=o.url; if(o.rotulo) a.textContent=o.rotulo; }); }
  function renderSubjects(){
    const sel=$('#objetivo'), l=CFG&&CFG.contactSubjects; if(!sel||!l||!l.length) return;
    const atual=sel.value; sel.innerHTML='<option value="">Selecione</option>'+l.map(s=>`<option data-id="${escH(s.id)}">${escH(s.label)}</option>`).join(''); if(atual) sel.value=atual;
  }
  function seoTitulo(page){ const s=siteCfg().seo||{}, p=(s.paginas||{})[page]; return (p&&p.titulo)||((s.nome||'Alumbra')+(page==='inicio'?'':' – '+PAGES[page])); }
  function seoDescricao(page){ const s=siteCfg().seo||{}, p=(s.paginas||{})[page], m=document.querySelector('meta[name="description"]'); if(m&&p&&p.descricao) m.setAttribute('content',p.descricao); }
  function renderSite(){ renderOutlet(); renderBoletos(); renderMenu(); renderFooter(); renderSubjects(); applyTexts(); if(window.__rotaFeita){ const ro=rotaAtual(); titulos(ro); if(ro.page!=='documento'){ document.title=seoTitulo(ro.page); seoDescricao(ro.page); if(PATHMODE) cabeca(ro); } } }
  renderSite();
  setInterval(()=>{ const sig=(CFG.carousel||[]).filter(x=>x.active!==false&&slideNoAr(x)).map(x=>x.id).join(); if(sig!==window.__carSig) renderCarousel(); },60000);   /* slide agendado entra e sai no horário, sem recarregar a página */

  /* ---------- Roteador por hash ---------- */
  function route(){ const ro=rotaAtual(), page=ro.page; if(ro.legado) history.replaceState({},'',hrefDe(page));
    const cat=page==='produtos'&&ro.produto?catPorSlug(ro.produto):null, janela=!!(history.state&&history.state.janela);
    const pp=page==='produtos'&&ro.produto?prodPorSlug(ro.produto):null, propria=!!(pp&&!cat&&!janela);
    if(page==='documento'){ const d=$('#docBody'); if(!d||d.dataset.doc!==ro.doc){ location.reload(); return; } }
    const visivel=propria?'produto':page;
    $$('[data-page]').forEach(s=>{ s.hidden = s.dataset.page!==visivel; });
    $$('[data-route]').forEach(a=>{ if(a.dataset.route===page) a.setAttribute('aria-current','page'); else a.removeAttribute('aria-current'); });
    if(typeof setMenu==='function'&&mega) setMenu(false);
    if(window.__carHome) window.__carHome(page==='inicio');
    if(cat){ state.cat=cat; state.q=''; $('#catQ').value=''; }
    if(page==='produtos') renderCatalog();
    if(page==='representantes'){ repCarregar().then(()=>{ if(ro.uf){ const uu=ro.uf.toUpperCase(); if(UFS.includes(uu)&&R.uf!==uu){ R.uf=uu; R.seg=''; R.city=''; R.bairro=''; R.pagina=1; } } repRender(); }); }
    if(page==='privacidade'&&window.__renderPriv) window.__renderPriv();
    if(page==='contato' && state.subject){ $('#objetivo').value=state.subject; state.subject=null; }
    if(propria){ if(drawer.open) drawer.close(); openProduct(pp.id,null,true,true); }
    else { $('#produtoBody').innerHTML=''; if(page==='produtos'){ if(ro.produto&&!cat&&pp){ if(abertoId!==pp.id||!drawer.open) openProduct(pp.id,null,true); } else if(drawer.open) drawer.close(); } }
    titulos(ro);
    if(page!=='documento'){ document.title = seoTitulo(page); seoDescricao(page); if(PATHMODE) cabeca(ro); }
    window.scrollTo({top:0,left:0,behavior:'instant'}); renderAvisos(page);
    if(window.__rotaFeita){ const hh=document.querySelector('[data-page="'+visivel+'"] [data-h1]'); if(hh){ if(!hh.hasAttribute('tabindex')) hh.setAttribute('tabindex','-1'); hh.focus({preventScroll:true}); } const an=document.getElementById('rotaAnuncio'); if(an) an.textContent=document.title; }
    window.__rotaFeita=true; }
  function prodPorSlug(s){ return P.concat(GROUPS).find(p=>slugify(semTags(p.name))===s); }
  const DESC0={u:location.pathname,d:(document.querySelector('meta[name="description"]')||{}).content||''};
  function cabeca(ro){ const pg=ro.page; let t,d,u; if(pg==='documento') return;
    if(ro.produto){ const c=catPorSlug(ro.produto), p=prodPorSlug(ro.produto);
      if(c&&!(history.state&&history.state.janela)){ t=nomeCat(c)+' | Alumbra'; d=descCat(c).slice(0,158); u=BASE+'produtos/'+slugCat(c)+'/'; }
      else if(p){ t=semTags(p.name+' – '+(p.tag||p.cat))+' | Alumbra'; d=semTags(p.d).replace(/\s+/g,' ').slice(0,158); u=BASE+'produtos/'+slugify(semTags(p.name))+'/'; } }
    else if(pg==='representantes'&&ro.uf){ const U=ro.uf.toUpperCase(), N=UFNOME[U]||U; t='Representantes Alumbra em '+N+' ('+U+') | Materiais elétricos'; d='Encontre o representante Alumbra que atende a sua cidade em '+N+': interruptores e tomadas, automação, comando e proteção e materiais elétricos.'; u=BASE+'representantes/'+ro.uf.toLowerCase()+'/'; }
    if(!t){ t=seoTitulo(pg); const s=((siteCfg().seo||{}).paginas||{})[pg]; d=(s&&s.descricao)||''; u=(pg==='privacidade'&&ro.lang)?BASE+PRIVPATH[ro.lang]+'/':hrefDe(pg); }
    if(u===DESC0.u&&DESC0.d) d=DESC0.d;   /* página aberta direto: vale a descrição escrita no HTML do servidor (SEO) */
    document.title=t; const m=document.querySelector('meta[name="description"]'); if(m&&d) m.setAttribute('content',d);
    let c=document.querySelector('link[rel=canonical]'); if(!c){ c=document.createElement('link'); c.rel='canonical'; document.head.append(c); } c.href=location.origin+u;
    [['og:title',t],['og:description',d],['og:url',location.origin+u]].forEach(([k,v])=>{ const e=document.querySelector('meta[property="'+k+'"]'); if(e&&v) e.setAttribute('content',v); }); }
  addEventListener('hashchange',route); addEventListener('popstate',route); route();
  { const tb=document.getElementById('temaBtn'), root=document.documentElement, mqD=matchMedia('(prefers-color-scheme: dark)');
    const atual=()=>root.getAttribute('data-theme')||(mqD.matches?'dark':'light');
    const pinta=()=>{ const d=atual()==='dark', r=d?'Ativar modo claro':'Ativar modo escuro'; tb.dataset.tema=d?'dark':'light'; tb.setAttribute('aria-label',r); tb.title=r; };
    tb.addEventListener('click',()=>{ const n=atual()==='dark'?'light':'dark'; root.setAttribute('data-theme',n); try{ localStorage.setItem('alumbra-tema',n); }catch(_){} pinta(); });
    if(mqD.addEventListener) mqD.addEventListener('change',()=>{ if(!root.hasAttribute('data-theme')) pinta(); });
    pinta(); }
  { const _op=openProduct; openProduct=function(id,de,sem,pagina){ if(PATHMODE&&!sem&&byId[id]&&secaoVisivel()==='produto'){ navegar(BASE+'produtos/'+slugify(semTags(byId[id].name))+'/'); return; } _op.apply(this,arguments); if(PATHMODE&&!sem&&byId[id]){ const sl=slugify(semTags(byId[id].name)), u=BASE+'produtos/'+sl+'/'; const antes=(history.state&&history.state.antes)||(rotaAtual().produto&&secaoVisivel()==='produtos'?null:location.pathname); if(location.pathname!==u) history.pushState({janela:true,antes},'',u); else history.replaceState({janela:true,antes},'',u); cabeca({page:'produtos',produto:sl}); } }; }
  drawer.addEventListener('close',()=>{ if(PATHMODE&&rotaAtual().produto&&history.state&&history.state.janela){ const vis=secaoVisivel(), c=vis==='produtos'&&state.cat!=='Todos'?state.cat:null; history.replaceState({},'',history.state.antes||(c?BASE+'produtos/'+slugCat(c)+'/':hrefDe(PATHS[vis]!==undefined?vis:'produtos'))); const ro=rotaAtual(); titulos(ro); cabeca(ro); } });
  function reescreve(){ if(!PATHMODE) return; $$('a[href^="#"]').forEach(a=>{ const g=a.getAttribute('href').slice(1); if(PAGES[g]) a.setAttribute('href',hrefDe(g)); }); }
  reescreve(); new MutationObserver(()=>{ clearTimeout(window.__rw); window.__rw=setTimeout(reescreve,40); }).observe(document.body,{childList:true,subtree:true});
  document.addEventListener('click',e=>{ if(!PATHMODE||e.defaultPrevented||e.button||e.metaKey||e.ctrlKey||e.shiftKey||e.altKey) return; const a=e.target.closest('a[href]'); if(!a||a.target==='_blank'||a.hasAttribute('download')) return; const h0=a.getAttribute('href'); if(h0.startsWith('#')&&!PAGES[h0.slice(1)]) return; let u; try{ u=new URL(a.href,location.href); }catch(_){ return; } if(u.origin!==location.origin) return; const rd=rotaDePath(u.pathname); if(!rd||rd.page==='documento') return; e.preventDefault(); if(a.dataset.cat||a.dataset.subject||a.dataset.open) return; navegar(u.pathname); },true);

  /* ---------- Cliques globais ---------- */
  document.addEventListener('click',e=>{
    const a=e.target.closest('a[data-cat],a[data-subject]');
    if(a){
      if(a.dataset.cat){ state.cat=a.dataset.cat; state.q=''; const q=$('#catQ'); if(q) q.value=''; }
      if(a.dataset.subject) state.subject=a.dataset.subject;
      if(PATHMODE){ e.preventDefault(); navegar(a.dataset.cat&&catPorSlug(slugCat(a.dataset.cat))?BASE+'produtos/'+slugCat(a.dataset.cat)+'/':new URL(a.href,location.href).pathname); } else if(a.hash && a.hash===location.hash){ e.preventDefault(); route(); }
    }
    const gb=e.target.closest('button[data-go]'); if(gb){ state.cat=gb.dataset.cat; state.q=''; const q=$('#catQ'); if(q) q.value=''; if(PATHMODE&&catPorSlug(slugCat(gb.dataset.cat))) navegar(BASE+'produtos/'+slugCat(gb.dataset.cat)+'/'); else irPara('produtos'); return; }
    const o=e.target.closest('[data-open]'); if(o&&!(o.tagName==='A'&&(e.button||e.metaKey||e.ctrlKey||e.shiftKey))){ if(o.tagName==='A') e.preventDefault(); openProduct(o.dataset.open, o.classList.contains('opt-row')?abertoId:null); }
    if(e.target.closest('[data-open-alert]')) $('#alertDlg').showModal();
    if(e.target.closest('[data-open-jobs]')){ irPara('trabalhe'); }
    if(e.target.closest('[data-close]')) e.target.closest('dialog').close();
    if(e.target.closest('[data-close-link]')) drawer.close();
    if(e.target.tagName==='DIALOG') e.target.close();
  });

  $('#fecharAviso').onclick=()=>{ $('#aviso').hidden=true; };
  var mega=$('#megaMenu'), menuBtn=$('#menuBtn');
  function setMenu(open){ mega.hidden=!open; menuBtn.setAttribute('aria-expanded',open); menuBtn.setAttribute('aria-label',open?'Fechar menu':'Abrir menu'); $('#top').classList.toggle('open',open); }
  menuBtn.addEventListener('click',e=>{ e.stopPropagation(); setMenu(mega.hidden); });
  document.addEventListener('click',e=>{ if(mega.hidden) return; if(e.target.closest('#megaMenu a, #megaMenu button.ml')) setMenu(false); else if(!e.target.closest('#megaMenu')&&!e.target.closest('#menuBtn')) setMenu(false); });
  addEventListener('keydown',e=>{ if(e.key==='Escape'&&!mega.hidden){ setMenu(false); menuBtn.focus(); } });
  const mS=$('#openSearchM'); if(mS) mS.addEventListener('click',()=>{ const b=$('#openSearch'); if(b) b.click(); });

  /* ---------- Busca ---------- */
  const sd=$('#searchDlg'), si=$('#searchInput'), rs=$('#results');
  let sel=0, cur=[];
  function normB(s){ return String(s||'').normalize('NFD').replace(/[\u0300-\u036f]/g,'').toLowerCase(); }
  function termosB(q){ return normB(q).split(/\s+/).filter(Boolean); }
  function passaB(txt,ts){ const n=normB(txt); return ts.every(w=>n.indexOf(w)>=0); }
  function planoB(s){ return String(s||'').replace(/<[^>]+>/g,' ').replace(/&[a-z#0-9]+;/gi,' '); }
  function matchP(p,q){ return passaB(p.name+' '+p.cat+' '+(p.tag||'')+' '+planoB(p.d), termosB(q)); }
  function docsBusca(q){ const ts=termosB(q); return docsLista().filter(d=>{ const p=d.product?byId[d.product]:null; if(p&&p.hidden) return false; return passaB(d.title+' '+d.type+' '+(p?p.name+' '+p.cat:''), ts); }); }
  /* Códigos do catálogo (dez/2026): referência (Ref.) e código de barras de cada item, em dados/codigos-catalogo.json
     (gerado das tabelas do Catálogo Geral). Só carrega quando a busca abre; com 3 ou mais dígitos na busca, mostra os
     itens e abre o catálogo na página do item. */
  let CODIGOS=null, codigosPedidos=false;
  function carregarCodigos(){ if(codigosPedidos) return; codigosPedidos=true; fetch(absRel('dados/codigos-catalogo.json'),{headers:{Accept:'application/json'}}).then(r=>r.ok?r.json():null).then(j=>{ CODIGOS=(j&&Array.isArray(j.itens))?j.itens:[]; if(sd.open) renderResults(); }).catch(()=>{ CODIGOS=[]; }); }
  function codigosBusca(q){ if(!CODIGOS) return []; const dig=q.replace(/\D/g,''); if(dig.length>=3){ const txt=termosB(q.replace(/[\d.\-\/]+/g,' ')); return CODIGOS.filter(c=>(c.r.replace(/\D/g,'').startsWith(dig)||c.e.includes(dig))&&passaB(c.d,txt)).slice(0,8); } if(q.length<4) return []; const ts=termosB(q); return CODIGOS.filter(c=>passaB(c.d+' '+c.r,ts)).slice(0,4); }
  function renderResults(){ const q=si.value.trim(), ts=termosB(q); const cods=codigosBusca(q).map(c=>({k:'c',url:geralUrl()+'#page='+c.p,t:'Ref. '+escH(c.r)+' · '+escH(c.d),s:'Código de barras '+escH(c.e)+' · Catálogo Geral, página '+c.p})); const prods=P.filter(p=>!q||matchP(p,q)).slice(0,q?6:5).map(p=>({k:'p',id:p.id,t:p.name,s:p.cat})); const docs=q?docsBusca(q).slice(0,4).map(d=>{ const p=d.product?byId[d.product]:null; return {k:'d',url:d.url,t:escH(d.title),s:escH(d.type)+(p?' · '+p.name:'')}; }):[]; const pgs=Object.entries(PAGES).filter(([k,v])=>q&&passaB(v,ts)).map(([k,v])=>({k:'g',id:k,t:v,s:'Página'})); cur=/\d{3}/.test(q)?[...cods,...prods,...docs,...pgs]:[...prods,...docs,...cods,...pgs]; sel=0; rs.innerHTML = cur.length ? cur.map((r,i)=>`<li><button data-i="${i}" aria-selected="${i===0}">${r.k==='p'?`<img src="${mediaSrc((byId[r.id]&&byId[r.id].img)||r.id)}" alt="">`:(r.k==='d'||r.k==='c')?`<span class="pg"><svg class="ico"><use href="#i-dl"/></svg></span>`:`<span class="pg"><svg class="ico"><use href="#i-chev"/></svg></span>`}<span>${r.t}<small>${r.s}</small></span></button></li>`).join('') : '<li class="empty" style="padding:20px">Nada encontrado. Tente outro termo, sem se preocupar com acentos.</li>'; } function pick(i){ const r=cur[i]; if(!r) return; sd.close(); if(r.k==='d'||r.k==='c'){ if(/^https?:/i.test(r.url)) window.open(r.url,'_blank','noopener,noreferrer'); return; } if(r.k==='p') openProduct(r.id); else { irPara(r.id); }
  }
  function openSearch(){ carregarCodigos(); si.value=''; renderResults(); sd.showModal(); si.focus(); }
  $('#openSearch').onclick=openSearch;
  { const tS=$('#openSearchTop'); if(tS) tS.onclick=openSearch; }
  si.addEventListener('input',renderResults);
  si.addEventListener('keydown',e=>{
    if(e.key==='ArrowDown'||e.key==='ArrowUp'){
      e.preventDefault(); if(!cur.length) return; sel=(sel+(e.key==='ArrowDown'?1:-1)+cur.length)%cur.length;
      $$('button',rs).forEach((b,i)=>b.setAttribute('aria-selected',i===sel)); $$('button',rs)[sel].scrollIntoView({block:'nearest'});
    } else if(e.key==='Enter'){ e.preventDefault(); pick(sel); }
  });
  rs.addEventListener('click',e=>{ const b=e.target.closest('button[data-i]'); if(b) pick(+b.dataset.i); });
  addEventListener('keydown',e=>{
    if(e.key==='/' && !/INPUT|TEXTAREA|SELECT/.test(document.activeElement.tagName) && !document.querySelector('dialog[open]')){ e.preventDefault(); openSearch(); }
  });
})();

  /* ---------- Conteúdo publicado pelo gerenciador (config/atual.json) ---------- */
  // Defina window.ALUMBRA_CONFIG_URL (arquivo js/00-config.js) com o endereço do config/atual.json. Vazio = site independente, com o conteúdo embutido.
  (function(){
    const DS=document.documentElement.dataset; const url=window.ALUMBRA_CONFIG_URL; if(!url||typeof url!=='string'||!/^(https?:\/\/|\/|[\w.-]+\/)/.test(url)){ DS.conteudo='embutido'; return; }
    let ultimo=0;
    async function carregar(){
      try{
        const c=new AbortController(), to=setTimeout(()=>c.abort(),8000);
        const r=await fetch(url+(url.includes('?')?'&':'?')+'t='+Date.now(),{cache:'no-store',signal:c.signal}); clearTimeout(to);
        if(!r.ok){ DS.conteudo='falhou'; DS.erro='HTTP '+r.status; console.warn('[Alumbra] config não carregado:',url,r.status); return; } const j=await r.json();
        if(j&&typeof j==='object'&&j.products&&j.carousel&&j.media){ ALUMBRA.setConfig(j); ultimo=Date.now(); DS.conteudo='publicado'; DS.publicadoEm=j.publishedAt||''; DS.publicadoPor=j.publishedBy||''; DS.erro=''; } else { DS.conteudo='falhou'; DS.erro='arquivo sem o formato esperado'; }
      }catch(e){ DS.conteudo='falhou'; DS.erro=String(e&&e.message||e); console.warn('[Alumbra] config não carregado:',url,e); /* sem rede ou arquivo ausente: continua com o conteúdo embutido */ }
    }
    carregar();
    document.addEventListener('visibilitychange',()=>{ if(!document.hidden&&Date.now()-ultimo>300000) carregar(); });
  })();
  /* ---------- Limite de selos pelo espaço da imagem (mantém a proporção; a garantia nunca é cortada) ---------- */
  (function(){
    const REGRAS=[['.selo-slide',0.6],['.tile-selo',0.72],['.d-selo',0.5]];
    let agendado=false;
    function ajusta(){
      agendado=false;
      REGRAS.forEach(([sel,frac])=>document.querySelectorAll(sel).forEach(el=>{
        const pai=el.parentElement; if(!pai) return; const filhos=[...el.children]; filhos.forEach(c=>{ c.style.display=''; });
        const limite=Math.max(70,pai.clientHeight*frac), topo=el.getBoundingClientRect().top;
        filhos.forEach((c,i)=>{ if(i>0&&c.getBoundingClientRect().bottom-topo>limite) c.style.display='none'; });   /* pela posição real: selos lado a lado não somam altura */
      }));
    }
    const agenda=()=>{ if(!agendado){ agendado=true; requestAnimationFrame(ajusta); } };
    new MutationObserver(agenda).observe(document.body,{childList:true,subtree:true});
    addEventListener('resize',agenda); addEventListener('load',agenda); agenda();
  })();

  /* ---------- Botão flutuante de WhatsApp / SAC ---------- */
  (function(){
    const WA='M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413Z';
    const FONE='M6.6 10.8a15.1 15.1 0 006.6 6.6l2.2-2.2a1 1 0 011-.25c1.1.37 2.3.57 3.6.57a1 1 0 011 1V20a1 1 0 01-1 1C10.6 21 3 13.4 3 4a1 1 0 011-1h3.5a1 1 0 011 1c0 1.3.2 2.5.57 3.6a1 1 0 01-.25 1z';
    const FORM='M3 5h18a1 1 0 011 1v12a1 1 0 01-1 1H3a1 1 0 01-1-1V6a1 1 0 011-1zm9 7.2L4.2 7v10h15.6V7L12 12.2zM5.3 7L12 11.3 18.7 7z';
    const ICO=d=>'<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="'+d+'"/></svg>';
    const PADRAO={ativo:true,rotulo:'Fale com a gente',mensagem:'Olá! Vim pelo site da Alumbra e quero falar sobre {assunto}.',horario_texto:'Atendimento de segunda a sexta, das 8h às 17h.',dias:[1,2,3,4,5],inicio:'08:00',fim:'17:00',paginas:[],opcoes:{whatsapp:true,telefone:true,formulario:true}};
    const esc=s=>String(s==null?'':s).replace(/[&<>"]/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]));
    const cfgSite=()=>(window.ALUMBRA&&ALUMBRA.config)||{};
    const conf=()=>{ const c=(cfgSite().site&&cfgSite().site.sac)||{}; return Object.assign({},PADRAO,c,{opcoes:Object.assign({},PADRAO.opcoes,c.opcoes||{})}); };
    const contatos=()=>cfgSite().contacts||{};
    const PGS=['inicio','produtos','empresa','eco','representantes','contato','documentos','manuais','privacidade','trabalhe'];
    const pagina=()=>{ const h=window.__rotaAtual?window.__rotaAtual().page:(location.hash||'#inicio').slice(1); return PGS.includes(h)?h:'inicio'; };
    function abertoAgora(c){
      try{
        const f=new Intl.DateTimeFormat('en-GB',{timeZone:'America/Sao_Paulo',weekday:'short',hour:'2-digit',minute:'2-digit',hour12:false}).formatToParts(new Date());
        const g=k=>(f.find(x=>x.type===k)||{}).value; const dia={Sun:0,Mon:1,Tue:2,Wed:3,Thu:4,Fri:5,Sat:6}[g('weekday')]; const min=(+g('hour')%24)*60+(+g('minute'));
        const ini=c.inicio.split(':'), fim=c.fim.split(':'); return (c.dias||[]).includes(dia)&&min>=(+ini[0]*60+ +ini[1])&&min<(+fim[0]*60+ +fim[1]);
      }catch(e){ return false; }
    }
    let ultimoProd=null;   // a janela do produto é modal: ao fechá-la lembramos a linha por 2 minutos, para a mensagem do WhatsApp falar dela
    document.addEventListener('close',e=>{ if(e.target&&e.target.id==='drawer'){ const n=(document.getElementById('drawerTitle')||{}).textContent; if(n&&n.trim()) ultimoProd={nome:n.trim(),quando:Date.now()}; } },true);
    function assunto(){
      const d=document.getElementById('drawer'), t=document.getElementById('drawerTitle');
      if(d&&d.open&&t&&t.textContent.trim()) return 'a linha '+t.textContent.trim();
      if(ultimoProd&&Date.now()-ultimoProd.quando<120000&&['produtos','inicio'].includes(pagina())) return 'a linha '+ultimoProd.nome;
      const m={inicio:'os produtos da Alumbra',produtos:'os produtos da Alumbra',empresa:'a Alumbra',eco:'a Alumbra ECO',representantes:'os representantes',contato:'o atendimento',documentos:'catálogos e manuais',manuais:'manuais'};
      return m[pagina()]||'a Alumbra';
    }
    function linkWa(c){
      const w=contatos().wa; if(!w||!w.href) return ''; const msg=String(c.mensagem||PADRAO.mensagem).replace('{assunto}',assunto());
      return w.href+(w.href.includes('?')?'&':'?')+'text='+encodeURIComponent(msg);
    }
    const fab=document.createElement('button'); fab.type='button'; fab.className='sac-fab'; fab.id='sacFab'; fab.hidden=true; fab.setAttribute('aria-haspopup','dialog'); fab.setAttribute('aria-expanded','false'); fab.setAttribute('aria-controls','sacCard');
    const card=document.createElement('div'); card.className='sac-card'; card.id='sacCard'; card.hidden=true; card.setAttribute('role','dialog'); card.setAttribute('aria-label','Fale com o SAC');
    document.body.append(card,fab);
    function pintaFab(){ const c=conf(); fab.innerHTML=ICO(WA)+'<span class="sac-rot">'+esc(c.rotulo)+'</span>'; fab.setAttribute('aria-label',c.rotulo+' — WhatsApp e SAC'); }
    function monta(){
      const c=conf(), k=contatos();
      const on=abertoAgora(c), ops=[];
      if(c.opcoes.whatsapp&&k.wa&&k.wa.href) ops.push('<a class="sac-op'+(on?' dest':'')+'" id="sacWa" href="'+esc(linkWa(c))+'" target="_blank" rel="noopener noreferrer">'+ICO(WA)+'<span>Conversar no WhatsApp<small>Abre o WhatsApp com a mensagem pronta</small></span></a>');
      if(c.opcoes.telefone&&k.sac&&k.sac.href) ops.push('<a class="sac-op" id="sacFone" href="'+esc(k.sac.href)+'">'+ICO(FONE)+'<span>Ligar para o SAC<small>'+esc(k.sac.num||'')+'</small></span></a>');
      if(c.opcoes.formulario) ops.push('<a class="sac-op'+(!on&&!ops.length?' dest':'')+'" id="sacForm" href="#contato">'+ICO(FORM)+'<span>Enviar uma mensagem<small>Formulário da página Contato</small></span></a>');
      card.innerHTML='<button type="button" class="sac-x" aria-label="Fechar">×</button><h2>Fale com o SAC</h2><p class="sac-st'+(on?' on':'')+'"><i></i><span>'+(on?'Atendimento aberto agora. ':'Fora do horário de atendimento. ')+esc(c.horario_texto)+'</span></p>'+ops.join('')+(on?'':'<p class="sac-st" style="margin-top:4px">Se preferir, deixe sua mensagem: respondemos no próximo dia útil.</p>');
    }
    function fecha(voltaFoco){ card.hidden=true; fab.setAttribute('aria-expanded','false'); if(voltaFoco) fab.focus(); }
    function abre(){ monta(); card.hidden=false; fab.setAttribute('aria-expanded','true'); const p=card.querySelector('a.sac-op'); if(p) p.focus(); }
    fab.addEventListener('click',()=>card.hidden?abre():fecha(true));
    card.addEventListener('click',e=>{ if(e.target.closest('.sac-x')) fecha(true); const f=e.target.closest('#sacForm'); if(f){ e.preventDefault(); fecha(false); if(window.__ehPagina('contato')){ rolaForm(); } else { window.__irPara('contato'); setTimeout(rolaForm,450); } } if(e.target.closest('#sacWa,#sacFone')) setTimeout(()=>fecha(false),50); });
    function rolaForm(){ const f=document.getElementById('form'); if(f) f.scrollIntoView({behavior:matchMedia('(prefers-reduced-motion:reduce)').matches?'auto':'smooth',block:'center'}); }
    document.addEventListener('keydown',e=>{ if(e.key==='Escape'&&!card.hidden) fecha(true); });
    document.addEventListener('click',e=>{ const cam=e.composedPath?e.composedPath():[]; if(!card.hidden&&!cam.includes(card)&&!cam.includes(fab)) fecha(false); });   // composedPath: o alvo pode já ter sido recriado pelo próprio clique
    function atualiza(){ const c=conf(), pg=c.paginas||[]; const ver=c.ativo!==false&&(!pg.length||pg.includes(pagina())); fab.hidden=!ver; if(ver) pintaFab(); if(!ver) card.hidden=true; else if(!card.hidden) monta(); }
    addEventListener('hashchange',atualiza);
    const tenta=()=>{ if(window.ALUMBRA&&ALUMBRA.setConfig&&!ALUMBRA.__sac){ const s=ALUMBRA.setConfig; ALUMBRA.setConfig=function(n){ const r=s.call(this,n); atualiza(); return r; }; ALUMBRA.__sac=true; } };
    tenta(); atualiza(); setTimeout(()=>{ tenta(); atualiza(); },600);
  })();

  /* ---------- Diagnóstico do conteúdo (só aparece com ?diagnostico=1 ou #diagnostico) ---------- */
  (function(){
    if(!/[?&#]diagnostico/.test(location.href)) return;
    const box=document.createElement('div'); box.className='diag-alumbra'; box.setAttribute('role','status'); document.body.append(box);
    const esc=s=>String(s==null?'':s).replace(/[&<>"]/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]));
    function pinta(){
      const ds=document.documentElement.dataset, cfg=(window.ALUMBRA&&ALUMBRA.config)||{}, ps=Object.values(cfg.products||{});
      const comSelo=ps.filter(p=>p.warranty).length, extras=ps.reduce((n,p)=>n+((p.badges||[]).length),0), fonte=ds.conteudo||'carregando';
      let aviso='';
      if(fonte==='embutido') aviso='<p class="ruim"><b>O site NÃO está lendo o gerenciador.</b> Preencha window.ALUMBRA_CONFIG_URL no arquivo js/00-config.js com o endereço do config/atual.json publicado. Enquanto estiver vazio, nada do que é publicado aparece aqui.</p>';
      else if(fonte==='falhou') aviso='<p class="ruim"><b>Não foi possível ler o conteúdo publicado:</b> '+esc(ds.erro||'erro desconhecido')+'. Confira o endereço, se o arquivo existe e se está no mesmo domínio do site (ou com CORS liberado).</p>';
      const ext={}; try{ performance.getEntriesByType('resource').forEach(r=>{ try{ const h=new URL(r.name,location.href).hostname; if(h&&h!==location.hostname) ext[h]=(ext[h]||0)+1; }catch(e){} }); }catch(e){}
      (cfg.documents||[]).forEach(d=>{ try{ const h=new URL(d.url,location.href).hostname; if(h&&h!==location.hostname&&!/^(www\.)?alumbra\.com\.br$/.test(h)) ext['documento: '+h]=(ext['documento: '+h]||0)+1; }catch(e){} });
      const extTxt=Object.keys(ext).length?'<br>Origens externas: <b class="ruim">'+Object.entries(ext).map(([h,n])=>esc(h)+' ('+n+')').join(', ')+'</b>':'<br>Origens externas: <b>nenhuma</b> (arquivos, imagens e fontes vêm do próprio site)';
      const ant=(cfg.documents||[]).filter(d=>/\/(sitealumbra\/(?!sitenovo\/)|app\/)/i.test(String(d.url||''))).length;
      const antTxt=ant?'<br>Documentos que ainda dependem do <b class="ruim">site antigo</b>: <b class="ruim">'+ant+'</b> (hospede os PDFs no gerenciador)':'<br>Documentos que dependem do site antigo: <b>nenhum</b>';
      box.innerHTML='<b>Diagnóstico do conteúdo</b><br>Fonte: <b>'+esc(fonte==='publicado'?'publicado pelo gerenciador':fonte==='embutido'?'conteúdo embutido (teste)':fonte)+'</b><br>Endereço do config: <code>'+esc(window.ALUMBRA_CONFIG_URL||'(vazio)')+'</code>'+(ds.publicadoEm?'<br>Publicado em: <b>'+esc(ds.publicadoEm)+'</b> por '+esc(ds.publicadoPor):'')+extTxt+antTxt+'<br>Linhas no conteúdo: <b>'+ps.length+'</b> · com selo de garantia: <b>'+comSelo+'</b> · selos extras ligados: <b>'+extras+'</b>'+aviso+'<button type="button">Fechar</button>';
      box.querySelector('button').onclick=()=>box.remove();
    }
    pinta(); let n=0; const iv=setInterval(()=>{ if(!box.isConnected||++n>12){ clearInterval(iv); return; } pinta(); },1000);
  })();

  /* ---------- Catálogo Geral: um só endereço, o cadastrado no gerenciador ---------- */
  (function(){
    const PADRAO='https://www.alumbra.com.br/arquivos/catalogos/catalogo-geral.pdf'; let ag=false;
    const urlGeral=()=>{ const c=(window.ALUMBRA&&ALUMBRA.config)||{}; const d=(c.documents||[]).find(x=>x.id==='geral'); return (d&&d.url)||PADRAO; };
    function corrige(){ ag=false; const u=urlGeral(); if(u===PADRAO) return; document.querySelectorAll('a[href]').forEach(a=>{ if(a.getAttribute('href')===PADRAO){ a.setAttribute('href',u); a.dataset.catGeral='1'; } }); }
    const agenda=()=>{ if(!ag){ ag=true; requestAnimationFrame(corrige); } };
    new MutationObserver(agenda).observe(document.body,{childList:true,subtree:true});
    const tenta=()=>{ if(window.ALUMBRA&&ALUMBRA.setConfig&&!ALUMBRA.__cat){ const s=ALUMBRA.setConfig; ALUMBRA.setConfig=function(x){ const r=s.call(this,x); agenda(); return r; }; ALUMBRA.__cat=true; } };
    tenta(); agenda(); setTimeout(()=>{ tenta(); agenda(); },600);
  })();

  /* ---------- Página Política de privacidade ---------- */
  (function(){
    const PADRAO={"ativo": true, "idiomas": {"pt": {"titulo": "Política de Privacidade", "secoes": [{"titulo": "1. POLÍTICA DE PRIVACIDADE", "texto": "A Alumbra Produtos Elétricos e Eletrônicos Ltda, pessoa jurídica de direito privado, inscrita no CNPJ/MF sob o nº 59.114.777/0001-20, com sede na Rua Guimarães Rosa, 450, Jardim Continental, São Bernardo do Campo/SP, CEP. 09851-380, respeita e valoriza a privacidade de todos, por este motivo apresenta neste documento sua Política de Privacidade, descrevendo os tipos de informações pessoais que podem ser coletados em nossos sistemas e o tratamento aplicado a eles, conforme Lei Geral de Proteção de Dados – 13.709/2018 - LGPD"}, {"titulo": "2. SOBRE DADOS", "texto": "Dado pessoal pode ser definido como qualquer dado relacionado à pessoa natural identificada ou identificável (artigo 5º, I, da Lei 13.709/2018), como exemplo: Nome, CPF, RG, endereços, telefone etc."}, {"titulo": "3. SEUS DADOS PESSOAIS E COMO OS UTILIZAMOS", "texto": "Os dados pessoais são coletados em nosso site com o consentimento do TITULAR DO DADO ou em nossos canais de atendimento (telefone, WhatsApp e e-mail) ou ainda, pessoalmente/fisicamente (Contratos, Termos, entrega de Curriculum, Propostas de Trabalho, Ficha de Admissão, entrega de cópias de documentos para fins de admissão etc.), podendo ser enriquecidos posteriormente.", "subsecoes": [{"titulo": "3.1 Site", "texto": "Com base no Art. 7º , I da LGPD, em nosso site na seção de “contato” coletamos algumas informações pessoais com a finalidade de identificar o solicitante, dessa forma, prover atendimento personalizado, responder a solicitações e pedidos de informações, processar candidaturas de empregos dos candidatos ou sua contratação e para gestão de relacionamento com o solicitante. Toda a informação coletada é considerada confidencial e será tratada apenas para as finalidades as quais se destinam."}, {"titulo": "3.2 Loja online", "texto": "Com base no Art. 7º, V da LGPD, quando necessário para a execução de contrato. Solicitamos dados pessoais como CPF, nome completo, endereço completo, telefone e e-mail. A finalidade da coleta do dado é estritamente necessária para geração de Nota Fiscal de venda de produto e para envio do mesmo ao cliente.\n\nUtilizamos um parceiro para a hospedagem da loja online e sua política de privacidade consta no link abaixo:\n\n[Política de Privacidade Tray](https://images.tcdn.com.br/static_inst/site/vendedor/tray-cdn/uploads/Pol%C3%ADtica-de-Privacidade-Grupo-Locaweb_Tray.pdf)"}, {"titulo": "3.3 Contato direto via telefone/ WhatsApp/ E-mail", "texto": "Com base no Art. 7º, V da LGPD, ao entrar em contato diretamente em nossos canais de atendimento podemos solicitar algumas informações pessoais com a finalidade de identificar o Usuário, prover atendimento personalizado, responder a solicitações e pedidos de informações, assim como realizar o processo de Pós-Vendas / Atendimento ao Consumidor."}, {"titulo": "3.4 Contato direto Pessoalmente/Fisicamente", "texto": "Com base no Art. 7º, da LGPD , ao entrar em contato diretamente com representantes da empresa, seja da área de Recursos Humanos ou outras áreas, para o atendimento podemos solicitar algumas informações pessoais com a finalidade de identificar a pessoa, prover atendimento personalizado, responder a solicitações e pedidos de informações, podendo ou não gerar contratos, seja de trabalhos ou outros tipos."}]}, {"titulo": "4. ARMAZENAMENTO E SEGURANÇA DOS DADOS", "texto": "Os dados coletados são armazenados em ambiente seguro e controlado conforme a Política de Segurança da Informação da Alumbra baseada na ISO 27001 / 27002, e podem ser mantidos por tempo indeterminado, por motivo previsto em Lei, por decisão judicial, para fins de prestação de contas aos órgãos da Administração Pública Federal, Estadual e Municipal, bem como entidades de classe, associações, órgãos de controle ou por outros interesses legítimos da Alumbra Produtos Elétricos e Eletrônicos Ltda."}, {"titulo": "5. ACESSO E CONTROLE DE SEUS DADOS PESSOAIS (TITULAR DO DADO)", "texto": "A Alumbra Produtos Elétricos e Eletrônicos Ltda gostaria de garantir que você esteja totalmente ciente de todos os seus direitos de proteção de dados. Todo titular dos dados pode solicitar a confirmação da existência de tratamento, acesso a cópia de seus dados pessoais, ou a correção de seus dados pessoais, por meio do canal de Atendimento a LGPD da Alumbra, disponível no Site da Alumbra."}, {"titulo": "6. DISPOSIÇÕES GERAIS", "texto": "A Alumbra Produtos Elétricos e Eletrônicos Ltda, reserva a si o direito de alterar a Política de Privacidade a qualquer momento, conforme a finalidade ou a necessidade, como para adequação e conformidade com disposição de Lei ou Norma que tenha força jurídica equivalente.\n\nEm caso de qualquer dúvida com relação as disposições constantes desta Política de Privacidade, entrar em contato com a Alumbra por meio do Canal de Atendimento a LGPD disponível em nosso site:\n\nSite da Alumbra: www.alumbra.com.br"}]}, "en": {"titulo": "Privacy Policy", "secoes": [{"titulo": "1. PRIVACY POLICY", "texto": "Alumbra Produtos Elétricos e Eletrônicos Ltda, a private legal entity, registered under CNPJ/MF nº 59.114.777/0001-20, headquartered at Rua Guimarães Rosa, 450, Jardim Continental, São Bernardo do Campo/SP, ZIP code 09851-380, respects and values everyone's privacy, therefore presents in this document its Privacy Policy, describing the types of personal information that may be collected in our systems and the treatment applied to them, according to the General Data Protection Law – 13,709/2018 - LGPD."}, {"titulo": "2. ABOUT DATA", "texto": "Personal data can be defined as any data related to an identified or identifiable natural person (article 5, I, of Law 13.709/2018), such as Name, CPF (Brazilian ID), RG (Brazilian ID), addresses, phone, etc."}, {"titulo": "3. YOUR PERSONAL DATA AND HOW WE USE THEM", "texto": "Personal data is collected on our website with the consent of the DATA SUBJECT or through our service channels (telephone, WhatsApp, and e-mail) or even in-person/physically (Contracts, Terms, Curriculum delivery, Job Proposals, Admission Form, copy of documents delivery for admission purposes, etc.), which can be enriched later.", "subsecoes": [{"titulo": "3.1 Website", "texto": "Based on Art. 7, I of LGPD, on our website, in the \"contact\" section, we collect some personal information to identify the requester, thus providing personalized service, responding to requests and information inquiries, processing job applications of candidates or their hiring, and managing the relationship with the requester. All collected information is considered confidential and will be treated only for the purposes for which they are intended."}, {"titulo": "3.2 Online store", "texto": "Based on Art. 7, V of LGPD, when necessary for the execution of a contract, we request personal data such as CPF, full name, full address, phone, and e-mail. The purpose of the data collection is strictly necessary for generating a product sales invoice and for sending it to the customer. We use a partner to host the online store, and their privacy policy is available at the link below:\n\n[PRIVACY POLICY Tray](https://images.tcdn.com.br/static_inst/site/vendedor/tray-cdn/uploads/Pol%C3%ADtica-de-Privacidade-Grupo-Locaweb_Tray.pdf)"}, {"titulo": "3.3 Direct contact via phone/ WhatsApp/ E-mail", "texto": "Based on Article 7, V of the LGPD, when contacting us directly through our customer service channels, we may request some personal information in order to identify the User, provide personalized service, respond to requests and information inquiries, as well as carry out the Post-Sales / Customer Service process."}, {"titulo": "3.4 Direct contact in person/physically", "texto": "Based on Article 7 of the LGPD, when contacting company representatives directly, whether from the Human Resources department or other areas, we may request some personal information in order to identify the person, provide personalized service, respond to requests and information inquiries, and may or may not generate contracts, whether for work or other types."}]}, {"titulo": "4. STORAGE AND SECURITY OF DATA", "texto": "The collected data is stored in a secure and controlled environment in accordance with Alumbra's Information Security Policy based on ISO 27001 / 27002, and may be kept indefinitely, for reasons provided by Law, by court decision, for accountability purposes to Federal, State and Municipal Public Administration agencies, as well as trade associations, professional organizations, regulatory agencies or for other legitimate interests of Alumbra Produtos Elétricos e Eletrônicos Ltda."}, {"titulo": "5. ACCESS AND CONTROL OF YOUR PERSONAL DATA (DATA SUBJECT)", "texto": "Alumbra Produtos Elétricos e Eletrônicos Ltda would like to ensure that you are fully aware of all your data protection rights. Every data subject has the right to request confirmation of the existence of processing, access a copy of their personal data, or correct their personal data, through Alumbra's LGPD Service Channel, available on the Alumbra website."}, {"titulo": "6. GENERAL PROVISIONS", "texto": "Alumbra Produtos Elétricos e Eletrônicos Ltda reserves the right to change the Privacy Policy at any time, according to its purpose or necessity, such as to comply with a Law or Regulation that has equivalent legal force.\n\nIn case of any doubt regarding the provisions of this Privacy Policy, please contact Alumbra through the LGPD Customer Support Channel available on our website:\n\nAlumbra's website: www.alumbra.com.br"}]}, "es": {"titulo": "Política de Privacidad", "secoes": [{"titulo": "1. POLÍTICA DE PRIVACIDAD", "texto": "Alumbra Produtos Elétricos e Eletrônicos Ltda, persona jurídica de derecho privado, inscrita en el CNPJ/MF bajo el nº 59.114.777/0001-20, con sede en la Rua Guimarães Rosa, 450, Jardim Continental, São Bernardo do Campo/SP, CEP. 09851-380, respeta y valora la privacidad de todos, por este motivo presenta en este documento su Política de Privacidad, describiendo los tipos de informaciones personales que pueden ser recolectados en nuestros sistemas y el tratamiento aplicado a ellos, conforme a la Ley General de Protección de Datos - 13.709/2018 - LGPD."}, {"titulo": "2. SOBRE LOS DATOS", "texto": "El dato personal puede ser definido como cualquier dato relacionado con la persona natural identificada o identificable (artículo 5º, I, de la Ley 13.709/2018), como por ejemplo: nombre, CPF, RG, direcciones, teléfono, etc."}, {"titulo": "3. TUS DATOS PERSONALES Y CÓMO LOS UTILIZAMOS", "texto": "Los datos personales son recolectados en nuestro sitio web con el consentimiento del TITULAR DE LOS DATOS o en nuestros canales de atención (teléfono, WhatsApp y correo electrónico) o también, personalmente/físicamente (Contratos, Términos, entrega de Curriculum, Propuestas de Trabajo, Ficha de Admisión, entrega de copias de documentos para fines de admisión, etc.), pudiendo ser enriquecidos posteriormente.", "subsecoes": [{"titulo": "3.1 Sitio web", "texto": "Con base en el Art. 7º , I de la LGPD, en nuestro sitio web en la sección de \"contacto\" recolectamos algunas informaciones personales con la finalidad de identificar al solicitante, de esa forma, proveer atención personalizada, responder a solicitudes y pedidos de informaciones, procesar candidaturas de empleos de los candidatos o su contratación y para gestión de relación con el solicitante. Toda la información recolectada es considerada confidencial y será tratada solamente para las finalidades a las que se destinan."}, {"titulo": "3.2 Tienda en línea", "texto": "Con base en el Art. 7º, V de la LGPD, cuando sea necesario para la ejecución del contrato, solicitamos datos personales como CPF, nombre completo, dirección completa, teléfono y correo electrónico. La finalidad de la recopilación de datos es estrictamente necesaria para la generación de la factura de venta del producto y para su envío al cliente. Utilizamos un socio para alojar la tienda en línea y su política de privacidad se encuentra en el siguiente enlace:\n\n[Política de privacidad de Tray](https://images.tcdn.com.br/static_inst/site/vendedor/tray-cdn/uploads/Pol%C3%ADtica-de-Privacidade-Grupo-Locaweb_Tray.pdf)"}, {"titulo": "3.3 Contacto directo por teléfono/WhatsApp/correo electrónico", "texto": "Con base en el Art. 7º, V de la LGPD, al contactarnos directamente a través de nuestros canales de atención, podemos solicitar algunos datos personales con el fin de identificar al usuario, proporcionar atención personalizada, responder a solicitudes y solicitudes de información, así como llevar a cabo el proceso de posventa/atención al cliente."}, {"titulo": "3.4 Contacto directo en persona / físicamente", "texto": "En base al artículo 7 de la LGPD, al contactar directamente con representantes de la empresa, ya sea del área de Recursos Humanos u otras áreas, para la atención podemos solicitar cierta información personal con el fin de identificar a la persona, brindar atención personalizada, responder a solicitudes y pedidos de información, y pueden o no generar contratos, ya sea de trabajo o de otros tipos."}]}, {"titulo": "4. ALMACENAMIENTO Y SEGURIDAD DE DATOS", "texto": "Los datos recopilados se almacenan en un entorno seguro y controlado de acuerdo con la Política de Seguridad de la Información de Alumbra basada en ISO 27001/27002, y pueden mantenerse por un tiempo indefinido por motivos previstos por ley, por decisión judicial, para fines de rendición de cuentas a las autoridades públicas federales, estatales y municipales, así como entidades de clase, asociaciones, órganos de control o por otros intereses legítimos de Alumbra Produtos Elétricos e Eletrônicos Ltda."}, {"titulo": "5. ACCESO Y CONTROL DE SUS DATOS PERSONALES (TITULAR DE LOS DATOS)", "texto": "Alumbra Produtos Elétricos e Eletrônicos Ltda desea garantizar que tenga pleno conocimiento de todos sus derechos de protección de datos. Todo titular de datos puede solicitar la confirmación de la existencia de tratamiento, acceso a copias de sus datos personales, o la corrección de sus datos personales, a través del Canal de Atención de LGPD de Alumbra, disponible en el sitio web de Alumbra."}, {"titulo": "6. DISPOSICIONES GENERALES", "texto": "Alumbra Produtos Elétricos e Eletrônicos Ltda se reserva el derecho de modificar la Política de Privacidad en cualquier momento, según la finalidad o necesidad, para la adecuación y conformidad con la disposición de la Ley o Norma que tenga fuerza jurídica equivalente.\n\nEn caso de cualquier duda con respecto a las disposiciones de esta Política de Privacidad, comuníquese con Alumbra a través del Canal de Atención de LGPD disponible en nuestro sitio web:\n\nSitio web de Alumbra: www.alumbra.com.br"}]}}};
    const NOMES={pt:'Português',en:'English',es:'Español'}, LANG={pt:'pt-BR',en:'en',es:'es'};
    let lg=((navigator.language||'pt').slice(0,2)); if(!NOMES[lg]) lg='pt';
    const esc=s=>String(s==null?'':s).replace(/[&<>"]/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]));
    const linka=s=>s.replace(/\[([^\]]+)\]\((https:\/\/[^\s)]+)\)/g,(m,t,u)=>'<a href="'+u+'" target="_blank" rel="noopener noreferrer">'+t+'</a>').replace(/(^|[\s>(])(www\.[a-z0-9.-]+\.[a-z]{2,})/gi,(m,a,u)=>a+'<a href="https://'+u+'" target="_blank" rel="noopener noreferrer">'+u+'</a>');
    const paras=x=>String(x||'').split(/\n{2,}/).filter(p=>p.trim()).map(p=>'<p>'+linka(esc(p.trim()).replace(/\n/g,'<br>'))+'</p>').join('');
    const conf=()=>{ const c=(window.ALUMBRA&&ALUMBRA.config&&ALUMBRA.config.site&&ALUMBRA.config.site.privacidade)||null; return (c&&c.idiomas&&c.idiomas.pt)?c:PADRAO; };
    function render(){
      const corpo=document.getElementById('privCorpo'), ids=document.getElementById('privIdiomas'), tit=document.getElementById('privTitulo'); if(!corpo) return;
      { const rl=window.__rotaAtual&&window.__rotaAtual().lang; if(rl&&NOMES[rl]&&window.__lgKey!==location.pathname){ lg=rl; window.__lgKey=location.pathname; } }
      const c=conf(), langs=Object.keys(NOMES).filter(k=>c.idiomas[k]); if(!c.idiomas[lg]) lg='pt';
      if(c.ativo===false){ tit.textContent='Política de Privacidade'; ids.innerHTML=''; corpo.innerHTML='<p>Esta página não está disponível no momento.</p>'; return; }
      const i=c.idiomas[lg]; tit.textContent=i.titulo; corpo.setAttribute('lang',LANG[lg]); document.title=i.titulo+' – Alumbra';
      ids.innerHTML=langs.length>1?langs.map(k=>'<button type="button" data-priv-lang="'+k+'" aria-pressed="'+(k===lg)+'" lang="'+LANG[k]+'">'+NOMES[k]+'</button>').join(''):'';
      corpo.innerHTML=(i.secoes||[]).map(s=>'<section><h2>'+esc(s.titulo)+'</h2>'+paras(s.texto)+(s.subsecoes||[]).map(b=>'<h3>'+esc(b.titulo)+'</h3>'+paras(b.texto)).join('')+'</section>').join('');
    }
    window.__renderPriv=render;
    document.addEventListener('click',e=>{ const b=e.target.closest('[data-priv-lang]'); if(b){ lg=b.dataset.privLang; { const bs=document.documentElement.dataset.base; if(bs){ const pp={pt:'politica-privacidade-alumbra',es:'politica-privacidad-alumbra',en:'policy-privacy-alumbra'}[lg]; history.replaceState({},'',bs+pp+'/'); window.__lgKey=location.pathname; } } render(); } });
    const tenta=()=>{ if(window.ALUMBRA&&ALUMBRA.setConfig&&!ALUMBRA.__priv){ const s=ALUMBRA.setConfig; ALUMBRA.setConfig=function(x){ const r=s.call(this,x); if(window.__ehPagina('privacidade')) render(); return r; }; ALUMBRA.__priv=true; } };
    tenta(); if(window.__ehPagina('privacidade')) render(); setTimeout(()=>{ tenta(); if(window.__ehPagina('privacidade')) render(); },600);
  })();

  /* ---------- Rodapé legal: sem a frase de conceito (oculta, editável no gerenciador) e links centralizados ---------- */
  (function(){
    let ag=false;
    function ajusta(){ ag=false; const s=document.querySelector('.legal > span:first-child'); if(s) s.hidden=!s.textContent.replace(/[\u200b\s]/g,''); const sub=document.querySelector('.foot-sub'); if(sub) sub.hidden=!sub.textContent.replace(/[\u200b\s]/g,''); }
    const agenda=()=>{ if(!ag){ ag=true; requestAnimationFrame(ajusta); } };
    new MutationObserver(agenda).observe(document.body,{childList:true,subtree:true,characterData:true}); agenda(); setTimeout(agenda,600);
  })();

  /* ---------- Níveis de título sem saltos (acessibilidade): ajusta aria-level dos títulos da página visível ---------- */
  (function(){
    let ag=false;
    function ajusta(){
      ag=false; const pg=document.querySelector('[data-page]:not([hidden])'); const lista=[...(pg?pg.querySelectorAll('h1,h2,h3,h4,h5,h6'):[]),...document.querySelectorAll('footer h1,footer h2,footer h3,footer h4')];
      let prev=0; lista.forEach(h=>{ if(h.closest('[hidden]')) return; const n=+(h.getAttribute('aria-level')||h.tagName[1]); if(prev&&n>prev+1){ h.setAttribute('role','heading'); h.setAttribute('aria-level',String(prev+1)); prev=prev+1; } else prev=n; });
    }
    const agenda=()=>{ if(!ag){ ag=true; setTimeout(ajusta,60); } };
    addEventListener('hashchange',agenda); new MutationObserver(agenda).observe(document.body,{childList:true,subtree:true}); agenda();
  })();
