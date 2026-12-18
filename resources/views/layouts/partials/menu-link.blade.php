{{-- Link do menu lateral. Parâmetros: rota, rotulo, icone, ativo (padrão de nome de rota para destacar) e, opcional,
     favoritavel (padrão true): a estrela ao lado leva a tela para "Meus favoritos" (16/12/2026, FavoritosMenu).
     params (18/12/2026, opcional): parâmetros do endereço — nos blocos de unidade ['unidade' => …]; o item fica
     destacado só no bloco da unidade da tela aberta (ModuloAtual::unidadeMenu). --}}
@php($params = $params ?? [])
@php($ehAtivo = request()->routeIs($ativo ?? $rota) && (($params['unidade'] ?? null) === \App\Support\ModuloAtual::unidadeMenu()))
@if ($favoritavel ?? true)
  @php($favorito = in_array($rota, app(\App\Services\Menu\FavoritosMenu::class)->rotas(auth()->user()), true))
  <div class="menu-link" data-rota="{{ $rota }}">
    <a href="{{ route($rota, $params) }}" title="{{ $rotulo }}" @class(['ativo' => $ehAtivo]) @if ($ehAtivo) aria-current="page" @endif>
      @include('layouts.partials.icone', ['nome' => $icone])<span class="menu-rotulo">{{ $rotulo }}</span>
    </a>
    <button type="button" class="menu-favoritar" data-favoritar="{{ $rota }}" aria-pressed="{{ $favorito ? 'true' : 'false' }}"
            aria-label="{{ $favorito ? 'Tirar '.$rotulo.' dos favoritos' : 'Colocar '.$rotulo.' nos favoritos' }}"
            title="{{ $favorito ? 'Tirar dos favoritos' : 'Colocar nos favoritos' }}">
      <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M12 3.6l2.6 5.3 5.8.8-4.2 4.1 1 5.8L12 16.9l-5.2 2.7 1-5.8-4.2-4.1 5.8-.8z"/></svg>
    </button>
  </div>
@else
  <a href="{{ route($rota, $params) }}" title="{{ $rotulo }}" @class(['ativo' => $ehAtivo]) @if ($ehAtivo) aria-current="page" @endif>
    @include('layouts.partials.icone', ['nome' => $icone])<span class="menu-rotulo">{{ $rotulo }}</span>
  </a>
@endif
