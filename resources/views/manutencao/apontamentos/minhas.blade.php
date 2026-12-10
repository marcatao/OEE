@extends('layouts.portal')

@section('titulo', 'Apontar horas')

@use('App\Services\Manutencao\HorasManutencao')
@use('App\Services\Manutencao\FilaApontamento')

@section('conteudo')
{{-- Parâmetros que ficam na URL: o mantenedor escolhido ("como") e os filtros da lista. --}}
@php($como = $outro ? $mantenedor->id : null)
<section class="cartao">
  <p class="trilha">Ordens de serviço</p>
  <h1>Apontar horas</h1>
  @include('manutencao._erros')
  @if (! $mantenedor)
    <p class="aviso erro">Seu login não está ligado a um mantenedor. Peça para um administrador ligar em Ordens de serviço › Mantenedores.</p>
  @else
    <div class="ap-cabecalho">
      <p class="suave">{{ $mantenedor->nome }} · jornada {{ $cabecalho['jornada'] }}. Hoje: <strong>{{ HorasManutencao::hhmm($cabecalho['hoje_minutos']) }}</strong> apontadas.</p>
      {{-- "Apontar como": igual ao select da tela da OS (só quem aprova OS escolhe outro mantenedor). --}}
      @if ($opcoes->count() > 1)
        <form method="get" class="ap-como">
          @foreach (['de' => $filtros['de'], 'ate' => $filtros['ate'], 'responsavel' => $filtros['responsavel'] !== 'todas' ? $filtros['responsavel'] : null] as $c => $v)
            @if ($v)<input type="hidden" name="{{ $c }}" value="{{ $v }}">@endif
          @endforeach
          @foreach ($filtros['situacoes'] as $s)<input type="hidden" name="situacoes[]" value="{{ $s }}">@endforeach
          <label>Apontar como:
            <select name="mantenedor" data-busca onchange="this.form.submit()">
              @foreach ($opcoes as $m)<option value="{{ $eu && (int) $m->id === (int) $eu->id ? '' : $m->id }}" @selected((int) $m->id === (int) $mantenedor->id)>{{ FilaApontamento::rotulo($m, auth()->user()) }}</option>@endforeach
            </select></label>
          <noscript><button class="botao pequeno" type="submit">Trocar</button></noscript>
        </form>
      @endif
    </div>
    @if ($outro)<p class="aviso">Você está apontando como <strong>{{ $mantenedor->nome }}</strong>: os botões "Iniciar" começam o apontamento para {{ $mantenedor->nomeExibicao() }} (o "lançado por" fica com o seu nome).</p>@endif
  @endif

  @if ($rodando)
    <div class="os-rodando">
      <p>Rodando na <a href="{{ route('os.ordens.show', $rodando->ordem_servico_id) }}"><strong>{{ $rodando->ordemServico?->numeroFormatado() }}</strong></a> desde @dataHora($rodando->inicio):
        <strong class="tempo">{{ HorasManutencao::hhmm($rodando->minutosTotais()) }}</strong></p>
      <form method="post" action="{{ route('os.apontamentos.encerrar', $rodando) }}" class="formulario-vertical">
        @csrf
        <label>Descrição do serviço <textarea name="descricao" rows="3" maxlength="1000" required>{{ old('descricao', $rodando->descricao) }}</textarea></label>
        <label class="opcao"><input type="checkbox" name="concluir_os" value="1">
          <span><strong>Concluir a OS também</strong><small>marque se o serviço terminou; desmarcado, encerra só este apontamento e a OS continua aberta</small></span></label>
        <div class="acoes"><button class="botao" type="submit">Encerrar apontamento</button></div>
      </form>
    </div>
  @endif
</section>

<section class="cartao">
  <div class="titulo-com-acao">
    <h2>OS para atender</h2>
    <span class="suave">{{ $ordens->count() }} {{ $ordens->count() === 1 ? 'OS encontrada' : 'OS encontradas' }}</span>
  </div>
  <p class="suave">{{ $outro ? 'As de '.$mantenedor->nome : 'As suas' }} e as ainda sem responsável, por prioridade.</p>

  {{-- Filtros (valem para o mantenedor escolhido acima; ficam na URL). --}}
  <form method="get" class="filtros ap-filtros">
    @if ($como)<input type="hidden" name="mantenedor" value="{{ $como }}">@endif
    <label>Emitida de <input type="date" name="de" value="{{ $filtros['de'] }}"></label>
    <label>até <input type="date" name="ate" value="{{ $filtros['ate'] }}"></label>
    <fieldset class="ap-chips">
      <legend>Situação</legend>
      @foreach (FilaApontamento::SITUACOES as $v => $r)
        <label class="ap-chip"><input type="checkbox" name="situacoes[]" value="{{ $v }}" @checked(in_array($v, $filtros['situacoes'], true))> <span>{{ $r }}</span></label>
      @endforeach
    </fieldset>
    <label>Responsável
      <select name="responsavel">
        @foreach (FilaApontamento::RESPONSAVEL as $v => $r)<option value="{{ $v }}" @selected($filtros['responsavel'] === $v)>{{ $r }}</option>@endforeach
      </select></label>
    <div class="acoes">
      <button class="botao pequeno" type="submit">Filtrar</button>
      <a class="botao pequeno secundario" href="{{ route('os.minhas', array_filter(['mantenedor' => $como])) }}">Limpar</a>
    </div>
  </form>

  <div class="os-lista-cartoes">
  @forelse ($ordens as $os)
    @php($equipe = $os->mantenedoresAtribuidos())
    <article class="cartao">
      <div class="os-cabecalho"><a href="{{ route('os.ordens.show', $os) }}"><strong>{{ $os->numeroFormatado() }}</strong></a>
        <span class="etiqueta os-{{ $os->status }}">{{ $os->rotuloStatus() }}</span><span class="prioridade-{{ $os->prioridade }}">{{ $os->rotuloPrioridade() }}</span></div>
      <div>@include('manutencao._maquina', ['maquina' => $os->maquina, 'ferramenta' => $os->ferramenta, 'itemTi' => $os->itemTi, 'ativoManutencao' => $os->ativoManutencao, 'local' => $os->local])@if ($os->maquina_parada) <span class="os-parada">parada</span>@endif</div>
      @if ($os->titulo)<strong>{{ $os->titulo }}</strong>@endif
      <div class="suave">{{ \Illuminate\Support\Str::limit($os->descricao, 140) }}</div>
      <div class="ap-cartao-rodape">
        <small class="suave" title="@dataHora($os->criado_em)">Emitida em {{ $os->criado_em?->setTimezone(config('oee.fuso_exibicao'))->format('d/m/Y') }}</small>
        <span class="ap-equipe" title="{{ $equipe->map(fn ($m) => $m->nome)->join(', ') ?: 'Sem responsável' }}">
          @forelse ($equipe as $m)
            @if ($m->usuario)@include('partials.avatar', ['usuario' => $m->usuario])@endif<small>{{ $m->nomeExibicao() }}</small>
          @empty
            <small class="suave">Sem responsável</small>
          @endforelse
        </span>
      </div>
      @if ($mantenedor && ! $rodando && ($podeIniciar[$os->id] ?? false))
        <form method="post" action="{{ route('os.apontamentos.iniciar', $os) }}">@csrf
          @if ($outro)<input type="hidden" name="mantenedor_id" value="{{ $mantenedor->id }}">@endif
          <button class="botao" type="submit">@include('layouts.partials.icone', ['nome' => 'cronometro']) Iniciar{{ $outro ? ' para '.$mantenedor->nomeExibicao() : '' }}</button></form>
      @endif
    </article>
  @empty
    <p class="suave">Nenhuma OS em aberto {{ $outro ? 'para '.$mantenedor->nome : 'para você' }} com esses filtros.</p>
  @endforelse
  </div>
</section>
@endsection
