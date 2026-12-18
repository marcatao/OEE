{{-- Gestão das opções de prato (só quem gerencia o cardápio; pedido do usuário em 17/12/2026): resumo do que os
     solicitantes veem em cada dia da semana, as opções (dias em pílulas, abre os checks) e a inclusão. Os formulários
     guardam a posição da página e as opções abertas ([data-manter-posicao], componentes.js 13). --}}
@php
  $cs = \App\Services\Cardapio\CardapioSemanal::class;
@endphp
@php
  $ativasGestao = $todasOpcoes->where('ativo', true)->count();
  $desativadasGestao = $todasOpcoes->count() - $ativasGestao;
@endphp
{{-- Bloco recolhido por padrão (pedido do usuário em 17/12/2026); abre sozinho com erro de opção e volta aberto depois
     de salvar (data-manter-aberto). As opções são um acordeão: abrir uma fecha a outra ([data-acordeao], componentes.js 13). --}}
<section class="cartao nao-imprimir" id="opcoes-light" aria-labelledby="opcoes-titulo">
<details class="cardapio-gestao" data-manter-aberto="gestao-opcoes" @if ($errors->has('dias') || $errors->has('nome')) open @endif>
  <summary>
    <h2 id="opcoes-titulo">Opções de prato <span class="etiqueta">Gestão do cardápio</span></h2>
    <span class="suave cardapio-gestao-resumo">{{ $ativasGestao }} {{ $ativasGestao === 1 ? 'ativa' : 'ativas' }}@if ($desativadasGestao) · {{ $desativadasGestao }} {{ $desativadasGestao === 1 ? 'desativada' : 'desativadas' }}@endif</span>
  </summary>
  <p class="suave">Cada opção aparece para pedir só nos dias marcados. Clique na opção para mudar os dias.
    <strong>Desativar</strong> pausa a opção sem perder os dias; <strong>Excluir</strong> tira da lista (os pedidos já feitos continuam valendo).</p>

  <h3 class="cardapio-subtitulo">O que os solicitantes veem em cada dia</h3>
  <ol class="cardapio-resumo-dias" aria-label="Opções visíveis para os solicitantes em cada dia desta semana">
    @foreach ($semanaGestao as $d)
      <li @class(['hoje' => $d['hoje'], 'passado' => ! $d['aberto'] && ! $d['hoje'], 'vazio' => $d['opcoes']->isEmpty()])>
        <div class="cardapio-resumo-dia-cabeca">
          <strong>{{ $cs::DIAS_NOMES[$d['data']->dayOfWeekIso] }}</strong>
          <span class="suave">{{ $d['data']->format('d/m') }}</span>
          @if ($d['hoje'])<span class="etiqueta cardapio-resumo-hoje">Hoje</span>@endif
        </div>
        @if ($d['opcoes']->isEmpty())
          {{-- Domingo sem opção não aparece; segunda a sábado aparecem com o aviso vermelho (18/12/2026). --}}
          <p class="suave">{{ $d['data']->dayOfWeekIso === 7 ? 'Nenhuma opção: o dia não aparece.' : 'Nenhuma opção: aparece "Sem opção disponível neste dia".' }}</p>
        @else
          <ul>
            @foreach ($d['opcoes'] as $o)
              <li title="{{ $o->nome }}">{{ $o->nome }}</li>
            @endforeach
          </ul>
        @endif
      </li>
    @endforeach
  </ol>

  <h3 class="cardapio-subtitulo">Opções</h3>
  <ul class="cardapio-opcoes">
    @foreach ($todasOpcoes as $o)
      @php($diasDaOpcao = $o->dias())
      <li id="opcao-{{ $o->id }}" @class(['inativa' => ! $o->ativo])>
        <details class="cardapio-opcao" name="cardapio-opcao" data-acordeao="cardapio-opcao" data-manter-aberto="opcao-{{ $o->id }}"
                 @if ($errors->hasAny(['dias', 'hora_limite']) && (int) old('opcao_dias') === (int) $o->id) open @endif>
          <summary>
            <span class="cardapio-opcao-nome">{{ $o->nome }} @unless ($o->ativo)<span class="etiqueta">Desativada</span>@endunless</span>
            <span class="cardapio-opcao-dias" aria-label="Dias: {{ $cs::textoDias($diasDaOpcao) }}">
              @foreach ($cs::DIAS_CURTOS as $iso => $curto)
                <span @class(['cardapio-chip-dia', 'marcado' => in_array($iso, $diasDaOpcao, true)]) aria-hidden="true">{{ $curto }}</span>
              @endforeach
            </span>
            <span @class(['cardapio-prazo-pilula', 'premium' => $o->premium])>{{ $o->premium ? 'Premium · sexta, até '.$o->horaLimite().' de quinta' : 'até '.$o->horaLimite().' do dia' }}</span>
          </summary>
          <form method="post" action="{{ route('cardapio.opcoes.dias', $o) }}" class="cardapio-opcao-form">
            @csrf @method('PATCH')
            <input type="hidden" name="opcao_dias" value="{{ $o->id }}">
            @include('cardapio._checks-dias', ['legenda' => 'Dias em que "'.$o->nome.'" é servido', 'marcados' => $o->diasMarcados(), 'desligado' => $o->premium])
            @include('cardapio._prazo-opcao', ['opcao' => $o])
            <button class="botao pequeno" type="submit">Salvar</button>
          </form>
        </details>
        <div class="cardapio-opcao-acoes">
          <form method="post" action="{{ route('cardapio.opcoes.alternar', $o) }}">
            @csrf @method('PATCH')
            <button class="botao secundario pequeno" type="submit">{{ $o->ativo ? 'Desativar' : 'Reativar' }}</button>
          </form>
          <form method="post" action="{{ route('cardapio.opcoes.excluir', $o) }}"
                data-confirmar-envio="Excluir a opção &quot;{{ $o->nome }}&quot;? Ela sai da lista e não pode mais ser pedida (os pedidos já feitos continuam valendo).">
            @csrf @method('DELETE')
            <button class="botao perigo pequeno" type="submit">Excluir</button>
          </form>
        </div>
      </li>
    @endforeach
  </ul>

  <form method="post" action="{{ route('cardapio.opcoes.criar') }}" class="cardapio-nova-opcao">
    @csrf
    <input type="hidden" name="dias_enviados" value="1">
    <div class="cardapio-nova-opcao-linha">
      <label class="visualmente-oculto" for="nova-opcao">Nova opção</label>
      <input type="text" id="nova-opcao" name="nome" maxlength="100" required placeholder="Nova opção (ex.: Peixe grelhado)" data-rotulo="Nova opção"
             value="{{ old('opcao_dias') ? '' : old('nome') }}">
      <button class="botao" type="submit">@include('layouts.partials.icone', ['nome' => 'mais']) Incluir</button>
    </div>
    @include('cardapio._checks-dias', ['legenda' => 'Servida em',
      'marcados' => old('opcao_dias') || ! old('dias_enviados') ? \App\Models\Cardapio\OpcaoLight::TODOS_OS_DIAS : array_map('intval', (array) old('dias', []))])
    @include('cardapio._prazo-opcao', ['opcao' => null])
  </form>
</details>
</section>
