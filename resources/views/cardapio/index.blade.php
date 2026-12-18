@extends('layouts.portal')

@section('titulo', 'Cardápio')

@section('conteudo')
{{-- Cardápio (pedido do usuário em 12/12/2026): o cardápio da semana (imagem) para todos, os pedidos de prato de cada dia da
     semana (cada dia fecha às 08:30 do próprio dia) e, para quem publica no Integra, a troca da imagem, a lista de pedidos do dia e as opções. --}}
<div class="cardapio" data-manter-posicao>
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

  {{-- Gestão das opções (só quem gerencia o cardápio), logo abaixo da imagem: resumo do que cada dia mostra e as opções. --}}
  @if ($gerencia)
    @include('cardapio._gestao-opcoes')
  @endif

  {{-- Pedidos de prato (só quem gerencia o cardápio), ACIMA das opções de quem pede (17/12/2026): aberto por padrão,
       com "Esconder"; trocar a data já carrega. --}}
  @if ($gerencia)
    <section class="cartao cardapio-lista" id="pedidos-light" aria-labelledby="lista-titulo">
      <div class="titulo-com-acao">
        <h2 id="lista-titulo" class="cardapio-recolher-titulo">
          <button type="button" class="cardapio-recolher" data-recolher="pedidos-light-corpo" aria-expanded="true" aria-controls="pedidos-light-corpo">
            <span class="cardapio-recolher-seta" aria-hidden="true"></span>
            <span>Pedidos de prato — {{ \Illuminate\Support\Carbon::parse($dia)->format('d/m/Y') }}</span>
            <span class="cardapio-recolher-texto nao-imprimir" data-recolher-texto>Esconder</span>
          </button>
        </h2>
        <div class="acoes nao-imprimir">
          <form method="get" class="cardapio-dia" action="{{ route('cardapio.index') }}#pedidos-light">
            <label class="visualmente-oculto" for="cardapio-dia">Dia</label>
            {{-- Trocar a data já carrega (data-auto-enviar, componentes.js 13); sem botão "Ver" (pedido do usuário). --}}
            <input type="date" id="cardapio-dia" name="dia" value="{{ $dia }}" data-auto-enviar>
          </form>
          <button class="botao secundario" type="button" data-imprimir>@include('layouts.partials.icone', ['nome' => 'imprimir']) Imprimir</button>
        </div>
      </div>
      <div id="pedidos-light-corpo" class="cardapio-lista-corpo" data-abrir-ao-imprimir>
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
            <thead><tr><th>Pessoa</th><th>Setor</th><th>Prato</th><th>Observação</th><th>Horário da refeição</th><th title="Data e hora do último salvamento do pedido (pedido ou troca)">Último salvamento</th></tr></thead>
            <tbody>
              @foreach ($pedidos as $p)
                <tr>
                  <td>{{ $p->usuario?->nome }}</td>
                  <td>{{ $p->usuario?->departamento ?: ($p->usuario?->setor ?: '—') }}</td>
                  <td><strong>{{ $p->opcao?->nome }}</strong></td>
                  <td class="cardapio-quebra">{{ $p->observacao ?: '—' }}</td>
                  <td class="cardapio-hora-col">{{ $p->hora_refeicao ?: '—' }}</td>
                  <td class="cardapio-salvo">@dataHora($p->atualizado_em)@if ($p->foiAlterado())<small class="suave">Alterado · 1º pedido em @dataHora($p->criado_em)</small>@endif</td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>
      @endif
      </div>
    </section>
  @endif

  <section class="cartao cardapio-light" id="pratos" aria-labelledby="light-titulo">
    <h2 id="light-titulo">Opções de prato</h2>
    <p class="suave">Escolha o seu prato para qualquer dia da semana. Até o prazo do prato escolhido dá para trocar ou cancelar.</p>
    {{-- Sem o quadro geral "Prazos para pedir" (pedido do usuário em 18/12/2026): cada dia mostra só as opções ativas
         nele, cada uma com o seu prazo. --}}

    {{-- Hoje e os próximos dias da semana (18/12/2026): segunda a sábado sempre (sem opção = bloco vermelho claro);
         domingo só com opção ou pedido. Cada opção vale nos dias marcados pelo gestor. --}}
    @if (empty($semana))
      <p class="suave">Nenhuma opção de prato disponível nesta semana.</p>
    @endif

    <ol class="cardapio-dias" aria-label="Dias da semana">
      @foreach ($semana as $d)
        @php
          $p = $d['pedido'];
          $nomeDia = \App\Services\Cardapio\CardapioSemanal::DIAS_NOMES[$d['data']->dayOfWeekIso];
          $doDia = old('dia') === $d['dia'];
          $cardapio = app(\App\Services\Cardapio\CardapioSemanal::class);
        @endphp
        <li id="pedido-{{ $d['dia'] }}" @class(['cardapio-dia-pedido', 'hoje' => $d['hoje'], 'fechado' => ! $d['aberto'] && empty($d['sem_opcao']),
            'com-pedido' => $p, 'sem-opcao' => ! empty($d['sem_opcao'])])>
          <div class="cardapio-dia-cabeca">
            <strong>{{ $nomeDia }}</strong>
            <span class="suave">{{ $d['data']->format('d/m') }}</span>
            @if ($d['hoje'])<span class="etiqueta">Hoje</span>@endif
            @if (empty($d['sem_opcao']))
              <small class="cardapio-dia-situacao">{{ $d['aberto'] && $d['ate'] ? 'Aberto até '.$d['ate'] : 'Fechado' }}</small>
            @endif
          </div>

          @if (! empty($d['sem_opcao']))
            <p class="cardapio-sem-opcao">Sem opção disponível neste dia.</p>
          @else
          <div class="cardapio-dia-corpo">
            @php
              $prazoPedido = $p && $p->opcao ? $cardapio->prazoDaOpcao($p->opcao, $d['dia']) : null;
              $podeAlterar = $p && $d['aberto'];
            @endphp
            {{-- Prato premium do dia (18/12/2026): o prazo da quinta anterior bem claro para quem pede. --}}
            @foreach ($d['opcoes']->where('premium', true) as $premiumDoDia)
              <p class="cardapio-aviso-premium">
                @include('layouts.partials.icone', ['nome' => 'relogio'])
                <span><strong>{{ $premiumDoDia->nome }} (premium)</strong>: o pedido deve ser feito
                  <strong>{{ $cardapio->textoPrazoAlteracao($d['prazos'][$premiumDoDia->id], $d['dia']) }}</strong>.</span>
              </p>
            @endforeach
            @if ($p)
              {{-- Pedido feito (17/12/2026): resumo em campos, o prazo para alterar bem visível e "Alterar pedido" recolhido. --}}
              <div class="cardapio-meu-pedido" role="status">
                @include('layouts.partials.icone', ['nome' => 'check'])
                <dl class="cardapio-pedido-dados">
                  <div><dt>Seu prato</dt><dd><strong>{{ $p->opcao?->nome }}</strong></dd></div>
                  <div><dt>Horário da refeição</dt><dd><strong>{{ $p->hora_refeicao ?: '—' }}</strong></dd></div>
                  <div class="cardapio-pedido-obs"><dt>Observação</dt><dd>{{ $p->observacao ?: '—' }}</dd></div>
                </dl>
                @if ($d['pode_cancelar'])
                  <form method="post" action="{{ route('cardapio.light.cancelar') }}" class="cardapio-pedido-cancelar"
                        data-confirmar-envio="Cancelar o seu prato de {{ $nomeDia }} ({{ $d['data']->format('d/m') }})?">
                    @csrf @method('DELETE')
                    <input type="hidden" name="dia" value="{{ $d['dia'] }}">
                    <button class="botao secundario" type="submit">Cancelar pedido</button>
                  </form>
                @endif
              </div>
              @if ($prazoPedido && $d['pode_cancelar'])
                <p class="cardapio-prazo-alteracao">
                  @include('layouts.partials.icone', ['nome' => 'relogio'])
                  <span>Você pode alterar ou cancelar este pedido <strong>{{ $cardapio->textoPrazoAlteracao($prazoPedido, $d['dia']) }}</strong>.</span>
                </p>
              @elseif ($prazoPedido)
                <p class="cardapio-prazo-alteracao encerrado">
                  @include('layouts.partials.icone', ['nome' => 'relogio'])
                  <span>Prazo encerrado: não dá mais para alterar nem cancelar (era {{ $cardapio->textoPrazoAlteracao($prazoPedido, $d['dia']) }}).</span>
                </p>
              @endif
              @if ($d['pode_cancelar'] && ! $d['aberto'])
                <p class="suave cardapio-sem-pedido">{{ $d['opcoes']->isEmpty() ? 'Nenhuma opção servida neste dia.' : 'Nenhuma outra opção no prazo para trocar.' }}</p>
              @endif
            @elseif (! $d['aberto'])
              <p class="suave cardapio-sem-pedido">Sem pedido.</p>
            @endif

            @if ($d['aberto'])
              @if ($podeAlterar)
                <details class="cardapio-alterar" data-manter-aberto="alterar-{{ $d['dia'] }}" @if ($doDia && $errors->any()) open @endif>
                  <summary>@include('layouts.partials.icone', ['nome' => 'atualizar']) Alterar pedido</summary>
              @endif
                <form method="post" action="{{ route('cardapio.light.pedir') }}" class="cardapio-pedido">
                  @csrf
                  <input type="hidden" name="dia" value="{{ $d['dia'] }}">
                  <label>Prato
                    <select name="opcao_id" required data-rotulo="Prato de {{ $nomeDia }}">
                      <option value="">Escolha…</option>
                      @foreach ($d['opcoes'] as $o)
                        @php
                          $aberta = $d['abertas']->contains('id', $o->id);
                          $prazoTexto = $cardapio->textoPrazoDoDia($d['prazos'][$o->id], $d['dia']);
                          // O prazo padrão já aparece no topo do dia ("Aberto até …"): só mostra quando é diferente ou encerrou.
                          $prazoDiferente = $o->premium || $o->horaLimite() !== \App\Models\Cardapio\OpcaoLight::HORA_PADRAO;
                        @endphp
                        <option value="{{ $o->id }}" @disabled(! $aberta)
                                @selected($aberta && (int) ($doDia ? old('opcao_id') : ($p?->opcao_id ?? 0)) === (int) $o->id)>{{ $o->nome }}{{ $o->premium ? ' (premium)' : '' }}{{ ! $aberta ? ' — encerrado ('.$prazoTexto.')' : ($prazoDiferente ? ' — pedir até as '.$prazoTexto : '') }}</option>
                      @endforeach
                    </select>
                  </label>
                  <label>Observação (opcional)
                    <input type="text" name="observacao" maxlength="{{ \App\Services\Cardapio\CardapioSemanal::OBSERVACAO_MAX }}"
                           value="{{ $doDia ? old('observacao') : ($p?->observacao ?? '') }}" placeholder="Ex.: sem cebola">
                  </label>
                  <label class="cardapio-hora-refeicao">Horário da refeição
                    <input type="time" name="hora_refeicao" required data-rotulo="Horário da refeição de {{ $nomeDia }}" data-aviso-faltando="Informe o horário."
                           value="{{ $doDia ? old('hora_refeicao') : ($p?->hora_refeicao ?? '') }}">
                  </label>
                  <button class="botao" type="submit">{{ $p ? 'Salvar alteração' : 'Pedir' }}</button>
                </form>
              @if ($podeAlterar)
                </details>
              @endif
            @endif
          </div>
          @endif
        </li>
      @endforeach
    </ol>
  </section>

  @if ($gerencia)

    @if ($anteriores->isNotEmpty())
      <section class="cartao nao-imprimir cardapio-anteriores-bloco" aria-labelledby="anteriores-titulo">
        <h2 id="anteriores-titulo">Cardápios anteriores</h2>
        <ul class="cardapio-anteriores">
          @foreach ($anteriores as $c)
            <li>
              <img src="{{ route('cardapio.imagem', $c) }}" alt="Cardápio da semana de {{ $c->periodo() }}" loading="lazy" data-ampliar>
              <span>{{ $c->periodo() }}<small class="suave">{{ $c->postadoPor?->nome }}</small></span>
            </li>
          @endforeach
        </ul>
      </section>
    @endif
  @endif
</div>
@endsection
