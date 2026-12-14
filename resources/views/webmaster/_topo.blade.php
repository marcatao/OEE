{{-- Topo das telas do Webmaster: título da página do site, explicação, "Ver no site" e as abas da página.
     Parâmetros: titulo, texto, icone, site (endereço da página no site), abas = [['rota', 'rotulo', 'ativo' (bool), 'numero' (opcional)]],
     acao (opcional: ['rota', 'rotulo', 'icone']). --}}
<section class="cartao wm-topo" aria-labelledby="wm-titulo">
  <div class="wm-topo-linha">
    <div class="wm-topo-texto">
      <span class="wm-topo-icone">@include('layouts.partials.icone', ['nome' => $icone])</span>
      <div>
        <p class="wm-topo-modulo">Webmaster · página do site</p>
        <h1 id="wm-titulo">{{ $titulo }}</h1>
        <p class="suave">{{ $texto }}</p>
      </div>
    </div>
    <div class="acoes wm-topo-acoes">
      @if (! empty($acao))
        <a class="botao" href="{{ route($acao['rota']) }}">@include('layouts.partials.icone', ['nome' => $acao['icone'] ?? 'mais']) {{ $acao['rotulo'] }}</a>
      @endif
      <a class="botao secundario" href="{{ $site }}" target="_blank" rel="noopener">@include('layouts.partials.icone', ['nome' => 'globo']) Ver no site</a>
    </div>
  </div>
  <nav class="wm-abas" aria-label="Seções de {{ $titulo }}">
    @foreach ($abas as $aba)
      <a href="{{ route($aba['rota']) }}" @if ($aba['ativo']) aria-current="page" @endif>
        {{ $aba['rotulo'] }}@if (! empty($aba['numero']))<span class="wm-aba-numero">{{ $aba['numero'] }}</span>@endif
      </a>
    @endforeach
  </nav>
</section>
