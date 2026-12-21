{{-- Cartão animado da postagem "Cegonha" no Integra (21/12/2026, no molde do antigo post da Intranet): fundo verde de
     bolinhas, a cegonha batendo as asas com a trouxinha balançando, nuvens, corações subindo, a faixa "Olá, eu sou o…",
     a foto do bebê emoldurada e os quadros Nascimento e Pai/Mãe + setor. Cores do menino (lilás) ou da menina (rosa).
     Animações paradas com prefers-reduced-motion. Parâmetros: $cegonha (App\Models\Integra\Cegonha, com usuario),
     $foto (src da primeira imagem da postagem ou null) e opcional $post. --}}
@php
  $nomeBebe = $cegonha->nome_bebe ?: 'bebê';
  $nascimento = app(\App\Services\Integra\CegonhaIntegra::class)->nascimento($cegonha);
  $responsavel = $cegonha->nomeResponsavel();
  $ano = $cegonha->nascimento ? $cegonha->nascimento->year : now()->year;
  $papai = $cegonha->parentesco === 'mae' ? 'à mamãe' : 'ao papai';
  $rotulo = 'Cegonha: '.($cegonha->menina() ? 'chegou a ' : 'chegou o ').$nomeBebe
    .($nascimento ? ', nascid'.$cegonha->artigo().' em '.$nascimento : '')
    .($responsavel ? '. '.$cegonha->rotuloParentesco().': '.$responsavel : '').($cegonha->setor ? ', setor '.$cegonha->setor : '').'.';
@endphp
<div @class(['cegonha-post', 'menina' => $cegonha->menina(), 'menino' => ! $cegonha->menina()]) role="group" aria-label="{{ $rotulo }}">
  <span class="cegonha-coracoes" aria-hidden="true">@foreach (['♥', '✦', '♥', '★', '♥', '✦', '♥', '★', '♥', '✦', '♥', '★'] as $s)<i>{{ $s }}</i>@endforeach</span>

  <header class="cegonha-topo">
    <div class="cegonha-marca">
      <p class="cegonha-titulo">Cegonha</p>
      <p class="cegonha-sub"><img src="{{ asset('oee/img/alumbra-icone.svg') }}" alt="" width="16" height="16"> Alumbra • {{ $ano }}</p>
    </div>
    <div class="cegonha-ceu" aria-hidden="true">
      <span class="cegonha-nuvem n1"></span><span class="cegonha-nuvem n2"></span><span class="cegonha-nuvem n3"></span>
      <svg class="cegonha-ave" viewBox="0 0 215 150" focusable="false">
        {{-- trouxinha pendurada no bico (balança) --}}
        <g class="ce-trouxa">
          <path class="ce-pano-fio" d="M189 37 C191 46 190 54 188 62"/>
          <path class="ce-pano" d="M178 60 Q188 52 198 60 L192 70 L184 70 Z"/>
          <ellipse class="ce-pano" cx="188" cy="92" rx="19" ry="21"/>
          <path class="ce-pano-dobra" d="M171 86 Q188 98 205 86"/>
          <circle class="ce-rosto" cx="188" cy="82" r="8.5"/>
          <path class="ce-olho-fechado" d="M183.5 81 q1.6 1.6 3.2 0 M189.3 81 q1.6 1.6 3.2 0"/>
          <circle class="ce-bochecha" cx="183.5" cy="85" r="1.6"/><circle class="ce-bochecha" cx="192.5" cy="85" r="1.6"/>
        </g>
        {{-- pernas --}}
        <path class="ce-perna" d="M78 66 L38 82 M82 68 L42 88"/>
        {{-- asa de trás --}}
        <g class="ce-asa-tras"><path class="ce-corpo-sombra" d="M100 50 C88 28 74 14 56 8 C64 24 72 40 86 54 Z"/></g>
        {{-- cauda --}}
        <path class="ce-ponta" d="M58 58 L40 52 L46 60 L38 64 L58 64 Z"/>
        {{-- corpo --}}
        <ellipse class="ce-corpo" cx="90" cy="58" rx="36" ry="15" transform="rotate(-8 90 58)"/>
        {{-- pescoço e cabeça --}}
        <path class="ce-pescoco" d="M118 50 C132 44 140 36 152 30"/>
        <circle class="ce-corpo" cx="160" cy="28" r="10"/>
        <circle class="ce-olho" cx="163" cy="25.5" r="1.7"/>
        <path class="ce-bico" d="M168 26 L198 36 L168 32 Z"/>
        {{-- asa da frente (bate) --}}
        <g class="ce-asa">
          <path class="ce-corpo" d="M96 52 C86 30 70 12 48 4 C54 22 64 40 80 56 Z"/>
          <path class="ce-ponta" d="M48 4 C52 12 56 18 62 24 L56 26 C52 20 49 12 48 4 Z M62 24 C66 30 70 34 74 38 L68 40 C64 36 60 30 58 26 Z"/>
        </g>
      </svg>
    </div>
  </header>

  <p class="cegonha-faixa"><span>Olá, eu sou {{ $cegonha->artigo() }} {{ $nomeBebe }}!</span></p>

  <div class="cegonha-moldura" @if ($foto) data-ampliar-grupo @endif>
    @if ($foto)
      <img src="{{ $foto }}" alt="Foto de {{ $nomeBebe }}" loading="lazy" decoding="async" data-ampliar tabindex="0" title="Clique para ampliar">
    @else
      <span class="cegonha-sem-foto" aria-hidden="true">👶</span>
    @endif
    <span class="cegonha-brilho b1" aria-hidden="true"></span><span class="cegonha-brilho b2" aria-hidden="true"></span>
  </div>

  <ul class="cegonha-info">
    <li style="--atraso: 150ms"><span>Nascimento:</span><strong>{{ $nascimento ?? '—' }}</strong></li>
    <li style="--atraso: 300ms">
      <span>{{ $cegonha->rotuloParentesco() }}: <strong>{{ $responsavel ?? '—' }}</strong></span>
      @if ($cegonha->setor)<span>Setor: <strong>{{ $cegonha->setor }}</strong></span>@endif
    </li>
  </ul>

  <p class="cegonha-mensagem">Seja muito bem-{{ $cegonha->menina() ? 'vinda' : 'vindo' }}, {{ $nomeBebe }}!
    @if ($responsavel) Parabéns {{ $papai }} {{ $responsavel }} e a toda a família. @endif Deixe o seu recado 💚</p>
</div>
