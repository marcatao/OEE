<header class="portaria-veiculo-cabecalho">
  <img src="{{ route('portaria.frotas.foto', $v->ID) }}" alt="" class="portaria-foto pequena" loading="lazy" onerror="this.replaceWith(Object.assign(document.createElement('span'), {className: 'portaria-foto pequena portaria-sem-foto'}))">
  <div><strong>{{ $v->NOME }}</strong><br><span class="placa">{{ $v->PLACA }}</span></div>
</header>
