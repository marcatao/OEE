{{-- Quadro da Auditoria de acessos com tudo o que um usuário abre e por quê (componentes.js 7: carregado só ao clicar). --}}
@use('App\Services\Seguranca\AuditoriaAcessos')
@php
  $u = $l['usuario'];
  $unidades = config('oee.unidades', []);
  $restritas = config('oee.permissoes_restritas', []);
  $podeEditar = auth()->user()->podeSeguranca();
@endphp
<div class="dc-topo aud-det-topo">
  <div class="aud-det-pessoa">
    @include('partials.avatar', ['usuario' => $u])
    <div>
      <h2>{{ $u->nome }}</h2>
      <p class="suave">{{ $u->email }}@if ($u->cargo) · {{ $u->cargo }}@endif @if ($u->departamento) · {{ $u->departamento }}@endif</p>
      <p><span class="aud-sit {{ $l['situacao'] }}">{{ AuditoriaAcessos::SITUACOES[$l['situacao']] }}</span></p>
    </div>
  </div>
  <div class="aud-det-acoes">
    @if ($podeEditar)
      <a class="botao" href="{{ route('cadastros.usuarios.edit', [$u, 'voltar' => 'auditoria']) }}">Editar usuário</a>
    @endif
    <button type="button" class="botao secundario pequeno" data-detalhe-fechar>Fechar</button>
  </div>
</div>
<div class="dc-corpo">
  {{-- Pontos que pedem conferência × informações (18/12/2026): mobile liberado não é problema. --}}
  @php
    $pontos = array_values(array_filter($l['atencao'], fn ($a) => ! AuditoriaAcessos::ehInformacao($a['tipo'])));
    $infos = array_values(array_filter($l['atencao'], fn ($a) => AuditoriaAcessos::ehInformacao($a['tipo'])));
  @endphp
  @if ($pontos)
    <div class="aud-bloco">
      <h3>Pontos de atenção</h3>
      <ul class="aud-atencao">
        @foreach ($pontos as $a)<li class="{{ AuditoriaAcessos::ATENCAO[$a['tipo']][1] }}">{{ $a['texto'] }}</li>@endforeach
      </ul>
    </div>
  @endif
  @if ($infos || ($l['fora_do_alcance'] ?? []))
    <div class="aud-bloco">
      <h3>Informações</h3>
      <ul class="aud-atencao">
        @foreach ($infos as $a)<li class="{{ AuditoriaAcessos::ATENCAO[$a['tipo']][1] }}">{{ $a['texto'] }}</li>@endforeach
        @if ($l['fora_do_alcance'] ?? [])
          <li class="neutro">
            <strong>Módulos que exigem perfil próprio</strong> (fora do alcance do "todas as páginas" do perfil; é o esperado,
            não é falha):
            @foreach ($l['fora_do_alcance'] as $perfilExigido => $paginasFora)
              <br>{{ $perfilExigido }}: {{ implode(', ', $paginasFora) }}.
            @endforeach
          </li>
        @endif
      </ul>
    </div>
  @endif

  {{-- Revisão periódica (recertificação): quem revisou, quando e se o acesso mudou depois. --}}
  @php
    $rev = $l['revisao'];
    [$revRotulo, $revCor] = AuditoriaAcessos::SITUACOES_REVISAO[$rev['situacao']];
  @endphp
  @if ($rev['situacao'] !== 'nao_se_aplica' || $historico->isNotEmpty())
    <div class="aud-bloco" id="revisao">
      <h3>Revisão dos acessos <span class="aud-al {{ $revCor }}">{{ $revRotulo }}</span></h3>
      <p class="suave aud-rev-texto">
        @if ($rev['ultima'])
          Última: @dataHora($rev['ultima']->revisado_em) por {{ $rev['ultima']->revisadoPor?->nome ?? '-' }}
          ({{ \App\Models\RevisaoAcesso::RESULTADOS[$rev['ultima']->resultado] }}).
          @if ($rev['situacao'] === 'mudou') Perfis, grupos ou liberações diretas mudaram depois dela: revise de novo.
          @elseif ($rev['proxima_em']) Próxima revisão recomendada até @dataHora($rev['proxima_em']) (a cada {{ $rev['prazo_dias'] }} dias). @endif
        @elseif ($rev['situacao'] !== 'nao_se_aplica')
          Os acessos desta pessoa nunca foram revisados. Revisão recomendada a cada {{ $rev['prazo_dias'] }} dias.
        @endif
        <br>A revisão só registra a conferência: nenhum acesso expira nem é retirado por ela.
      </p>
      @if ($rev['situacao'] !== 'nao_se_aplica')
        @if ($podeRevisar)
          <form method="post" action="{{ route('cadastros.auditoria.revisar', $u) }}" class="aud-rev-form">
            @csrf
            <fieldset>
              <legend>Resultado da revisão</legend>
              @foreach (\App\Models\RevisaoAcesso::RESULTADOS as $valor => $texto)
                <label class="opcao"><input type="radio" name="resultado" value="{{ $valor }}" required @checked($valor === 'adequado')> <span>{{ $texto }}</span></label>
              @endforeach
            </fieldset>
            <label>Observação <small class="suave">(obrigatória se precisar de ajuste)</small>
              <textarea name="observacao" rows="2" maxlength="500" placeholder="Ex.: conferido com o gestor; tirar a liberação direta de Empenhos OP"></textarea></label>
            <button class="botao" type="submit">Registrar revisão</button>
          </form>
        @else
          <p class="aviso info">Ninguém revisa os próprios acessos: peça a outra pessoa da auditoria.</p>
        @endif
      @endif
      @if ($historico->isNotEmpty())
        <details class="aud-rev-historico">
          <summary>Revisões anteriores ({{ $historico->count() }})</summary>
          <table class="tabela"><tbody>
            @foreach ($historico as $h)
              <tr><td style="white-space:nowrap">@dataHora($h->revisado_em)</td><td>{{ $h->revisadoPor?->nome ?? '-' }}</td>
                <td>{{ \App\Models\RevisaoAcesso::RESULTADOS[$h->resultado] ?? $h->resultado }}</td><td>{{ $h->observacao }}</td></tr>
            @endforeach
          </tbody></table>
        </details>
      @endif
    </div>
  @endif

  <div class="aud-bloco">
    <h3>Resumo
      @if (auth()->user()->pode('seguranca_historico'))<a href="{{ route('cadastros.acessos', ['usuario' => $u->id]) }}">Histórico de logins</a>@endif
    </h3>
    <dl class="aud-resumo">
      <div><dt>Páginas que abre</dt><dd>{{ count($l['abertas']) }} de {{ $totalPaginas }}</dd></div>
      <div><dt>Áreas (dados) que vê</dt><dd>{{ collect($l['areas'])->map(fn ($a) => $unidades[$a] ?? $a)->implode(', ') ?: 'nenhuma' }}</dd></div>
      <div><dt>Último uso</dt><dd>@if ($l['ultimo_uso'])@dataHora($l['ultimo_uso'])@else nunca @endif</dd></div>
      <div><dt>Último login</dt><dd>@dataHora($u->ultimo_login_em)</dd></div>
      <div><dt>Aplicativo (mobile)</dt><dd>{{ $u->permite_app ? 'Liberado' : 'Não' }}@if ($l['ultimo_app']) <small class="suave">(usou @dataHora($l['ultimo_app']))</small>@endif</dd></div>
      <div><dt>Cadastrado em</dt><dd>@dataHora($u->criado_em)</dd></div>
    </dl>
  </div>

  <div class="aud-bloco">
    <h3>Perfis</h3>
    @if ($l['perfis'])
      <table class="tabela"><tbody>
        @foreach ($l['perfis'] as $p)
          <tr><td><span @class(['aud-chip', 'admin' => $p['admin']])>{{ $p['rotulo'] }}</span></td>
            <td>{!! $p['grupos'] ? 'Pelo grupo <strong>'.e(implode(', ', $p['grupos'])).'</strong>' : 'Do próprio usuário' !!}</td>
            <td class="suave">@if ($p['grupos'])—@elseif ($p['desde'])desde @dataHora($p['desde']['em'])@if ($p['desde']['por']) por {{ $p['desde']['por'] }}@endif @else cadastro antigo (sem data) @endif</td></tr>
        @endforeach
      </tbody></table>
    @else
      <p class="suave">Nenhum perfil: abre só os módulos de todos os usuários ativos (Integra, Recursos humanos…).</p>
    @endif
  </div>

  <div class="aud-bloco">
    <h3>Grupos @if ($podeEditar)<a href="{{ route('cadastros.grupos.index') }}">Segurança › Grupos</a>@endif</h3>
    @if ($l['grupos'])
      <table class="tabela"><tbody>
        @foreach ($l['grupos'] as $g)
          <tr>
            <td>@if ($podeEditar)<a href="{{ route('cadastros.grupos.edit', $g['id']) }}">{{ $g['nome'] }}</a>@else{{ $g['nome'] }}@endif</td>
            <td>{{ $g['entra'] ? 'Entra ID' : 'Grupo do portal' }}</td>
            <td><span class="aud-sit {{ $g['ativo'] ? 'ativo' : 'bloqueado' }}">{{ $g['ativo'] ? 'Ativo' : 'Inativo' }}</span></td>
          </tr>
        @endforeach
      </tbody></table>
    @else
      <p class="suave">Não é membro de nenhum grupo.</p>
    @endif
  </div>

  @if ($l['diretas'])
    <div class="aud-bloco">
      <h3>Liberações diretas <small class="suave">fora dos grupos — prefira dar a página por grupo</small></h3>
      <table class="tabela"><tbody>
        @foreach ($l['diretas'] as $chave)
          @php $desde = $l['diretas_desde'][$chave] ?? null; @endphp
          <tr><td title="{{ config('oee.permissoes')[$chave] ?? $chave }}">{{ AuditoriaAcessos::rotuloCurto($chave) }}</td>
            <td class="suave">@if ($desde && $desde['em'])desde @dataHora($desde['em'])@if ($desde['por']) por {{ $desde['por'] }}@endif @else sem data @endif</td></tr>
        @endforeach
      </tbody></table>
    </div>
  @endif

  <div class="aud-bloco" data-aud-paginas>
    <h3>Páginas por menu
      <label><input type="checkbox" onchange="this.closest('[data-aud-paginas]').classList.toggle('aud-so-abertas', this.checked)"> Só as que abre</label>
    </h3>
    <p>
      <span class="aud-origem perfil">Perfil</span><span class="aud-origem grupo">Grupo</span><span class="aud-origem direto">Liberação direta</span>
      <span class="aud-origem todos">Todos os ativos</span><span class="aud-origem restrita">Restrita</span><span class="aud-origem sem-efeito"><s>Recebe e não abre</s></span><span class="aud-origem todos">Exige perfil próprio (esperado)</span>
    </p>
    @foreach ($catalogo as $menu)
      @php($n = count(array_intersect(array_keys($menu['paginas']), $l['abertas'])))
      <details class="aud-menu" @if ($n) open @endif>
        <summary><span>{{ $menu['nome'] }}</span><small>{{ $n }} de {{ count($menu['paginas']) }}</small></summary>
        @foreach ($menu['paginas'] as $chave => $rotulo)
          @php($r = $l['paginas'][$chave])
          @php($recebe = AuditoriaAcessos::semEfeito($r))
          <div @class(['aud-pag', 'negada' => ! $r['pode']])>
            <span @class(['ic', 'sim' => $r['pode'], 'bloq' => $recebe, 'nao' => ! $r['pode'] && ! $recebe]) aria-label="{{ $r['pode'] ? 'Abre' : 'Não abre' }}">{{ $r['pode'] ? '✓' : ($recebe ? '!' : '–') }}</span>
            <span title="{{ $rotulo }}">{{ AuditoriaAcessos::rotuloCurto($chave) }}</span>
            <span class="orig">@include('cadastros.auditoria._origens', ['r' => $r, 'restrita' => in_array($chave, $restritas, true)])</span>
          </div>
        @endforeach
      </details>
    @endforeach
  </div>
</div>
