{{-- Um item do sino (21/12/2026). A MESMA marcação é montada pelo navegador em public/oee/js/componentes.js
     (desenharItem): mudou aqui, mude lá. Parâmetros: $n (item de NotificacoesUsuario::para) e $i (posição). --}}
<li @class(['notificacao-item', 'urgente' => $n['urgente']]) data-notificacao-id="{{ $n['id'] }}" style="--i: {{ min($i, 12) }}">
  <a href="{{ $n['url'] }}">
    <span @class(['notificacao-avatar', 'sem-pessoa' => ! $n['pessoa']]) aria-hidden="true">
      @if ($n['pessoa'] && $n['pessoa']['foto'])
        <img src="{{ $n['pessoa']['foto'] }}" alt="" loading="lazy">
      @elseif ($n['pessoa'])
        <span class="notificacao-iniciais">{{ $n['pessoa']['iniciais'] }}</span>
      @else
        <span class="notificacao-iniciais">{{ $n['selo'] }}</span>
      @endif
      @if ($n['pessoa'])<span class="notificacao-selo">{{ $n['selo'] }}</span>@endif
    </span>
    <span class="notificacao-corpo">
      <strong>{{ $n['titulo'] }}</strong>
      <span class="notificacao-texto">{{ $n['texto'] }}</span>
      @if ($n['quando_texto'])
        <time class="notificacao-quando" datetime="{{ $n['quando'] }}">{{ str_replace(' ', ' às ', $n['quando_texto']) }}</time>
      @endif
    </span>
  </a>
  <button type="button" class="notificacoes-excluir" data-notificacao-excluir aria-label="Excluir a notificação: {{ $n['titulo'] }}" title="Excluir">&times;</button>
</li>
