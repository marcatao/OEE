@extends('layouts.portal')

@section('titulo', 'Cardápio')

@section('conteudo')
{{-- Cardápio (pedido do usuário em 12/12/2026): o cardápio da semana (imagem) para todos, o pedido de prato light até o
     horário limite e, para quem publica no Integra, a troca da imagem, a lista de pedidos do dia e as opções. --}}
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
            vai para o Integra (público Todos): todo mundo recebe o aviso no sino. Você recebe os pedidos de prato light.</p>
          <div class="acoes cardapio-form-largo"><button class="botao" type="submit">Publicar cardápio</button></div>
        </form>
      </details>
    @endif
  </section>

  <section class="cartao cardapio-light" aria-labelledby="light-titulo">
    <h2 id="light-titulo">Prato light</h2>
    <p class="suave">Peça o seu prato light até as <strong>{{ $horaLimite }}</strong> de cada dia. Até lá dá para trocar ou cancelar.</p>

    @if ($meuPedido && ! $meuPedido->cancelado_em)
      <p class="cardapio-meu-pedido" role="status">
        @include('layouts.partials.icone', ['nome' => 'check'])
        <span>Seu pedido de hoje: <strong>{{ $meuPedido->opcao?->nome }}</strong>@if ($meuPedido->observacao) — {{ $meuPedido->observacao }}@endif</span>
      </p>
    @endif

    @if ($prazoAberto)
      @if ($opcoes->isEmpty())
        <p class="suave">Nenhuma opção de prato light disponível no momento.</p>
      @else
        <form method="post" action="{{ route('cardapio.light.pedir') }}" class="cardapio-pedido">
          @csrf
          <label>Prato
            <select name="opcao_id" required>
              <option value="">Escolha…</option>
              @foreach ($opcoes as $o)
                <option value="{{ $o->id }}" @selected((int) old('opcao_id', $meuPedido && ! $meuPedido->cancelado_em ? $meuPedido->opcao_id : 0) === (int) $o->id)>{{ $o->nome }}</option>
              @endforeach
            </select>
          </label>
          <label>Observação (opcional)
            <input type="text" name="observacao" maxlength="{{ \App\Services\Cardapio\CardapioSemanal::OBSERVACAO_MAX }}"
                   value="{{ old('observacao', $meuPedido && ! $meuPedido->cancelado_em ? $meuPedido->observacao : '') }}" placeholder="Ex.: sem cebola">
          </label>
          <button class="botao" type="submit">{{ $meuPedido && ! $meuPedido->cancelado_em ? 'Trocar pedido' : 'Pedir prato light' }}</button>
        </form>
        @if ($meuPedido && ! $meuPedido->cancelado_em)
          <form method="post" action="{{ route('cardapio.light.cancelar') }}" data-confirmar-envio="Cancelar o seu pedido de prato light de hoje?">
            @csrf @method('DELETE')
            <button class="botao secundario" type="submit">Cancelar meu pedido</button>
          </form>
        @endif
      @endif
    @else
      <p class="aviso alerta cardapio-fechado">Os pedidos de hoje fecharam às {{ $horaLimite }}. Amanhã você pode pedir de novo até as {{ $horaLimite }}.</p>
    @endif
  </section>

  @if ($gerencia)
    <section class="cartao cardapio-lista" id="pedidos-light" aria-labelledby="lista-titulo">
      <div class="titulo-com-acao">
        <h2 id="lista-titulo">Pedidos de prato light — {{ \Illuminate\Support\Carbon::parse($dia)->format('d/m/Y') }}</h2>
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
        <div class="rolagem" tabindex="0" role="region" aria-label="Pedidos de prato light">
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
      <h2 id="opcoes-titulo">Opções do prato light</h2>
      <ul class="cardapio-opcoes">
        @foreach ($todasOpcoes as $o)
          <li @class(['inativa' => ! $o->ativo])>
            <span>{{ $o->nome }} @unless ($o->ativo)<span class="etiqueta">Desativada</span>@endunless</span>
            <form method="post" action="{{ route('cardapio.opcoes.alternar', $o) }}">
              @csrf @method('PATCH')
              <button class="botao secundario pequeno" type="submit">{{ $o->ativo ? 'Desativar' : 'Reativar' }}</button>
            </form>
          </li>
        @endforeach
      </ul>
      <form method="post" action="{{ route('cardapio.opcoes.criar') }}" class="cardapio-nova-opcao">
        @csrf
        <label class="visualmente-oculto" for="nova-opcao">Nova opção</label>
        <input type="text" id="nova-opcao" name="nome" maxlength="100" required placeholder="Nova opção (ex.: Peixe grelhado)" data-rotulo="Nova opção">
        <button class="botao" type="submit">@include('layouts.partials.icone', ['nome' => 'mais']) Incluir</button>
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
