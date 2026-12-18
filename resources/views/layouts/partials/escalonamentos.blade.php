{{-- Escalonamento da Manutenção (pedido do usuário em 18/12/2026, prévia aprovada): quadro FIXO no topo de todas as
     páginas para o Gestor de Manutenção e o Diretor Industrial, com "Ciente" e "Abrir", enquanto houver aviso em aberto
     sem o "Ciente" da pessoa. Atualiza a cada 30 s (rota os.escalonamentos); também entra no sino.
     Regra única: App\Services\Manutencao\EscalonamentoManutencao; JS: public/oee/js/escalonamento.js. --}}
@php($alertasEscalonamento = rescue(fn () => app(\App\Services\Manutencao\EscalonamentoManutencao::class)->alertasPara(auth()->user()), [], false))
<section class="escal-quadro" data-escalonamentos data-url="{{ route('os.escalonamentos') }}"
         data-ciente="{{ route('os.escalonamentos.ciente', ['escalonamento' => 0]) }}" data-csrf="{{ csrf_token() }}"
         aria-label="Alertas de escalonamento da Manutenção" aria-live="polite" @if (! $alertasEscalonamento) hidden @endif>
  <ul class="escal-lista" data-escalonamentos-lista>
    @foreach ($alertasEscalonamento as $a)
      <li class="escal-item {{ $a['nivel'] === 'diretor' ? 'escal-diretor' : '' }}" data-escalonamento-id="{{ $a['id'] }}">
        <span class="escal-icone" aria-hidden="true">{{ $a['nivel'] === 'diretor' ? '!' : '⏱' }}</span>
        <div class="escal-texto">
          <strong>{{ $a['titulo'] }}</strong> <span class="escal-limite">({{ $a['limite'] }})</span>
          <small>{{ $a['texto'] }}</small>
        </div>
        <div class="escal-acoes">
          <button type="button" class="botao pequeno" data-escalonamento-ciente>Ciente</button>
          @if ($a['url'])<a class="botao pequeno secundario" href="{{ $a['url'] }}">Abrir</a>@endif
        </div>
      </li>
    @endforeach
  </ul>
</section>
<script src="{{ asset('oee/js/escalonamento.js') }}?v={{ @filemtime(public_path('oee/js/escalonamento.js')) }}" defer></script>
