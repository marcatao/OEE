@extends('layouts.portal')

@section('titulo', 'Editar usuário')

@section('conteudo')
<section class="cartao">
  {{-- Veio da Auditoria de acessos (17/12/2026): salvar ou cancelar volta para ela, com a pessoa aberta. --}}
  @php($voltarAuditoria = request('voltar', old('voltar')) === 'auditoria')
  <p class="trilha">Segurança › <a href="{{ route('cadastros.usuarios.index') }}">Usuários</a>@if ($voltarAuditoria) · <a href="{{ route('cadastros.auditoria', ['abrir' => $usuario->id]) }}">voltar para a Auditoria de acessos</a>@endif</p>
  <h1>{{ $usuario->nome }}</h1>

  <dl class="dados-curtos">
    <div><dt>E-mail</dt><dd>{{ $usuario->email }}</dd></div>
    <div><dt>Cadastrado em</dt><dd>@dataHora($usuario->criado_em)</dd></div>
    <div><dt>Último login</dt><dd>@dataHora($usuario->ultimo_login_em)</dd></div>
    <div><dt>Última página aberta</dt><dd>@dataHora($usuario->ultimo_acesso_em)@if ($usuario->ultimo_acesso_em) <a href="{{ route('cadastros.acessos-paginas', ['usuario' => $usuario->id]) }}">ver páginas</a>@endif</dd></div>
    {{-- Centro de custo que VALE (21/12/2026): o manual (Dados para documentos) no lugar do Entra ID, quando preenchido. --}}
    <div><dt>Centro de custo</dt><dd>{{ $usuario->centroCustoTexto() ?? '-' }}
      @if ($usuario->temCentroCustoManual())<span class="etiqueta sinc-sucesso">manual</span>
        <br><small class="suave">Entra ID: {{ $usuario->local_escritorio ?: 'não informado' }} (não vale)@if ($usuario->centro_custo_manual_em) · manual desde @dataHora($usuario->centro_custo_manual_em)@endif</small>
      @else<small class="suave">(do Entra ID)</small>@endif</dd></div>
    <div><dt>Departamento</dt><dd>{{ $usuario->departamento ?? '-' }}</dd></div>
    <div><dt>Gerente responsável</dt><dd>{{ $usuario->gerente_nome ?? '-' }}@if ($usuario->gerente_email) <small class="suave">{{ $usuario->gerente_email }}</small>@endif</dd></div>
    {{-- Situação no topo (14/12/2026); os botões são do formulário de baixo (atributo form). --}}
    <div class="usuario-situacao"><dt>Situação</dt><dd>
      <label class="opcao"><input type="radio" name="ativo" value="1" form="form-usuario" @checked(old('ativo', (int) $usuario->ativo) == 1)> <span>Ativo</span></label>
      <label class="opcao"><input type="radio" name="ativo" value="0" form="form-usuario" @checked(old('ativo', (int) $usuario->ativo) == 0)> <span>Inativo <small>bloqueia a entrada no portal na hora</small></span></label>
    </dd></div>
    {{-- Logoff automático (pedido do usuário em 21/12/2026; App\Services\Seguranca\LogoffAutomatico). --}}
    <div class="usuario-logoff"><dt><label for="logoff-automatico">Logoff automático (hh:mm)</label></dt><dd>
      <input type="time" id="logoff-automatico" name="logoff_automatico" form="form-usuario" value="{{ old('logoff_automatico', $usuario->logoff_automatico) }}">
      <small class="suave">Opcional. No horário, a sessão no portal e no aplicativo é encerrada e a pessoa volta para o login (pode entrar de novo). Vazio = sem logoff automático.</small>
    </dd></div>
    {{-- Situação da conta no Entra ID (Sincronização Entra ID, 18/12/2026). --}}
    <div><dt>Conta no Entra ID</dt><dd>
      @if ($usuario->entra_conta_habilitada === true) Habilitada
      @elseif ($usuario->entra_conta_habilitada === false) <span class="texto-alerta">Desabilitada (ou apagada)</span>
      @else <span class="suave">ainda não conferida</span>
      @endif
      @if ($usuario->entra_situacao_em)<small class="suave">desde @dataHora($usuario->entra_situacao_em)</small>@endif
      @if ($usuario->bloqueado_no_portal_em)<br><small class="suave">Desativado só no portal em @dataHora($usuario->bloqueado_no_portal_em): a sincronização não reativa.</small>@endif
    </dd></div>
  </dl>
  <p class="suave">Nome, e-mail, centro de custo (local de escritório), departamento e gerente vêm do Entra ID e são atualizados a cada login.</p>

  @if ($errors->any())<p class="aviso erro" role="alert">{{ $errors->first() }}</p>@endif

  <form method="post" action="{{ route('cadastros.usuarios.update', $usuario) }}" class="formulario-vertical" id="form-usuario">
    @csrf @method('put')
    @if ($voltarAuditoria)<input type="hidden" name="voltar" value="auditoria">@endif

    <fieldset>
      <legend>Perfis</legend>
      <p class="suave">Marque um ou mais. Sem nenhum perfil, o usuário entra no portal mas não vê nenhuma página.
        Cada perfil dá acesso a uma unidade (<strong>Manutenção</strong>, <strong>Tecnologia</strong> ou <strong>Ferramentaria</strong>):
        o usuário enxerga as máquinas, plantas, mantenedores e solicitações das unidades dos perfis dele, e os cadastros marcados como
        <strong>Todas</strong>. Para dar acesso a mais de uma unidade, marque perfis em cada uma. Só quem é <strong>Solicitante</strong>
        (ou administrador) de uma área abre solicitações de serviço (SS) para ela.</p>
      @php($perfisMarcados = old('perfis', \App\Support\PerfisLegados::expandir($usuario->perfisProprios())))
      @php($perfisDosGrupos = \App\Support\PerfisLegados::expandir($usuario->perfisDosGrupos()))
      <div class="perfis-areas">
      {{-- Ferramentaria na 2ª linha, ao lado de Webmaster (pedido do usuário em 17/12/2026); Manutenção (produção) também na
           2ª linha, junto delas (21/12/2026), para ocupar menos espaço. --}}
      @foreach (['tecnologia' => 'Tecnologia', 'portaria' => 'Portaria', 'faturamento' => 'Faturamento', 'rh' => 'Gestão de RH', 'manutencao' => 'Manutenção (produção)', 'ferramentaria' => 'Ferramentaria', 'webmaster' => 'Webmaster'] as $area => $tituloArea)
        <fieldset @class(["perfis-area", "perfis-area-linha2" => $area === "manutencao"])>
          <legend><span class="etiqueta unidade-{{ $area }}">{{ $tituloArea }}</span></legend>
          @foreach ($perfis as $valor => $perfil)
            @continue(($perfil['area'] ?? 'manutencao') !== $area)
            {{-- Perfil antigo (legado, ex.: Gestão de RH de antes de 17/12/2026): nunca aparece (pedido do usuário em 18/12/2026);
                 salvar o cadastro tira a linha antiga, que já não dava acesso. --}}
            @continue(! empty($perfil['legado']))
            <label class="opcao">
              <input type="checkbox" name="perfis[]" value="{{ $valor }}" @checked(in_array($valor, $perfisMarcados, true))>
              <span><strong>{{ $perfil['rotulo'] }}</strong>@if (in_array($valor, $perfisDosGrupos, true)) <span class="etiqueta sinc-sucesso">pelo grupo</span>@endif<small>{{ $perfil['descricao'] }}</small></span>
            </label>
          @endforeach
        </fieldset>
      @endforeach
      </div>
    </fieldset>

    <fieldset class="opcoes-linha">
      <legend>Aplicativo</legend>
      <input type="hidden" name="permite_app" value="0">
      <label class="opcao"><input type="checkbox" name="permite_app" value="1" @checked(old('permite_app', (int) $usuario->permite_app) == 1)>
        <span><strong>Permite mobile</strong><small>só quem tem esta marca entra no aplicativo {{ config('oee.nome') }} no celular; desmarcar desconecta os celulares dele na hora</small></span></label>
    </fieldset>

    {{-- Grupos e Páginas (14/12/2026): recolhidos, com o resumo no título; ao abrir, busca, filtro e os marcados no topo
         ([data-selecao] em componentes.js). Os campos continuam grupos[] e permissoes[]. --}}
    @php($marcados = array_map('intval', old('grupos', $usuario->grupos->pluck('id')->all())))
    @php($gruposOrdem = $grupos->sortBy(fn ($g) => [in_array((int) $g->id, $marcados, true) ? 0 : 1, $g->nome])->values())
    <details class="selecao" data-selecao>
      <summary><strong>Grupos</strong> · <span data-selecao-resumo>{{ count($marcados) }} {{ count($marcados) === 1 ? 'selecionado' : 'selecionados' }}</span>
        <small class="suave">de {{ $grupos->count() }}</small></summary>
      <p class="suave">Grupos marcados <strong>Entra ID</strong>: a inclusão e a exclusão de membros são feitas no Entra ID (a importação copia). Aqui só os grupos criados no portal. Perfis com <strong>pelo grupo</strong> vêm de um grupo do usuário.</p>
      @include('cadastros.usuarios._selecao-ferramentas', ['rotulo' => 'Buscar grupo pelo nome…'])
      <div class="grade-opcoes" data-selecao-lista>
      @forelse ($gruposOrdem as $grupo)
        <label class="opcao" data-selecao-item data-texto="{{ $grupo->nome }} {{ $grupo->descricao }}">
          <input type="checkbox" name="grupos[]" value="{{ $grupo->id }}" @checked(in_array((int) $grupo->id, $marcados, true)) @disabled($grupo->doEntra())>
          <span>{{ $grupo->nome }} @if ($grupo->doEntra())<span class="etiqueta">Entra ID</span>@endif @unless ($grupo->ativo)<small>(grupo inativo)</small>@endunless
            @if ($grupo->descricao)<small>{{ $grupo->descricao }}</small>@endif</span>
        </label>
      @empty
        <p class="suave">Nenhum grupo cadastrado. <a href="{{ route('cadastros.grupos.create') }}">Criar um grupo</a>.</p>
      @endforelse
      </div>
      <p class="suave" data-selecao-vazio hidden>Nenhum grupo com esse filtro.</p>
    </details>

    @php($diretas = old('permissoes', $permissoesDiretas))
    <details class="selecao" data-selecao>
      <summary><strong>Páginas liberadas só para este usuário</strong> · <span data-selecao-resumo>{{ count($diretas) }} {{ count($diretas) === 1 ? 'selecionada' : 'selecionadas' }}</span>
        <small class="suave">de {{ count($catalogo) }}</small></summary>
      <p class="suave">Além das páginas dos perfis e dos grupos. Vale só enquanto o usuário estiver ativo e com pelo menos um perfil.
        As marcadas como <strong>dados pessoais</strong> (controle de acessos da Segurança) não vêm com nenhum perfil, exceto o
        Administrador de Tecnologia: libere aqui ou num grupo.</p>
      @include('cadastros.usuarios._selecao-ferramentas', ['rotulo' => 'Buscar página ou menu…'])
      @foreach (\App\Support\MenusPermissoes::agrupar($catalogo) as $menu)
        <details class="selecao-grupo" data-selecao-grupo data-menu="{{ $menu['nome'] }}" @if (array_intersect(array_keys($menu['paginas']), $diretas)) open @endif>
          <summary>{{ $menu['nome'] }} <small class="suave" data-selecao-contagem></small></summary>
          <div class="grade-opcoes largas" data-selecao-lista>
          @foreach (collect($menu['paginas'])->sortBy(fn ($r, $c) => in_array($c, $diretas, true) ? 0 : 1) as $chave => $rotulo)
            <label class="opcao" data-selecao-item data-texto="{{ $rotulo }} {{ $menu['nome'] }}"><input type="checkbox" name="permissoes[]" value="{{ $chave }}" @checked(in_array($chave, $diretas, true))>
              <span>{{ $rotulo }} @include('partials.permissao-avisos')</span></label>
          @endforeach
          </div>
        </details>
      @endforeach
      <p class="suave" data-selecao-vazio hidden>Nenhuma página com esse filtro.</p>
    </details>

    {{-- Protheus recolhido por padrão (21/12/2026), como Grupos e Páginas; abre sozinho com erro nos campos. --}}
    <details class="selecao" id="protheus" @if ($errors->hasAny(['usuario_protheus', 'id_protheus'])) open @endif>
      <summary><strong>Protheus</strong> <small class="suave">(opcional)@if ($usuario->usuario_protheus || $usuario->id_protheus) · usuário {{ $usuario->usuario_protheus ?: '—' }} · ID {{ $usuario->id_protheus ?: '—' }}@else · não ligado @endif</small></summary>
      <p class="suave">Liga este usuário do portal ao usuário dele no Protheus.</p>
      <div class="campos">
        <label>Usuário Protheus
          <input name="usuario_protheus" maxlength="25" value="{{ old('usuario_protheus', $usuario->usuario_protheus) }}" placeholder="ex.: JSILVA" autocomplete="off">
          <small class="suave">Nome de login no Protheus.</small></label>
        <label>ID Protheus
          <input name="id_protheus" maxlength="20" value="{{ old('id_protheus', $usuario->id_protheus) }}" placeholder="ex.: 000123" autocomplete="off">
          <small class="suave">Código do usuário no Protheus.</small></label>
      </div>
    </details>

    {{-- Dados para documentos (14/12/2026): completam o termo de comodato do Inventário de TI na geração. Dado PESSOAL: só
         nesta tela da Segurança; RG, CPF e endereço gravados criptografados. --}}
    <details class="selecao" id="dados-documentos" @if ($errors->hasAny(['doc_nacionalidade', 'doc_rg', 'doc_cpf', 'doc_endereco', 'cc_manual']) || request()->query('documentos')) open @endif>
      <summary><strong>Dados para documentos</strong> <small class="suave">{{ $documentos && ($documentos->rg || $documentos->cpf || $documentos->endereco) ? 'preenchidos' : 'não preenchidos' }} · dado pessoal</small></summary>
      <p class="suave">Usados para completar o termo de comodato (comodatário e RG das testemunhas) quando ele é gerado. O cargo é o do perfil
        ({{ $usuario->cargo ?: 'sem cargo' }}). Só o Administrador de Tecnologia vê estes dados; RG, CPF e endereço ficam criptografados.</p>
      <div class="campos">
        <label>Nacionalidade <input name="doc_nacionalidade" maxlength="40" value="{{ old('doc_nacionalidade', $documentos?->nacionalidade) }}" placeholder="Brasileiro(a)" autocomplete="off"></label>
        <label>RG <input name="doc_rg" maxlength="30" value="{{ old('doc_rg', $documentos?->rg) }}" placeholder="00.000.000-0 SSP/SP" autocomplete="off"></label>
        <label>CPF <input name="doc_cpf" maxlength="14" inputmode="numeric" value="{{ old('doc_cpf', $documentos?->cpf) }}" placeholder="000.000.000-00" autocomplete="off"></label>
        {{-- Centro de custo manual (21/12/2026): preenchido, vale no lugar do Entra ID em todo o portal; vazio = o do Entra ID. --}}
        <label>Centro de custo (manual)
          <select name="cc_manual" data-busca="Buscar centro de custo por código ou nome…" data-rotulo="Centro de custo (manual)">
            <option value="">Vazio — vale o do Entra ID</option>
            @php($ccManual = (string) old('cc_manual', $usuario->centro_custo_manual))
            @foreach (\App\Support\AcessoOs::centrosCusto() as $c)<option value="{{ $c->codigo() }}" @selected($ccManual === $c->codigo())>{{ $c->codigo() }} — {{ $c->descricao() }}</option>@endforeach
          </select>
          <small class="suave">Vale no lugar do centro de custo do Entra ID.</small></label>
        <label class="largo">Endereço <input name="doc_endereco" maxlength="255" value="{{ old('doc_endereco', $documentos?->endereco) }}" placeholder="Rua, número, bairro – cidade/UF – CEP" autocomplete="off"></label>
      </div>
    </details>

    <div class="acoes">
      <button class="botao" type="submit">Salvar</button>
      <a class="botao secundario" href="{{ $voltarAuditoria ? route('cadastros.auditoria', ['abrir' => $usuario->id]) : route('cadastros.usuarios.index') }}">Cancelar</a>
    </div>
  </form>

  <h2>Celulares com o aplicativo</h2>
  @if ($celulares->isEmpty())
    <p class="suave">Nenhum celular conectado.</p>
  @else
  <div class="rolagem">
  <table class="tabela">
    <thead><tr><th>Celular</th><th>Versão</th><th>Conectado em</th><th>Último uso</th><th></th></tr></thead>
    <tbody>
    @foreach ($celulares as $c)
      <tr><td>{{ $c->dispositivo ?? '-' }}</td><td>{{ $c->versao_app ?? '-' }}</td><td>@dataHora($c->criado_em)</td><td>@dataHora($c->ultimo_uso_em)</td>
        <td><form method="post" action="{{ route('cadastros.usuarios.revogar-celular', [$usuario, $c->id]) }}" onsubmit="return confirm('Desconectar este celular?')">@csrf
          <button class="botao pequeno secundario" type="submit">Desconectar</button></form></td></tr>
    @endforeach
    </tbody>
  </table>
  </div>
  @endif

  <h2>Últimos acessos</h2>
  <div class="rolagem">
  <table class="tabela">
    <thead><tr><th>Data/hora</th><th>Resultado</th><th>IP</th></tr></thead>
    <tbody>
    @forelse ($acessos as $a)
      <tr><td>@dataHora($a->data_hora)</td>
        <td class="{{ $a->sucesso ? '' : 'erro' }}">{{ $a->sucesso ? 'Entrou' : 'Recusado' }}{{ $a->motivo ? ': '.$a->motivo : '' }}</td>
        <td>{{ $a->ip }}</td></tr>
    @empty
      <tr><td colspan="3">Sem acessos registrados.</td></tr>
    @endforelse
    </tbody>
  </table>
  </div>
</section>
@endsection
