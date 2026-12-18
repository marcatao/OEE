@extends('layouts.portal')

@section('titulo', 'Sincronização Entra ID')

@section('conteudo')
@use('App\Models\Entra\AgendaSincronizacaoEntra', 'Agenda')
@use('App\Models\Entra\ExecucaoSincronizacaoEntra', 'Execucao')
@use('App\Models\Entra\MudancaSituacaoEntra', 'Mudanca')
{{-- Segurança › Sincronização Entra ID (18/12/2026, só o Administrador de Tecnologia). Regra única:
     App\Services\Entra\SincronizacaoEntra; o agendador (entra:sincronizar-agendada, a cada minuto) segue esta agenda. --}}
@php
  $etiquetaSituacao = ['sucesso' => 'wm-ok', 'erro' => 'wm-erro', 'executando' => 'wm-info'];
  $horarios = old('horarios', $agenda->listaHorarios());
  $horarios = array_pad(array_values((array) $horarios), Agenda::MAX_HORARIOS, '');
  $dias = array_map('intval', (array) old('dias', $agenda->dias()));
@endphp
<div class="webmaster">
  <section class="cartao wm-topo" aria-labelledby="entra-titulo">
    <div class="wm-topo-linha">
      <div class="wm-topo-texto">
        <span class="wm-topo-icone">@include('layouts.partials.icone', ['nome' => 'atualizar'])</span>
        <div>
          <p class="wm-topo-modulo">Segurança</p>
          <h1 id="entra-titulo">Sincronização com o Entra ID</h1>
          <p class="suave">Quando o portal copia as contas e os grupos de segurança do Entra ID e como a situação (ativo ou desativado) passa de um para o outro.</p>
        </div>
      </div>
      <div class="smtp-situacao">
        @if ($andamento)
          <span class="etiqueta wm-info">Sincronizando desde @dataHora($andamento->iniciado_em)</span>
        @elseif ($agenda->executar_agora_em)
          <span class="etiqueta wm-info">Na fila: começa em até 1 minuto</span>
        @elseif (! $agenda->ativo)
          <span class="etiqueta wm-alerta">Agenda desligada</span>
        @else
          <span class="etiqueta wm-ok">Agenda ligada</span>
        @endif
        <form method="post" action="{{ route('admin.entra.executar') }}" onsubmit="this.querySelector('[type=submit]').disabled = true">
          @csrf
          <button class="botao secundario" type="submit" @disabled($andamento || $agenda->executar_agora_em)>@include('layouts.partials.icone', ['nome' => 'atualizar']) Sincronizar agora</button>
        </form>
      </div>
    </div>

    <dl class="entra-resumo">
      <div><dt>Última sincronização</dt><dd>
        @if ($ultima)
          @dataHora($ultima->terminado_em ?? $ultima->iniciado_em)
          <span class="etiqueta {{ $etiquetaSituacao[$ultima->situacao] ?? 'wm-neutro' }}">{{ Execucao::SITUACOES[$ultima->situacao] ?? $ultima->situacao }}</span>
          <small class="suave">{{ $ultima->origem === 'manual' ? 'pedida por '.($ultima->solicitadoPor?->nome ?? '—') : 'agendada' }}</small>
        @else
          <span class="suave">ainda não rodou</span>
        @endif
      </dd></div>
      <div><dt>Próxima pela agenda</dt><dd>@if ($proxima) @dataHora($proxima) @else <span class="suave">agenda desligada</span> @endif</dd></div>
      <div><dt>Configuração alterada</dt><dd>
        @if ($agenda->exists && $agenda->atualizado_em)
          @dataHora($agenda->atualizado_em) <small class="suave">por {{ $agenda->atualizadoPor?->nome ?? '—' }}</small>
        @else
          <span class="suave">padrão (todo dia às 04:47), nunca alterada</span>
        @endif
      </dd></div>
    </dl>
    @if ($ultima?->mensagem)
      <p class="aviso {{ $ultima->situacao === 'erro' ? 'erro' : 'ok' }} wm-aviso-inline" role="status">{{ $ultima->mensagem }}</p>
    @endif
  </section>

  <div class="wm-detalhe">
    <div class="wm-detalhe-principal">
      <section class="cartao" aria-labelledby="entra-agenda-titulo">
        <h2 id="entra-agenda-titulo">Agenda e opções</h2>
        @if ($errors->any())<p class="aviso erro" role="alert">{{ $errors->first() }}</p>@endif
        <form method="post" action="{{ route('admin.entra.salvar') }}" class="smtp-form">
          @csrf @method('PUT')
          <fieldset>
            <legend>Agendamento</legend>
            <input type="hidden" name="ativo" value="0">
            <label class="opcao"><input type="checkbox" name="ativo" value="1" @checked(old('ativo', (int) $agenda->ativo) == 1)>
              <span><strong>Sincronizar automaticamente</strong><small>Desligado, só roda pelo botão "Sincronizar agora" (e pelos botões das telas Usuários e Grupos).</small></span></label>
            <p class="entra-rotulo">Dias da semana</p>
            <div class="entra-dias" role="group" aria-label="Dias da semana">
              @foreach (Agenda::DIAS as $num => $rotulo)
                <label class="opcao"><input type="checkbox" name="dias[]" value="{{ $num }}" @checked(in_array($num, $dias, true))> <span>{{ $rotulo }}</span></label>
              @endforeach
            </div>
            <p class="entra-rotulo">Horários (horário de Brasília; até {{ Agenda::MAX_HORARIOS }})</p>
            <div class="entra-horarios">
              @foreach ($horarios as $i => $h)
                <input type="time" name="horarios[]" value="{{ $h }}" aria-label="Horário {{ $i + 1 }}">
              @endforeach
            </div>
            <small class="suave">Em cada dia marcado roda uma vez em cada horário. Se o servidor estiver parado na hora, roda assim que voltar (até {{ \App\Services\Entra\SincronizacaoEntra::TOLERANCIA_MIN }} minutos depois).</small>
          </fieldset>

          <fieldset>
            <legend>O que sincronizar</legend>
            <input type="hidden" name="usuarios" value="0">
            <label class="opcao"><input type="checkbox" name="usuarios" value="1" @checked(old('usuarios', (int) $agenda->usuarios) == 1)>
              <span><strong>Contas (usuários)</strong><small>Cadastra as contas novas do Entra ID (membros da organização, habilitadas).</small></span></label>
            <input type="hidden" name="grupos" value="0">
            <label class="opcao"><input type="checkbox" name="grupos" value="1" @checked(old('grupos', (int) $agenda->grupos) == 1)>
              <span><strong>Grupos de segurança e membros</strong><small>"Entra manda": nome, descrição e membros vêm do Entra. Grupo que some fica inativo; se voltar, fica ativo de novo. As contas são lidas antes, sempre.</small></span></label>
          </fieldset>

          <fieldset>
            <legend>Situação (ativo / desativado)</legend>
            <input type="hidden" name="espelhar_situacao" value="0">
            <label class="opcao"><input type="checkbox" name="espelhar_situacao" value="1" @checked(old('espelhar_situacao', (int) $agenda->espelhar_situacao) == 1)>
              <span><strong>Entra ID → portal: espelhar a situação</strong>
                <small>Conta habilitada no Entra = ativa no portal (as contas novas também chegam ativas, sem perfil: veem só as páginas de todos);
                  desabilitada ou apagada no Entra = desativada no portal (e os celulares desconectados). Quem foi desativado à mão só no portal não é reativado.
                  Trava: se mais de 20% dos ativos (mín. 10) fossem desativados de uma vez, nada é desativado e a execução avisa.</small></span></label>
            <input type="hidden" name="refletir_no_entra" value="0">
            <label class="opcao"><input type="checkbox" name="refletir_no_entra" value="1" @checked(old('refletir_no_entra', (int) $agenda->refletir_no_entra) == 1)>
              <span><strong>Portal → Entra ID: desativar/ativar também no Entra</strong>
                <small>Ao marcar Inativo (ou Ativo) no cadastro do usuário, a conta é desabilitada (ou habilitada) no Entra ID na hora —
                  a pessoa perde o acesso ao Office 365 (e-mail, Teams). Os administradores do portal ({{ implode(', ', config('oee.admins', [])) }}) nunca são desabilitados no Entra.
                  Precisa da permissão de APLICATIVO <code>User.EnableDisableAccount.All</code> (com consentimento do administrador) no registro do portal no Entra ID;
                  sem ela o portal avisa e a desativação fica só no portal.</small></span></label>
          </fieldset>

          <div class="acoes"><button class="botao" type="submit">@include('layouts.partials.icone', ['nome' => 'check']) Gravar configuração</button></div>
        </form>
      </section>

      <section class="cartao" id="mudancas" aria-labelledby="entra-mudancas-titulo">
        <div class="titulo-com-acao">
          <h2 id="entra-mudancas-titulo">Usuários e grupos ativados/desativados</h2>
          <form method="get" class="filtros entra-filtro" action="{{ route('admin.entra') }}#mudancas">
            <label>Ação
              <select name="acao" onchange="this.form.submit()">
                <option value="">Todas</option>
                @foreach (Mudanca::ACOES as $valor => $rotulo)
                  <option value="{{ $valor }}" @selected(request('acao') === $valor)>{{ $rotulo }}</option>
                @endforeach
              </select>
            </label>
          </form>
        </div>
        <div class="rolagem" tabindex="0" role="region" aria-label="Mudanças de situação">
          <table class="tabela">
            <thead><tr><th>Quando</th><th>Quem / grupo</th><th>Ação</th><th>Sentido</th><th>Motivo</th><th>Feito por</th></tr></thead>
            <tbody>
              @forelse ($mudancas as $m)
                <tr>
                  <td>@dataHora($m->data_hora)</td>
                  <td>
                    @if ($m->tipo === 'grupo')
                      @if ($m->grupo)<a href="{{ route('cadastros.grupos.edit', $m->grupo) }}">{{ $m->grupo->nome }}</a>@else — @endif <span class="etiqueta wm-neutro">Grupo</span>
                    @else
                      @if ($m->usuario)<a href="{{ route('cadastros.usuarios.edit', $m->usuario) }}">{{ $m->usuario->nome }}</a> <small class="suave">{{ $m->usuario->email }}</small>@else — @endif
                    @endif
                  </td>
                  <td><span class="etiqueta {{ str_starts_with($m->acao, 'erro') ? 'wm-erro' : (str_starts_with($m->acao, 'ativado') ? 'wm-ok' : 'wm-alerta') }}">{{ Mudanca::ACOES[$m->acao] ?? $m->acao }}</span></td>
                  <td>{{ Mudanca::SENTIDOS[$m->sentido] ?? $m->sentido }}</td>
                  <td class="quebra">{{ $m->detalhe }}</td>
                  <td>{{ $m->feitoPor?->nome ?? ($m->sincronizacao_id ? 'Sincronização nº '.$m->sincronizacao_id : 'Sincronização') }}</td>
                </tr>
              @empty
                <tr><td colspan="6">Nenhuma mudança de situação ainda.</td></tr>
              @endforelse
            </tbody>
          </table>
        </div>
        {{ $mudancas->links() }}
      </section>

      <section class="cartao" aria-labelledby="entra-exec-titulo">
        <h2 id="entra-exec-titulo">Últimas execuções</h2>
        <div class="rolagem" tabindex="0" role="region" aria-label="Últimas execuções">
          <table class="tabela">
            <thead><tr><th>Início</th><th>Fim</th><th>Origem</th><th>Situação</th><th>Resultado</th></tr></thead>
            <tbody>
              @forelse ($execucoes as $e)
                <tr>
                  <td>@dataHora($e->iniciado_em)</td>
                  <td>@if ($e->terminado_em) @dataHora($e->terminado_em) @else — @endif</td>
                  <td>{{ Execucao::ORIGENS[$e->origem] ?? $e->origem }}@if ($e->solicitadoPor) <small class="suave">por {{ $e->solicitadoPor->nome }}</small>@endif</td>
                  <td><span class="etiqueta {{ $etiquetaSituacao[$e->situacao] ?? 'wm-neutro' }}">{{ Execucao::SITUACOES[$e->situacao] ?? $e->situacao }}</span></td>
                  <td class="resultado">{{ $e->mensagem }}</td>
                </tr>
              @empty
                <tr><td colspan="5">Nenhuma execução ainda.</td></tr>
              @endforelse
            </tbody>
          </table>
        </div>
      </section>
    </div>

    <aside class="wm-detalhe-lado">
      <section class="cartao" aria-labelledby="entra-hist-titulo">
        <h2 id="entra-hist-titulo">Histórico da configuração</h2>
        @forelse ($historico as $h)
          <div class="entra-hist">
            <p><strong>@dataHora($h->alterado_em)</strong> <small class="suave">por {{ $h->alteradoPor?->nome ?? '—' }}</small></p>
            <p class="suave">{{ $h->resumo }}</p>
          </div>
        @empty
          <p class="suave">Nenhuma alteração ainda: vale o padrão (todo dia às 04:47, contas e grupos, sem espelhar a situação).</p>
        @endforelse
      </section>

      <section class="cartao wm-info" aria-labelledby="entra-ajuda-titulo">
        <h2 id="entra-ajuda-titulo">Como funciona</h2>
        <dl>
          <dt>Agenda</dt>
          <dd>O agendador do portal confere a cada minuto: no dia e horário marcados roda contas e grupos. "Sincronizar agora" entra na fila e começa em até 1 minuto.</dd>
          <dt>Permissões no Entra ID</dt>
          <dd>De APLICATIVO, com consentimento do administrador: <code>User.Read.All</code> (contas), <code>GroupMember.Read.All</code> (grupos) e, para refletir no Entra, <code>User.EnableDisableAccount.All</code>.</dd>
          <dt>Grupos</dt>
          <dd>O Entra ID não tem grupo "desativado": grupo que existe lá fica ativo; o que some fica inativo. Desativar um grupo no portal não muda nada no Entra.</dd>
        </dl>
      </section>
    </aside>
  </div>
</div>
@endsection
