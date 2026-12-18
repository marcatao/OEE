@extends('layouts.portal')

@use('App\Support\Formato')

@section('titulo', 'Início da produção')

@section('conteudo')
{{-- Produção › Início (antigo painel da página inicial; desde 10/12/2026 a página inicial do portal é o Integra). Sem a
     caixa de boas-vindas (que agora fica no Integra). --}}
@php
  $u = auth()->user();
      $atalhos = array_values(array_filter([
        $u->pode('dashboard_maquina') ? ['dashboard.maquinas', 'dashboard', 'Dashboard por máquina', 'OEE, disponibilidade, performance e qualidade de cada máquina.'] : null,
        $u->pode('timeline') ? ['timeline', 'timeline', 'Timeline', 'Estado de cada máquina ao longo do dia, nas cores das legendas.'] : null,
        $u->pode('apontamentos') ? ['apontamentos.index', 'apontamento', 'Apontamento real', 'Registre o estado das máquinas: início, fim e legenda.'] : null,
        $u->pode('apontamentos_producao') ? ['apontamentos-producao.index', 'movimento', 'Apontamentos OP', 'Produções, baixas e notas das OPs no Protheus, com valores.'] : null,
        $u->pode('calculadora') ? ['calculadora', 'calculadora', 'Calculadora de OEE', 'Simule o OEE de um turno a partir de tempos e peças.'] : null,
        $u->ehAdmin() ? ['admin.maquinas.index', 'maquina', 'Máquinas', 'Cadastro das máquinas, linhas e ciclos ideais.'] : null,
        $u->podeSeguranca() ? ['admin.iot.index', 'iot', 'Dispositivos IoT', 'Sensores, CLPs e gateways que enviam os dados.'] : null,
        $u->podeSeguranca() ? ['cadastros.usuarios.index', 'usuarios', 'Usuários e acessos', 'Libere usuários, defina os perfis e organize os grupos.'] : null,
        ['perfil', 'perfil', 'Meu perfil', 'Foto, setor, cargo e contatos.'],
      ]));
@endphp
<h1 class="visualmente-oculto">Início da produção</h1>

    @if ($u->pode('assistente'))
      @include('partials.assistente')
    @endif

  <div class="kpis">
    @if ($oeeHoje !== null)
      {{-- OEE da fábrica hoje: D × P × Q pelas somas das máquinas (o mesmo do Dashboard por máquina) --}}
      <a class="kpi {{ Formato::nivel($oeeHoje['oeeIot']) }}" href="{{ route('dashboard.maquinas') }}"
         title="Disponibilidade {{ Formato::pct($oeeHoje['disponibilidade']) }} × performance {{ Formato::pct($oeeHoje['performance']) }} × qualidade {{ Formato::pct($oeeHoje['qualidade']) }}">
        <div class="medidor pequeno" style="--pct: {{ Formato::pct100($oeeHoje['oeeIot']) }}"><div><strong>{{ Formato::pct($oeeHoje['oeeIot'], 0) }}</strong></div></div>
        <div><span>OEE de hoje</span><small>@if ($oeeHoje['oeeIot'] !== null)D {{ Formato::pct($oeeHoje['disponibilidade'], 0) }} · P {{ Formato::pct($oeeHoje['performance'], 0) }} · Q {{ Formato::pct($oeeHoje['qualidade'] ?? 1, 0) }} · {{ $oeeHoje['maquinas'] }} máquinas
          @elseif ($oeeHoje['disponibilidade'] !== null)disponibilidade {{ Formato::pct($oeeHoje['disponibilidade'], 0) }} · sem meta nas OPs de hoje (sem performance)
          @else sem apontamentos reais hoje @endif</small></div>
      </a>
    @endif
    <div class="kpi">
      <div class="kpi-icone">@include('layouts.partials.icone', ['nome' => 'maquina'])</div>
      <div><span>Máquinas ativas</span><strong>{{ Formato::inteiro($maquinasAtivas) }}</strong></div>
    </div>
    <div class="kpi">
      <div @class(['kpi-icone', 'alerta' => $paradasAbertas > 0])>@include('layouts.partials.icone', ['nome' => 'relogio'])</div>
      <div title="Máquinas paradas agora (situação pelo apontamento real mais recente)"><span>Máquinas paradas agora</span><strong>{{ Formato::inteiro($paradasAbertas) }}</strong></div>
    </div>
    <div class="kpi">
      <div class="kpi-icone">@include('layouts.partials.icone', ['nome' => 'sinal'])</div>
      <div><span>Dispositivos IoT online</span><strong>{{ $iotOnline }}<small> / {{ $iotAtivos }}</small></strong></div>
    </div>
    @if ($opsAbertas !== null)
      @php
        $opsAndamento = $contagemOps['andamento'] ?? 0;
        $opsParadas = $contagemOps['parada'] ?? 0;
        $opsTotal = $contagemOps->sum();
      @endphp
      <a class="kpi" href="{{ route('ordens-producao.index', ['status' => ['andamento']]) }}">
        <div @class(['kpi-icone', 'alerta' => $opsParadas > 0])>@include('layouts.partials.icone', ['nome' => 'ordem_producao'])</div>
        <div><span>OPs em andamento</span><strong>{{ Formato::inteiro($opsAndamento) }}<small> / {{ Formato::inteiro($opsTotal) }} abertas</small></strong>
          @if ($opsParadas > 0)<small>{{ $opsParadas }} {{ $opsParadas === 1 ? 'parada' : 'paradas' }}</small>@endif</div>
      </a>
    @endif
    @if ($u->podeSeguranca() && $aguardando > 0)
      <a class="kpi" href="{{ route('cadastros.usuarios.index', ['perfil' => 'sem_acesso', 'situacao' => 'ativo']) }}">
        <div class="kpi-icone">@include('layouts.partials.icone', ['nome' => 'usuarios'])</div>
        <div><span>Sem perfil</span><strong>{{ $aguardando }}</strong><small>só páginas públicas</small></div>
      </a>
    @endif
  </div>

  @if ($opsAbertas !== null)
    <section class="cartao" style="margin-top:1.5rem">
      <div class="cartao-titulo">
        <h3>Ordens de produção abertas <small class="suave">({{ Formato::inteiro($contagemOps->sum()) }}@if ($contagemOps->sum() > $opsAbertas->count()); mostrando as {{ $opsAbertas->count() }} primeiras @endif)</small></h3>
        <a href="{{ route('ordens-producao.index', ['status' => ['aberta', 'andamento', 'parada']]) }}">Ver na tela de OPs @include('layouts.partials.icone', ['nome' => 'seta'])</a>
      </div>
      @if ($opsAbertas->isEmpty())
        <p class="suave">Nenhuma OP aberta. As OPs vêm do Protheus (sincronização em Administração › Banco de dados).</p>
      @else
        <div class="rolagem ops-inicio" tabindex="0" role="region" aria-label="Lista de ordens de produção abertas (use as setas para rolar)">
        <table class="tabela">
          <thead><tr><th>OP</th><th>Status</th><th>Produto</th><th class="num">Quantidade</th><th class="num">Produzido</th><th>Previsão</th></tr></thead>
          <tbody>
          @foreach ($opsAbertas as $op)
            <tr>
              <td><code>{{ $op->numero }}</code></td>
              <td><span class="etiqueta op-{{ $op->status }}">{{ $op->rotuloStatus() }}</span></td>
              <td class="quebra"><code>{{ $op->c2_produto }}</code> <small>{{ ($produtosOps[$op->c2_produto] ?? null)?->descricao() }}</small></td>
              <td class="num">{{ \App\Support\Formato::quantidade((float) $op->c2_quant) }} <small class="suave">{{ $op->c2_um ?: ($produtosOps[$op->c2_produto] ?? null)?->b1_um }}</small></td>
              <td class="num">{{ \App\Support\Formato::quantidade((float) $op->c2_quje) }}
                @if ($op->c2_quant > 0)<small class="suave">({{ number_format(min($op->c2_quje / $op->c2_quant, 9.99) * 100, 0, ',', '.') }}%)</small>@endif</td>
              <td>{{ \App\Models\OrdemProducao::data($op->c2_datpri) }} a {{ \App\Models\OrdemProducao::data($op->c2_datprf) }}</td>
            </tr>
          @endforeach
          </tbody>
        </table>
        </div>
      @endif
    </section>
  @endif

  <h2>Acesso rápido</h2>
  <div class="grade cartoes">
    @foreach ($atalhos as [$rota, $icone, $titulo, $texto])
      <a class="atalho" href="{{ route($rota) }}">
        <div class="kpi-icone">@include('layouts.partials.icone', ['nome' => $icone])</div>
        <strong>{{ $titulo }}</strong>
        <span>{{ $texto }}</span>
        <em>Abrir @include('layouts.partials.icone', ['nome' => 'seta'])</em>
      </a>
    @endforeach
  </div>

  <section class="cartao" style="margin-top:1.5rem">
    <h3>Como o OEE é calculado</h3>
    <p class="suave">O OEE mostra quanto da capacidade planejada virou peça boa. Referência: 85% ou mais é classe mundial; abaixo de 60% merece atenção.</p>
    <div class="formula">
      <div><strong>Disponibilidade</strong><small>tempo operando ÷ tempo planejado</small></div><span>×</span>
      <div><strong>Performance</strong><small>ciclo ideal × produzido ÷ tempo operando</small></div><span>×</span>
      <div><strong>Qualidade</strong><small>peças boas ÷ total produzido</small></div><span>=</span>
      <div class="resultado"><strong>OEE</strong><small>eficiência global</small></div>
    </div>
  </section>
@endsection
