@extends('layouts.portal')

@section('titulo', 'Cardápio')

@section('conteudo')
{{-- Cardápio (pedido do usuário em 12/12/2026): o cardápio da semana (imagem) para todos, os pedidos de prato de cada dia da
     semana (cada dia fecha às 08:30 do próprio dia) e, para quem publica no Integra, a troca da imagem, a lista de pedidos do dia e as opções. --}}
<div class="cardapio">
  <section class="cartao cardapio-semana" aria-labelledby="cardapio-titulo">
    <div class="titulo-com-acao">
      <div>
        <h1 id="cardapio-titulo">Cardápio da semana</h1>
        @if ($atual)
          <p class="suave">Semana de {{ $atual->periodo() }}
            @if ($atual->postadoPor) · postado por {{ $atual->postadoPor->nome }}@endif
            · @dataHora($atual->criado_em)</p>
        @endif
      </div>
      @if ($atual?->id_post)
        <a class="botao secundario" href="{{ route('integra.show', $atual->id_post) }}">Ver no Integra</a>
      @endif
    </div>

    @if ($atual)
      @if ($atual->observacao)<p class="cardapio-observacao">{{ $atual->observacao }}</p>@endif
      <figure class="cardapio-imagem">
        <img src="{{ route('cardapio.imagem', $atual) }}" alt="Cardápio da semana de {{ $atual->periodo() }}" data-ampliar
             title="Clique para ampliar">
      </figure>
    @else
      <div class="vazio cardapio-vazio">
        @include('layouts.partials.icone', ['nome' => 'cardapio'])
        <p>O cardápio desta semana ainda não foi publicado.</p>
      </div>
    @endif

    @if ($gerencia)
      <details class="cardapio-trocar" @if ($errors->has('imagem') || $errors->has('semana') || ! $atual) open @endif>
        <summary class="botao">@include('layouts.partials.icone', ['nome' => 'camera']) {{ $atual ? 'Trocar o cardápio' : 'Publicar o cardápio' }}</summary>
        <form method="post" action="{{ route('cardapio.trocar') }}" enctype="multipart/form-data" class="cardapio-form"
              data-confirmar-envio="Publicar este cardápio? Ele aparece para todos e vira uma postagem no Integra.">
          @csrf
          <label>Imagem do cardápio
            <input type="file" name="imagem" accept="image/jpeg,image/png,image/gif,image/webp" required data-rotulo="Imagem do cardápio">
          </label>
          <label>Semana (qualquer dia dela)
            <input type="date" name="semana" value="{{ old('semana', $semanaPadrao) }}" required>
          </label>
          <label class="cardapio-form-largo">Observação (opcional)
            <input type="text" name="observacao" maxlength="500" value="{{ old('observacao') }}" placeholder="Ex.: sexta-feira tem feijoada">
          </label>
          <p class="suave cardapio-form-largo">Ao publicar, o cardápio novo aparece para todos aqui e uma postagem <strong>Cardápio</strong>
            vai para o Integra (público Todos): todo mundo recebe o aviso no sino. Você recebe os pedidos de prato.</p>
          <div class="acoes cardapio-form-largo"><button class="botao" type="submit">Publicar cardápio</button></div>
        </form>
      </details>
    @endif
  </section>

  <section class="cartao cardapio-light" id="pratos" aria-labelledby="light-titulo">
    <h2 id="light-titulo">Opções de prato</h2>
    <p class="suave">Escolha o seu prato para qualquer dia da semana. Cada dia fecha às <strong>{{ $horaLimite }}</strong>
      do próprio dia (hoje até as {{ $horaLimite }}, amanhã até as {{ $horaLimite }} de amanhã…). Até lá dá para trocar ou cancelar.</p>

    {{-- Só os dias com alguma opção servida (ou com pedido seu): cada opção vale nos dias marcados pelo gestor. --}}
    @if (empty($semana))
      <p class="suave">Nenhuma opção de prato disponível nesta semana.</p>
    @endif

    <ol class="cardapio-dias" aria-label="Dias da semana">
      @foreach ($semana as $d)
        @php
          $p = $d['pedido'];
          $nomeDia = \App\Services\Cardapio\CardapioSemanal::DIAS_NOMES[$d['data']->dayOfWeekIso];
          $doDia = old('dia') === $d['dia'];
        @endphp
        <li id="pedido-{{ $d['dia'] }}" @class(['cardapio-dia-pedido', 'hoje' => $d['hoje'], 'fechado' => ! $d['aberto'], 'com-pedido' => $p])>
          <div class="cardapio-dia-cabeca">
            <strong>{{ $nomeDia }}</strong>
            <span class="suave">{{ $d['data']->format('d/m') }}</span>
            @if ($d['hoje'])<span class="etiqueta">Hoje</span>@endif
            <small class="cardapio-dia-situacao">{{ $d['aberto'] ? 'Aberto até '.$horaLimite.($d['hoje'] ? '' : ' do dia') : 'Fechado' }}</small>
          </div>

          <div class="cardapio-dia-corpo">
            @if ($p)
              <p class="cardapio-meu-pedido" role="status">
                @include('layouts.partials.icone', ['nome' => 'check'])
                <span>Seu prato: <strong>{{ $p->opcao?->nome }}</strong>@if ($p->observacao) — {{ $p->observacao }}@endif</span>
              </p>
            @elseif (! $d['aberto'])
              <p class="suave cardapio-sem-pedido">Sem pedido.</p>
            @endif

            @if ($d['aberto'] && $d['opcoes']->isEmpty())
              <p class="suave cardapio-sem-pedido">Nenhuma opção servida neste dia.</p>
            @endif
            @if ($d['aberto'] && $d['opcoes']->isNotEmpty())
              <div class="cardapio-dia-acoes">
                <form method="post" action="{{ route('cardapio.light.pedir') }}" class="cardapio-pedido">
                  @csrf
                  <input type="hidden" name="dia" value="{{ $d['dia'] }}">
                  <label>Prato
                    <select name="opcao_id" required data-rotulo="Prato de {{ $nomeDia }}">
                      <option value="">Escolha…</option>
                      @foreach ($d['opcoes'] as $o)
                        <option value="{{ $o->id }}" @selected((int) ($doDia ? old('opcao_id') : ($p?->opcao_id ?? 0)) === (int) $o->id)>{{ $o->nome }}</option>
                      @endforeach
                    </select>
                  </label>
                  <label>Observação (opcional)
                    <input type="text" name="observacao" maxlength="{{ \App\Services\Cardapio\CardapioSemanal::OBSERVACAO_MAX }}"
                           value="{{ $doDia ? old('observacao') : ($p?->observacao ?? '') }}" placeholder="Ex.: sem cebola">
                  </label>
                  <button class="botao" type="submit">{{ $p ? 'Trocar' : 'Pedir' }}</button>
                </form>
                @if ($p)
                  <form method="post" action="{{ route('cardapio.light.cancelar') }}" data-confirmar-envio="Cancelar o seu prato de {{ $nomeDia }} ({{ $d['data']->format('d/m') }})?">
                    @csrf @method('DELETE')
                    <input type="hidden" name="dia" value="{{ $d['dia'] }}">
                    <button class="botao secundario" type="submit">Cancelar</button>
                  </form>
                @endif
              </div>
            @endif
          </div>
        </li>
      @endforeach
    </ol>
  </section>

  @if ($gerencia)
    <section class="cartao cardapio-lista" id="pedidos-light" aria-labelledby="lista-titulo">
      <div class="titulo-com-acao">
        <h2 id="lista-titulo">Pedidos de prato — {{ \Illuminate\Support\Carbon::parse($dia)->format('d/m/Y') }}</h2>
        <div class="acoes nao-imprimir">
          <form method="get" class="cardapio-dia">
            <label class="visualmente-oculto" for="cardapio-dia">Dia</label>
            <input type="date" id="cardapio-dia" name="dia" value="{{ $dia }}">
            <button class="botao secundario" type="submit">Ver</button>
          </form>
          <button class="botao secundario" type="button" data-imprimir>@include('layouts.partials.icone', ['nome' => 'imprimir']) Imprimir</button>
        </div>
      </div>
      @if ($pedidos->isEmpty())
        <p class="suave">Nenhum pedido neste dia.</p>
      @else
        <ul class="cardapio-resumo" aria-label="Quantidade por prato">
          <li><strong>{{ $pedidos->count() }}</strong> {{ $pedidos->count() === 1 ? 'pedido' : 'pedidos' }}</li>
          @foreach ($resumo as $nome => $qtd)
            <li><strong>{{ $qtd }}</strong> {{ $nome }}</li>
          @endforeach
        </ul>
        <div class="rolagem" tabindex="0" role="region" aria-label="Pedidos de prato">
          <table class="tabela">
            <thead><tr><th>Pessoa</th><th>Setor</th><th>Prato</th><th>Observação</th><th>Pedido às</th></tr></thead>
            <tbody>
              @foreach ($pedidos as $p)
                <tr>
                  <td>{{ $p->usuario?->nome }}</td>
                  <td>{{ $p->usuario?->departamento ?: ($p->usuario?->setor ?: '—') }}</td>
                  <td><strong>{{ $p->opcao?->nome }}</strong></td>
                  <td class="cardapio-quebra">{{ $p->observacao ?: '—' }}</td>
                  <td>{{ $p->atualizado_em ? \Illuminate\Support\Carbon::parse($p->atualizado_em, 'UTC')->setTimezone(config('oee.fuso_exibicao'))->format('H:i') : '—' }}</td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>
      @endif
    </section>

    <section class="cartao nao-imprimir" id="opcoes-light" aria-labelledby="opcoes-titulo">
      <h2 id="opcoes-titulo">Opções de prato</h2>
      <p class="suave">Cada opção aparece para pedir só nos dias marcados. Clique na opção para mudar os dias.
        <strong>Desativar</strong> pausa a opção sem perder os dias; <strong>Excluir</strong> tira da lista (os pedidos já feitos continuam valendo).</p>
      @php($diasCurtos = \App\Services\Cardapio\CardapioSemanal::DIAS_CURTOS)
      <ul class="cardapio-opcoes">
        @foreach ($todasOpcoes as $o)
          @php($diasDaOpcao = $o->dias())
          <li id="opcao-{{ $o->id }}" @class(['inativa' => ! $o->ativo])>
            <details class="cardapio-opcao" @if ($errors->has('dias') && (int) old('opcao_dias') === (int) $o->id) open @endif>
              <summary>
                <span class="cardapio-opcao-nome">{{ $o->nome }} @unless ($o->ativo)<span class="etiqueta">Desativada</span>@endunless</span>
                <span class="cardapio-opcao-dias" aria-label="Dias: {{ \App\Services\Cardapio\CardapioSemanal::textoDias($diasDaOpcao) }}">
                  @foreach ($diasCurtos as $iso => $curto)
                    <span @class(['cardapio-chip-dia', 'marcado' => in_array($iso, $diasDaOpcao, true)]) aria-hidden="true">{{ $curto }}</span>
                  @endforeach
                </span>
              </summary>
              <form method="post" action="{{ route('cardapio.opcoes.dias', $o) }}" class="cardapio-opcao-form">
                @csrf @method('PATCH')
                <input type="hidden" name="opcao_dias" value="{{ $o->id }}">
                <fieldset class="cardapio-checks-dias">
                  <legend>Dias em que "{{ $o->nome }}" é servido</legend>
                  @foreach (\App\Services\Cardapio\CardapioSemanal::DIAS_NOMES as $iso => $nomeDiaSemana)
                    <label><input type="checkbox" name="dias[]" value="{{ $iso }}" @checked(in_array($iso, $diasDaOpcao, true))> {{ $nomeDiaSemana }}</label>
                  @endforeach
                </fieldset>
                <button class="botao pequeno" type="submit">Salvar dias</button>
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
        <fieldset class="cardapio-checks-dias">
          <legend>Servida em</legend>
          @foreach (\App\Services\Cardapio\CardapioSemanal::DIAS_NOMES as $iso => $nomeDiaSemana)
            <label><input type="checkbox" name="dias[]" value="{{ $iso }}" @checked(old('opcao_dias') || ! old('dias_enviados') || in_array((string) $iso, (array) old('dias', []), true))> {{ $nomeDiaSemana }}</label>
          @endforeach
        </fieldset>
      </form>

      @if ($anteriores->isNotEmpty())
        <h3 class="cardapio-subtitulo">Cardápios anteriores</h3>
        <ul class="cardapio-anteriores">
          @foreach ($anteriores as $c)
            <li>
              <img src="{{ route('cardapio.imagem', $c) }}" alt="Cardápio da semana de {{ $c->periodo() }}" loading="lazy" data-ampliar>
              <span>{{ $c->periodo() }}<small class="suave">{{ $c->postadoPor?->nome }}</small></span>
            </li>
          @endforeach
        </ul>
      @endif
    </section>
  @endif
</div>
@endsection
