@extends('layouts.portal')

@section('titulo', 'Aniversariantes')

@section('conteudo')
{{-- Recursos humanos › Aniversariantes (pedido do usuário em 16/12/2026): os aniversariantes do mês por dia, com o setor
     e a foto do login quando a pessoa está ligada ao portal. A mesma página sai bonita no papel (A4) para o mural; a
     Gestão de RH envia a planilha do mês e corrige os vínculos (fica fora da impressão). --}}
<div class="aniv">
  <section class="aniv-capa" aria-labelledby="aniv-titulo">
    <span class="aniv-confete" aria-hidden="true">@for ($i = 1; $i <= 14; $i++)<i></i>@endfor</span>
    <span class="aniv-baloes" aria-hidden="true"><i></i><i></i><i></i></span>
    <nav class="aniv-nav nao-imprimir" aria-label="Escolher o mês">
      <a class="aniv-nav-botao" href="{{ route('aniversariantes.index', ['mes' => $anterior->format('Y-m')]) }}" title="Mês anterior">‹ <span>{{ \App\Services\RecursosHumanos\Aniversariantes::MESES[$anterior->month] }}</span></a>
      @unless ($ehMesAtual)
        <a class="aniv-nav-botao" href="{{ route('aniversariantes.index') }}">Mês atual</a>
      @endunless
      <a class="aniv-nav-botao" href="{{ route('aniversariantes.index', ['mes' => $proximo->format('Y-m')]) }}" title="Próximo mês"><span>{{ \App\Services\RecursosHumanos\Aniversariantes::MESES[$proximo->month] }}</span> ›</a>
      @if ($pessoas->isNotEmpty())
        <button type="button" class="aniv-nav-botao aniv-imprimir" data-imprimir>@include('layouts.partials.icone', ['nome' => 'imprimir']) Imprimir para o mural</button>
      @endif
    </nav>
    <img class="aniv-logo" src="{{ asset('oee/img/alumbra-logo.svg') }}" alt="Alumbra">
    <p class="aniv-chamada">Parabéns a quem faz aniversário em</p>
    <h1 id="aniv-titulo"><span class="aniv-mes">{{ \App\Services\RecursosHumanos\Aniversariantes::MESES[$mes->month] }}</span>
      <span class="aniv-ano">{{ $mes->year }}</span></h1>
    @if ($pessoas->isNotEmpty())
      <p class="aniv-total">🎂 {{ $pessoas->count() }} {{ $pessoas->count() === 1 ? 'aniversariante' : 'aniversariantes' }} no mês</p>
    @endif
  </section>

  @if ($pessoas->isEmpty())
    <div class="cartao vazio aniv-vazio">
      @include('layouts.partials.icone', ['nome' => 'bolo'])
      <p>A lista de aniversariantes de {{ $titulo }} ainda não foi publicada.</p>
      @if ($gerencia)<p class="suave">Envie a planilha do mês logo abaixo.</p>@endif
    </div>
  @else
    @php($hojeDia = $ehMesAtual ? (int) $hoje->day : null)
    @if ($hojeDia && $porDia->has($hojeDia))
      <section class="aniv-hoje nao-imprimir" aria-labelledby="aniv-hoje-titulo">
        <h2 id="aniv-hoje-titulo">🎉 Hoje é aniversário de</h2>
        <ul>
          @foreach ($porDia[$hojeDia] as $a)
            <li>@include('aniversariantes._avatar', ['a' => $a, 'classe' => 'grande'])
              <strong>{{ $a->nomeExibicao() }}</strong>@if ($a->setor)<span>{{ $a->setorExibicao() }}</span>@endif</li>
          @endforeach
        </ul>
        <p class="suave">Deixe o seu recado de parabéns na postagem do Integra de hoje.</p>
      </section>
    @endif

    <ol class="aniv-dias" aria-label="Aniversariantes por dia">
      @foreach ($porDia as $dia => $doDia)
        <li @class(['aniv-dia', 'hoje' => $hojeDia === (int) $dia, 'passado' => $hojeDia !== null && (int) $dia < $hojeDia])>
          <div class="aniv-data">
            <span class="aniv-num">{{ str_pad((string) $dia, 2, '0', STR_PAD_LEFT) }}</span>
            <span class="aniv-semana">{{ app(\App\Services\RecursosHumanos\Aniversariantes::class)->diaDaSemana($mes->year, $mes->month, (int) $dia, curto: true) }}</span>
            @if ($hojeDia === (int) $dia)<span class="aniv-etiqueta-hoje">Hoje!</span>@endif
          </div>
          <ul class="aniv-pessoas">
            @foreach ($doDia as $a)
              <li class="aniv-pessoa">
                @include('aniversariantes._avatar', ['a' => $a])
                <span class="aniv-pessoa-texto"><strong>{{ $a->nomeExibicao() }}</strong>
                  @if ($a->setor)<span class="aniv-setor">{{ $a->setorExibicao() }}</span>@endif</span>
              </li>
            @endforeach
          </ul>
        </li>
      @endforeach
    </ol>
    <p class="aniv-rodape">Muita saúde, alegria e conquistas! 🎈 Recursos Humanos · Alumbra</p>
  @endif

  @if ($gerencia)
    <section class="cartao aniv-gestao nao-imprimir" aria-labelledby="aniv-gestao-titulo">
      <h2 id="aniv-gestao-titulo">Gestão de RH</h2>
      @php($classeSituacao = ['publicada' => 'ok', 'erro' => 'erro', 'pendente' => 'alerta', 'sem_lista' => 'alerta', 'sem_autor' => 'erro'][$situacaoHoje['situacao']] ?? 'info')
      <div class="aviso {{ $classeSituacao }} aniv-situacao-hoje" role="status">
        <p><strong>Postagem de hoje no Integra:</strong> {{ $situacaoHoje['texto'] }}
          @if (! empty($situacaoHoje['id_post'])) <a href="{{ route('integra.show', $situacaoHoje['id_post']) }}">Ver a postagem</a>@endif</p>
        @if (in_array($situacaoHoje['situacao'], ['pendente', 'erro'], true))
          <form method="post" action="{{ route('aniversariantes.publicar-hoje') }}">
            @csrf
            <button class="botao" type="submit">@include('layouts.partials.icone', ['nome' => 'bolo']) Publicar agora</button>
          </form>
        @endif
        @if (! empty($situacaoHoje['trocar_autor']))
          <form method="post" action="{{ route('aniversariantes.assinar-conta') }}">
            @csrf
            <button class="botao secundario" type="submit">Assinar com {{ $situacaoHoje['conta'] }}</button>
          </form>
        @endif
      </div>
      <form method="post" action="{{ route('aniversariantes.importar') }}" enctype="multipart/form-data" class="aniv-form"
            @if ($lista) data-confirmar-envio="Trocar a lista de {{ $titulo }}? A planilha nova passa a valer (a anterior fica no histórico)." @endif>
        @csrf
        <label>Mês da lista
          <input type="month" name="mes" value="{{ old('mes', $mes->format('Y-m')) }}" required data-rotulo="Mês da lista">
        </label>
        <label class="aniv-form-arquivo">Planilha do Excel (.xlsx)
          <input type="file" name="planilha" accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" required data-rotulo="Planilha">
        </label>
        <div class="acoes"><button class="botao" type="submit">@include('layouts.partials.icone', ['nome' => 'atualizar']) {{ $lista ? 'Trocar a lista' : 'Enviar a lista' }}</button></div>
        <p class="suave aniv-form-ajuda">Use o modelo de sempre: uma linha de títulos com <strong>DATA</strong> (dia), <strong>COLABORADOR</strong>
          e <strong>SETOR</strong> (a coluna <strong>REG</strong> é opcional e ajuda a achar o login). Todas as abas são lidas e quem aparece
          em mais de uma entra uma vez só. Cada pessoa é ligada ao login do portal pelo registro (matrícula) ou pelo nome; o que não
          achar você liga abaixo. No dia do aniversário sai uma postagem no Integra com as fotos.</p>
      </form>

      @if ($lista)
        <div class="titulo-com-acao" id="vinculos">
          <h3>Ligação com o login do portal</h3>
          <form method="post" action="{{ route('aniversariantes.revincular', $lista) }}">
            @csrf
            <button class="botao secundario pequeno" type="submit" title="Procura de novo o login de quem não foi ligado à mão">Procurar de novo</button>
          </form>
        </div>
        <p class="suave">{{ $pessoas->whereNotNull('usuario_id')->count() }} de {{ $pessoas->count() }} ligados. Com o login ligado, a foto da pessoa aparece aqui e no Integra.</p>
        <div class="tabela-rolagem" tabindex="0" role="region" aria-label="Ligação dos aniversariantes com o login">
          <table class="aniv-tabela">
            <thead><tr><th>Dia</th><th>Na planilha</th><th>Login do portal</th></tr></thead>
            <tbody>
              @foreach ($pessoas as $a)
                <tr @class(['aniv-sem-login' => ! $a->usuario])>
                  <td>{{ $a->dia }}</td>
                  <td><strong>{{ $a->nome }}</strong><br><span class="suave">{{ $a->setor }}@if ($a->registro) · REG {{ $a->registro }}@endif</span></td>
                  <td>
                    @if ($a->usuario)
                      {{ $a->usuario->nome }}
                      <span class="etiqueta {{ $a->vinculo === 'manual' ? '' : 'ok' }}">{{ $a->vinculo === 'manual' ? 'à mão' : 'automático' }}</span>
                    @else
                      <span class="suave">{{ $a->vinculo === 'manual' ? 'Sem login (à mão)' : 'Não encontrado' }}</span>
                    @endif
                  </td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>
        <form method="post" action="{{ route('aniversariantes.vincular') }}" class="aniv-form aniv-vincular">
          @csrf
          <label>Aniversariante
            <select name="aniversariante_id" data-busca required data-rotulo="Aniversariante">
              <option value="">Escolha…</option>
              @foreach ($pessoas as $a)
                <option value="{{ $a->id }}" @selected((int) old('aniversariante_id') === (int) $a->id)>Dia {{ $a->dia }} · {{ $a->nome }}{{ $a->usuario ? '' : ' (sem login)' }}</option>
              @endforeach
            </select>
          </label>
          <label>Login do portal
            <select name="usuario_id" data-busca>
              <option value="">— Sem login (desligar) —</option>
              @foreach ($usuarios as $usr)
                <option value="{{ $usr->id }}">{{ $usr->nome }}{{ $usr->setor ? ' · '.$usr->setor : '' }}</option>
              @endforeach
            </select>
          </label>
          <div class="acoes"><button class="botao secundario" type="submit">Ligar</button></div>
        </form>
      @endif

      @if ($envios->isNotEmpty())
        <h3>Envios de {{ $titulo }}</h3>
        <ul class="aniv-envios">
          @foreach ($envios as $i => $envio)
            <li>@dataHora($envio->criado_em) · {{ $envio->criadoPor?->nome ?? '—' }} · {{ $envio->arquivo_nome }} · {{ $envio->total }} pessoa(s)
              @if ($i === 0)<span class="etiqueta ok">vale</span>@endif</li>
          @endforeach
        </ul>
      @endif
    </section>
  @endif
</div>
@endsection
