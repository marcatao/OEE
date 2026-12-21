{{-- Campos da SS (abertura, edição e revisão do aprovador no detalhe), em etapas: para quem → onde → o que → detalhes.
     Variáveis: $ss, $unidadesSs, $maquinas, $ferramentas, $itensTi, $ativos, $componentes, $locais, $areas, $centros, $ccUsuario, $sugestoes, $trocaSolicitante (opcional). Precisa estar dentro de um <form>. --}}
@use('App\Models\Manutencao\SolicitacaoServico')
@php($unidadeAtual = (string) old('unidade', $ss->unidade ?: (count($unidadesSs) === 1 ? $unidadesSs[0] : '')))
@php($ferramentas ??= collect())
@php($trocaSolicitante ??= [])
@php($unidadesTroca ??= array_values(array_unique(array_merge(...array_values(array_map(fn ($p) => $p['unidades'], $trocaSolicitante)) ?: [[]]))))
@php($unidadesEuMesmo ??= \App\Support\AcessoOs::unidadesSolicitante(auth()->user()))
@php($itensTi ??= collect())
@php($ativos ??= collect())
{{-- A SS revisada que já tinha um ativo (mesmo desativado depois) continua com ele na lista. --}}
@php($ativoDaSs = $ss->ativo_manutencao_id && ! $ativos->contains('id', (int) $ss->ativo_manutencao_id) ? $ss->ativoManutencao : null)
@php($ativos = $ativoDaSs ? $ativos->push($ativoDaSs) : $ativos)
@php($componentes ??= collect())
{{-- A SS revisada que já tinha um componente (mesmo desativado depois) continua com ele na lista. --}}
@php($componenteDaSs = $ss->componente_id && ! $componentes->contains('id', (int) $ss->componente_id) ? $ss->componente : null)
@php($componentes = $componenteDaSs ? $componentes->push($componenteDaSs) : $componentes)
@php($locais ??= collect())
{{-- A SS revisada que já tinha um local (mesmo desativado depois) continua com ele na lista. --}}
@php($localDaSs = $ss->local_id && ! $locais->contains('id', (int) $ss->local_id) ? $ss->local : null)
@php($locais = $localDaSs ? $locais->push($localDaSs) : $locais)
{{-- A SS revisada que já tinha uma ferramenta (de uma unidade que não oferece mais a opção) continua com ela na lista. --}}
@php($ferramentaDaSs = $ss->ferramenta_id && ! $ferramentas->contains('id', (int) $ss->ferramenta_id) ? $ss->ferramenta : null)
@php($ferramentas = $ferramentaDaSs ? $ferramentas->push($ferramentaDaSs) : $ferramentas)
@php($ferramentasMolde ??= collect())
{{-- A SS revisada que já tinha uma ferramenta/molde do portal (mesmo desativada depois) continua com ela na lista. --}}
@php($moldeDaSs = $ss->ferramenta_molde_id && ! $ferramentasMolde->contains('id', (int) $ss->ferramenta_molde_id) ? $ss->ferramentaMolde : null)
@php($ferramentasMolde = $moldeDaSs ? $ferramentasMolde->push($moldeDaSs) : $ferramentasMolde)
{{-- "O chamado é para:" (14/12/2026, regra única App\Support\RecursosChamado): o da SS; na abertura, o padrão da unidade. --}}
@php($recursoDaSs = \App\Support\RecursosChamado::doChamado($ss))
@php($recursoAtual = (string) old('recurso', $recursoDaSs ?: \App\Support\RecursosChamado::padrao($unidadeAtual)))
    <input type="hidden" name="apontamento_estado_id" value="{{ old('apontamento_estado_id', $ss->apontamento_estado_id) }}">
    <input type="hidden" name="ordem_producao_id" value="{{ old('ordem_producao_id', $ss->ordem_producao_id) }}">

    <fieldset class="ss-etapa">
      <legend><span class="ss-passo">1</span> Para quem é o serviço</legend>
      <p class="suave ss-ajuda">Escolha a unidade e a área que vai executar. Só aparecem as unidades liberadas para você.</p>
      <div class="campos ss-campos alinhar-topo">
        <label class="largo-2">Unidade
          <select name="unidade" id="ss-unidade" required>
            @if (count($unidadesSs) !== 1)<option value="">Escolha a unidade…</option>@endif
            @foreach ($unidadesSs as $un)<option value="{{ $un }}" @selected($unidadeAtual === $un)>{{ config('oee.unidades')[$un] ?? $un }}</option>@endforeach
          </select>
        </label>
        <label class="largo-2">Área executante
          <select name="area_executante_id" id="ss-area" required>
            <option value="">Escolha a área…</option>
            @foreach ($areas as $a)
              <option value="{{ $a->id }}" data-unidade="{{ $a->unidade }}" @selected((int) old('area_executante_id', $ss->area_executante_id) === $a->id)>{{ $a->nome }}</option>
            @endforeach
          </select>
          <small id="ss-area-info" class="suave"></small>
        </label>
        @if ($unidadesTroca)
          {{-- Abrir em nome de outra pessoa: só nas unidades em que o login tem cadastro de mantenedor ativo. Onde ele não é
               Solicitante, "Eu mesmo" sai e a escolha é obrigatória (data-eu = unidades em que pode ser ele mesmo). --}}
          <label class="largo-2" id="ss-solicitante-campo" data-unidades="{{ implode(',', $unidadesTroca) }}" data-eu="{{ implode(',', $unidadesEuMesmo) }}" data-nome="{{ auth()->user()->nome }}" hidden>Solicitante
            <select name="solicitante_id" id="ss-solicitante" data-busca="Buscar solicitante por nome…" data-rotulo="Solicitante">
              <option value="" data-cc="{{ $ccUsuario }}" data-eu-mesmo>Eu mesmo — {{ auth()->user()->nome }}</option>
              @foreach ($trocaSolicitante as $id => $p)
                @continue($id === (int) auth()->id())
                <option value="{{ $id }}" data-unidades="{{ implode(',', $p['unidades']) }}" data-cc="{{ $p['cc'] }}" @selected((int) old('solicitante_id') === $id)>{{ $p['nome'] }}{{ $p['detalhe'] !== '' ? ' — '.$p['detalhe'] : '' }}</option>
              @endforeach
            </select>
            <small class="suave" id="ss-solicitante-ajuda">Abrir em nome de outra pessoa (solicitantes ativos desta unidade).</small>
          </label>
        @endif
      </div>
    </fieldset>

    <fieldset class="ss-etapa ss-etapa-onde">
      {{-- Visual da etapa (15/12/2026, pedido do usuário): passo + ícone de camadas + título e subtítulo alinhados; "O chamado
           é para:" numa faixa de largura total; Local e Centro de custo lado a lado (um embaixo do outro em tela estreita). --}}
      <legend><span class="ss-passo">2</span>@include('layouts.partials.icone', ['nome' => 'camadas', 'classe' => 'ss-etapa-icone']) Onde</legend>
      <p class="suave ss-ajuda ss-subtitulo">Selecione o local onde o serviço será realizado.</p>
      {{-- O chamado é para: as opções da unidade escolhida (RecursosChamado::POR_UNIDADE); os campos de baixo mudam com ela.
           Com máquina, o centro de custo vem do cadastro dela; nos outros casos, informe (ou vem do item/ativo/local). --}}
      <div class="ss-chamado-para">
        <label for="ss-recurso">@include('layouts.partials.icone', ['nome' => 'camadas']) O chamado é para:</label>
        <select name="recurso" id="ss-recurso" required data-rotulo="O chamado é para" data-padrao='@json(\App\Support\RecursosChamado::PADRAO)' data-sem-risco="{{ implode(',', \App\Support\RecursosChamado::SEM_RISCO) }}">
          <option value="">Escolha…</option>
          @foreach (\App\Support\RecursosChamado::ROTULOS as $valor => $rotulo)
            <option value="{{ $valor }}" data-unidades="{{ implode(',', \App\Support\RecursosChamado::unidadesDo($valor)) }}" @if ($valor === $recursoDaSs) data-fixa="1" @endif @selected($recursoAtual === $valor)>{{ $rotulo }}</option>
          @endforeach
        </select>
        <small id="ss-recurso-info" class="suave">Escolha primeiro a unidade.</small>
      </div>
      <div class="campos ss-campos alinhar-topo" id="ss-onde-campos">
        <label class="largo-2" id="ss-ativo-campo" hidden>Ativo (não produtivo)
          <select name="ativo_manutencao_id" id="ss-ativo" data-busca="Buscar ativo por código, descrição, tipo ou local…" data-rotulo="Ativo">
            <option value="">Escolha o ativo…</option>
            @foreach ($ativos as $at)
              <option value="{{ $at->id }}" data-unidade="{{ $at->unidade }}" data-cc="{{ trim((string) $at->centro_custo) }}" @selected((int) old('ativo_manutencao_id', $ss->ativo_manutencao_id) === (int) $at->id)>{{ $at->codigo }} — {{ $at->descricao }}{{ $at->tipo ? ' · '.$at->tipo : '' }}{{ $at->nomeDoLocal() ? ' · '.$at->nomeDoLocal() : '' }}</option>
            @endforeach
          </select>
          <small id="ss-ativo-info" class="suave"></small>
        </label>
        <label class="largo-2" id="ss-item-campo" hidden>Item do inventário de TI
          <select name="item_ti_id" id="ss-item" data-busca="Buscar item por patrimônio, descrição ou responsável…">
            <option value="">Escolha o item…</option>
            @foreach ($itensTi as $it)
              <option value="{{ $it->id }}" data-unidade="{{ $it->unidade }}" data-cc="{{ trim((string) $it->centro_custo) }}" data-busca-extra="{{ \App\Support\AcessoOs::buscaItemTi($it) }}" @selected((int) old('item_ti_id', $ss->item_ti_id) === $it->id)>{{ \App\Support\AcessoOs::rotuloItemTi($it) }}</option>
            @endforeach
          </select>
          <small id="ss-item-info" class="suave"></small>
        </label>
        {{-- Ferramenta / molde (17/12/2026): o cadastro do portal (Ferramentaria › Ferramentas / moldes). A SS antiga que guarda
             a ferramenta da SH4 continua com ela até escolher outra (o campo fica opcional nesse caso). --}}
        @php($ferramentaSh4 = $ss->ferramenta_id && ! $ss->ferramenta_molde_id ? $ss->ferramenta : null)
        <label class="largo-2" id="ss-ferramenta-campo" hidden>Ferramenta / molde
          <select name="ferramenta_molde_id" id="ss-ferramenta" data-busca="Buscar ferramenta/molde por código ou descrição…" data-rotulo="Ferramenta / molde" @if ($ferramentaSh4) data-opcional="1" @endif>
            <option value="">Escolha a ferramenta/molde…</option>
            @foreach ($ferramentasMolde as $f)
              <option value="{{ $f->id }}" data-unidade="{{ $f->unidade }}" @selected((int) old('ferramenta_molde_id', $ss->ferramenta_molde_id) === (int) $f->id)>{{ $f->codigo }} — {{ $f->descricao }}{{ $f->ativo ? '' : ' (inativa)' }}</option>
            @endforeach
          </select>
          @if ($ferramentaSh4)<small class="suave">Esta SS foi aberta com a ferramenta {{ $ferramentaSh4->codigo() }} — {{ trim($ferramentaSh4->h4_descri) }} (Protheus): continua com ela se nada for escolhido.</small>@endif
          <small id="ss-ferramenta-info" class="suave"></small>
        </label>
        <label class="largo-2" id="ss-maquina-campo">Máquina
          <select name="maquina_id" id="ss-maquina" data-busca="Buscar máquina por código ou nome…">
            <option value="" data-cc="">Sem máquina (só o componente)</option>
            @foreach ($maquinas as $m)
              <option value="{{ $m->id }}" data-cc="{{ trim((string) $m->centro_custo) }}" data-unidade="{{ $m->unidade }}" @if ($m->fixa) data-fixa="1" @endif @selected((int) old('maquina_id', $ss->maquina_id) === (int) $m->id)>{{ $m->codigo }} — {{ $m->nome }}{{ $m->ativo ? '' : ' (inativa)' }}{{ $m->de_outra_unidade ? ' (de outra unidade: '.(config('oee.unidades')[$m->unidade] ?? $m->unidade).')' : '' }}</option>
            @endforeach
          </select>
          <small id="ss-maquina-info" class="suave"></small>
          @if (! empty($avisoMaquina))<small class="aviso-maquina-ss" role="status">{{ $avisoMaquina }}</small>@endif
        </label>
        {{-- Componente ("submáquina", 09/12/2026): só em "Máquina / Componentes da máquina", com ou sem a máquina; lista TODOS os
             componentes ativos da unidade (não filtra pela máquina) e mostra onde cada um está hoje. --}}
        <label class="largo-2" id="ss-componente-campo">Componente
          <select name="componente_id" id="ss-componente" data-busca="Buscar componente por código ou descrição…" data-rotulo="Componente">
            <option value="">Sem componente</option>
            @foreach ($componentes as $co)
              <option value="{{ $co->id }}" data-unidade="{{ $co->unidade }}" @selected((int) old('componente_id', $ss->componente_id) === (int) $co->id)>{{ $co->codigo }} — {{ $co->descricao }} {{ \App\Support\AcessoOs::ondeEstaComponente($co) }}{{ $co->ativo ? '' : ' (inativo)' }}</option>
            @endforeach
          </select>
          <small id="ss-componente-info" class="suave"></small>
        </label>
        {{-- Local (sala, banheiro, escritório…, 09/12/2026): em todas as unidades, sozinho ou junto do recurso escolhido
             acima (ex.: projetor da sala de reunião). Lista os ativos da unidade escolhida e os de "Todas". --}}
      </div>
      <div class="campos ss-campos alinhar-topo ss-onde-dupla">
        <label class="largo-2" id="ss-local-campo"><span class="ss-rotulo-icone">@include('layouts.partials.icone', ['nome' => 'pin']) Local (opcional)</span>
          <select name="local_id" id="ss-local" data-busca="Buscar local por código, nome, tipo ou edificação…" data-rotulo="Local">
            <option value="" data-cc="">Sem local específico</option>
            @foreach ($locais as $lo)
              <option value="{{ $lo->id }}" data-unidade="{{ $lo->unidade }}" data-cc="{{ trim((string) $lo->centro_custo) }}" @selected((int) old('local_id', $ss->local_id) === (int) $lo->id)>{{ $lo->rotulo() }}{{ $lo->ativo ? '' : ' (inativo)' }}</option>
            @endforeach
          </select>
          {{-- 21/12/2026 (pedido do usuário): o Local não é obrigatório; a dica diz isso. --}}
          <small class="suave">Não é obrigatório: preencha só se o serviço for num lugar específico (sala, banheiro, escritório…).</small>
          <small id="ss-local-info" class="suave"></small>
        </label>
        <label class="largo-2"><span class="ss-rotulo-icone">@include('layouts.partials.icone', ['nome' => 'banco']) Centro de custo</span>
          @php($ccAtual = old('centro_custo', trim((string) $ss->centro_custo) ?: (string) $ccUsuario))
          <select name="centro_custo" id="ss-cc" data-busca="Buscar centro de custo por código ou nome…">
            <option value="">Escolha o centro de custo…</option>
            @foreach ($centros as $c)<option value="{{ $c->codigo() }}" @selected($ccAtual === $c->codigo())>{{ $c->codigo() }} — {{ $c->descricao() }}</option>@endforeach
          </select>
          <small id="ss-cc-info" class="suave"></small>
        </label>
      </div>
    </fieldset>

    <fieldset class="ss-etapa">
      <legend><span class="ss-passo">3</span> O que precisa</legend>
      <div class="campos ss-campos">
        <label class="largo-2">Título resumido
          <input name="titulo" id="ss-titulo" required maxlength="120" value="{{ old('titulo', $ss->titulo) }}" placeholder="Ex.: Vazamento de óleo no cilindro da injetora">
        </label>
        {{-- Sugestões preenchem SÓ o título (a descrição da etapa 4 é independente). Só depois de escolher a unidade e só
             as dela (e de "Todas"); primeiro as da máquina e do local escolhidos — regra SugestaoDescricao::escolher,
             a mesma do app (EstadoAbrirSs). Os botões são montados pelo JS abaixo. --}}
        <div class="ss-sugestoes" id="ss-sugestoes" role="group" aria-label="Sugestões para o título" hidden>
          <small class="suave">Sugestões para o título (clique para usar):</small><span id="ss-sugestoes-botoes"></span>
        </div>
        <script type="application/json" id="ss-sugestoes-dados">@json($sugestoes)</script>
        <label>Tipo
          {{-- Nova SS (17/12/2026): o Tipo acompanha o "O chamado é para" (Serviço geral → Serviço geral; Máquina ou item
               de TI → Corretiva); a pessoa pode trocar depois. Na edição não muda sozinho. --}}
          {{-- Tipos de cada unidade (17/12/2026): Ferramentaria = Corretiva, Troca de formação e Andamento; as outras, os de
               antes (SolicitacaoServico::tiposDaUnidade). O que a SS já é fica sempre (data-fixa). --}}
          @php($unidadesDoTipo = fn ($t) => collect(\App\Support\Unidades::areas())->filter(fn ($un) => isset(SolicitacaoServico::tiposDaUnidade($un)[$t]))->implode(','))
          <select name="tipo" id="ss-tipo" required @unless ($ss->exists) data-tipo-automatico='@json(['geral' => 'servico_geral', 'maquina' => 'corretiva', 'item_ti' => 'corretiva'])' @endunless>
            @foreach (SolicitacaoServico::TIPOS_TODOS as $valor => $rotulo)<option value="{{ $valor }}" data-unidades="{{ $unidadesDoTipo($valor) }}" @if ($ss->tipo === $valor) data-fixa="1" @endif @selected(old('tipo', $ss->tipo) === $valor)>{{ $rotulo }}</option>@endforeach
          </select>
        </label>
        <label>Prioridade
          <select name="prioridade" required>
            @foreach (SolicitacaoServico::PRIORIDADES as $valor => $rotulo)<option value="{{ $valor }}" @selected(old('prioridade', $ss->prioridade) === $valor)>{{ $rotulo }}</option>@endforeach
          </select>
        </label>
      </div>
      <div class="ss-alertas">
        <label class="ss-alerta ss-alerta-parada">
          <input type="checkbox" name="maquina_parada" value="1" @checked(old('maquina_parada', $ss->maquina_parada))>
          <span class="ss-alerta-icone">@include('layouts.partials.icone', ['nome' => 'alerta'])</span>
          <span><strong>Máquina parada</strong><small>O problema parou a máquina ou o equipamento.</small></span>
        </label>
        <label class="ss-alerta ss-alerta-risco">
          <input type="checkbox" name="risco_integridade" value="1" @checked(old('risco_integridade', $ss->risco_integridade))>
          <span class="ss-alerta-icone">@include('layouts.partials.icone', ['nome' => 'alerta'])</span>
          <span><strong>Oferece risco à integridade</strong><small>Risco para pessoas, para o meio ambiente ou de dano ao equipamento.</small></span>
        </label>
      </div>
    </fieldset>

    <fieldset class="ss-etapa">
      <legend><span class="ss-passo">4</span> Conte o problema ou o serviço</legend>
      <textarea name="descricao" rows="6" maxlength="2000" required id="ss-descricao" placeholder="O que está acontecendo, desde quando, o que já foi feito…">{{ old('descricao', $ss->descricao) }}</textarea>
      {{-- Fotos e vídeos da abertura também na aprovação (21/12/2026; todas as unidades, 1ª e 2ª da Ferramentaria). --}}
      @if (! empty($revisar) && $ss->exists && $ss->anexos->isNotEmpty())
        <p class="suave ss-anexos-titulo">Fotos e vídeos da abertura ({{ $ss->anexos->count() }}) — clique para ampliar</p>
        @include('manutencao.solicitacoes._anexos')
      @endif
    </fieldset>

    {{-- Prazo de entrega (17/12/2026): só na Ferramentaria, OPCIONAL; aparece na abertura e nas duas aprovações. --}}
    <fieldset class="ss-etapa ss-etapa-prazo" id="ss-prazo-etapa" @if ((string) $unidadeAtual !== 'ferramentaria') hidden @endif>
      <legend><span class="ss-passo">5</span> Qual o prazo para entrega? <small class="suave">(opcional)</small></legend>
      <p class="suave ss-ajuda">(Se basear na quantidade de dias de estoque)</p>
      <label class="ss-prazo-campo">Prazo de entrega
        <input type="date" name="prazo_entrega" id="ss-prazo" data-rotulo="Prazo para entrega" value="{{ old('prazo_entrega', $ss->prazo_entrega?->format('Y-m-d')) }}"
          @unless ($ss->prazo_entrega) min="{{ now(config('oee.fuso_exibicao'))->format('Y-m-d') }}" @endunless>
      </label>
    </fieldset>
<script>
  (function () {
    var ccUsuario = @json((string) $ccUsuario);
    var unidade = document.getElementById('ss-unidade'), area = document.getElementById('ss-area'), areaInfo = document.getElementById('ss-area-info');
    var maquina = document.getElementById('ss-maquina'), cc = document.getElementById('ss-cc'), info = document.getElementById('ss-cc-info');
    var maquinaInfo = document.getElementById('ss-maquina-info');
    function temOpcao(v) { return v && Array.prototype.some.call(cc.options, function (o) { return o.value === v; }); }

    // Máquina com CC: usa o dela e trava (o servidor também força). Sem máquina ou máquina sem CC: o do solicitante
    // (se tiver) e libera; sem nenhum, é obrigatório escolher.
    function aplicarMaquina(inicio) {
      var ccMaq = maquina.selectedOptions[0] ? maquina.selectedOptions[0].dataset.cc : '';
      if (ccMaq) {
        if (!temOpcao(ccMaq)) { var o = new Option(ccMaq + ' (da máquina)', ccMaq); cc.add(o); }
        cc.value = ccMaq; cc.disabled = true; cc.required = false;
        info.textContent = 'Centro de custo do cadastro da máquina.';
      } else {
        if (cc.disabled || !inicio) cc.value = temOpcao(ccUsuario) ? ccUsuario : (inicio ? cc.value : '');
        cc.disabled = false; cc.required = true;
        info.textContent = cc.value && cc.value === ccUsuario ? 'Centro de custo do cadastro do solicitante.' : (cc.value ? '' : 'Obrigatório: busque pelo código ou nome.');
      }
      cc.dispatchEvent(new Event('change'));
    }

    // Lista só o que é da unidade escolhida (e o cadastrado para "Todas"). Guarda as opções para poder voltar.
    function filtro(select, vazio) {
      var todas = Array.prototype.slice.call(select.options).filter(function (o) { return o.value !== ''; });
      return function (un, inicio) {
        var atual = select.value;
        todas.forEach(function (o) { if (o.parentNode) o.remove(); });
        // A máquina que a SS já tem (data-fixa) fica sempre, mesmo de outra unidade (10/12/2026).
        var cabem = todas.filter(function (o) { return o.dataset.fixa || (un && (o.dataset.unidade === un || o.dataset.unidade === 'ambos')); });
        cabem.forEach(function (o) { select.add(o); });
        var continua = cabem.some(function (o) { return o.value === atual; });
        select.value = continua ? atual : '';
        if (!continua && atual && !inicio) select.dispatchEvent(new Event('change'));
        return cabem.length;
      };
    }
    var ferramenta = document.getElementById('ss-ferramenta'), recurso = document.getElementById('ss-recurso');
    var itemTi = document.getElementById('ss-item'), itemInfo = document.getElementById('ss-item-info');
    var ativoSel = document.getElementById('ss-ativo'), ativoInfo = document.getElementById('ss-ativo-info');
    var campos = { maquina: document.getElementById('ss-maquina-campo'), ferramenta: document.getElementById('ss-ferramenta-campo'), item_ti: document.getElementById('ss-item-campo'), ativo: document.getElementById('ss-ativo-campo') };
    var selects = { maquina: maquina, ferramenta: ferramenta, item_ti: itemTi, ativo: ativoSel };
    var ferramentaInfo = document.getElementById('ss-ferramenta-info');
    var componente = document.getElementById('ss-componente'), componenteCampo = document.getElementById('ss-componente-campo'), componenteInfo = document.getElementById('ss-componente-info');
    var filtrarComponentes = filtro(componente);
    var filtrarAreas = filtro(area), filtrarMaquinas = filtro(maquina), filtrarFerramentas = filtro(ferramenta), filtrarItens = filtro(itemTi), filtrarAtivos = filtro(ativoSel);

    // "O chamado é para:" (14/12/2026, RecursosChamado): só as opções da unidade (a que a SS já é fica sempre); trocar de
    // unidade volta ao padrão dela (Tecnologia = item de TI) ou ao vazio. Cada opção mostra só os campos dela; local e
    // centro de custo valem para todas. "Serviço geral" = só local + centro de custo.
    var recursoInfo = document.getElementById('ss-recurso-info');
    var opcoesRecurso = Array.prototype.slice.call(recurso.options).filter(function (o) { return o.value !== ''; });
    var padraoRecurso = JSON.parse(recurso.dataset.padrao || '{}'), semRisco = (recurso.dataset.semRisco || '').split(',');
    var risco = document.querySelector('.ss-alerta-risco');
    function opcoesDaUnidade(un, inicio) {
      var atual = recurso.value;
      opcoesRecurso.forEach(function (o) { if (o.parentNode) o.remove(); });
      var cabem = opcoesRecurso.filter(function (o) { return o.dataset.fixa || (un && o.dataset.unidades.split(',').indexOf(un) >= 0); });
      cabem.forEach(function (o) { recurso.add(o); });
      var continua = cabem.some(function (o) { return o.value === atual; });
      var padrao = padraoRecurso[un] && cabem.some(function (o) { return o.value === padraoRecurso[un]; }) ? padraoRecurso[un] : '';
      // Uma opção só (Ferramentaria = Ferramenta / molde, 17/12/2026): já escolhida e travada.
      var unica = un && cabem.length === 1 ? cabem[0].value : '';
      recurso.value = unica || (continua ? atual : padrao);
      recurso.disabled = !un;
      recurso.options[0].hidden = !!unica;
      recurso.classList.toggle('ss-recurso-travado', !!unica);
      recurso.setAttribute('aria-readonly', unica ? 'true' : 'false');
      recurso.options[0].textContent = un ? 'Escolha…' : 'Escolha primeiro a unidade';
    }
    var tipoSs = document.getElementById('ss-tipo'), recursoAnterior = recurso.value;
    var tipoPorRecurso = tipoSs && tipoSs.dataset.tipoAutomatico ? JSON.parse(tipoSs.dataset.tipoAutomatico) : null;
    function aplicarRecurso(inicio) {
      var un = unidade.value;
      opcoesDaUnidade(un, inicio);
      // Nova SS: Tipo pela escolha (só quando a escolha MUDA; a pessoa pode trocar o Tipo depois).
      if (tipoPorRecurso && !inicio && recurso.value !== recursoAnterior && tipoPorRecurso[recurso.value]) { tipoSs.value = tipoPorRecurso[recurso.value]; }
      recursoAnterior = recurso.value;
      var nFerr = filtrarFerramentas(un, inicio), nItens = filtrarItens(un, inicio), nAtivos = filtrarAtivos(un, inicio);
      var escolhido = recurso.value;
      recursoInfo.textContent = !un ? 'Escolha primeiro a unidade.' : (recurso.classList.contains('ss-recurso-travado') ? 'Fixo nesta unidade.' : (escolhido ? '' : 'Obrigatório: os campos de baixo mudam conforme a escolha.'));
      Object.keys(campos).forEach(function (k) {
        campos[k].hidden = k !== escolhido;
        if (k !== 'maquina') selects[k].required = k === escolhido && !selects[k].dataset.opcional;
        if (k !== escolhido && selects[k].value) { selects[k].value = ''; selects[k].dispatchEvent(new Event('change')); }
      });
      ferramentaInfo.textContent = escolhido === 'ferramenta' ? (nFerr ? nFerr + ' ferramenta(s)/molde(s) desta unidade.' : 'Nenhuma ferramenta/molde desta unidade (no cadastro da ferramenta, a unidade precisa ser esta ou "Todas").') : '';
      itemInfo.textContent = escolhido === 'item_ti' ? (nItens ? nItens + ' item(ns) do inventário desta unidade. Os que estão com você aparecem primeiro.' : 'Nenhum item do inventário nesta unidade.') : '';
      // Componente: só em "Máquina / Componentes da máquina" (com ou sem a máquina), todos os da unidade.
      var nComp = filtrarComponentes(un, inicio);
      componenteCampo.hidden = escolhido !== 'maquina';
      if (escolhido !== 'maquina' && componente.value) { componente.value = ''; componente.dispatchEvent(new Event('change')); }
      componenteInfo.textContent = escolhido === 'maquina' && un ? (nComp ? nComp + ' componente(s) desta unidade. Pode escolher com ou sem a máquina.' : 'Nenhum componente cadastrado nesta unidade.') : '';
      ativoInfo.textContent = escolhido === 'ativo' ? (nAtivos ? nAtivos + ' ativo(s) desta unidade (ar-condicionado, compressor…).' : 'Nenhum ativo cadastrado nesta unidade (Ordens de serviço › Ativos).') : '';
      exigirMaquina();
      // "Oferece risco à integridade" não vale para a Tecnologia (escondido e desmarcado).
      var semR = un && semRisco.indexOf(un) >= 0;
      if (risco) {
        risco.hidden = semR;
        var caixa = risco.querySelector('input');
        if (semR && caixa.checked) { caixa.checked = false; caixa.dispatchEvent(new Event('change')); }
      }
    }
    // Em "Máquina / Componentes da máquina" é preciso a máquina OU o componente (sem os dois = "Serviço geral").
    function exigirMaquina() { maquina.required = recurso.value === 'maquina' && !componente.value; }
    componente.addEventListener('change', exigirMaquina);
    recurso.addEventListener('change', function () { aplicarRecurso(false); });
    // Ativo com centro de custo: sugere o dele (pode trocar).
    ativoSel.addEventListener('change', function () {
      var ccAtivo = ativoSel.selectedOptions[0] ? ativoSel.selectedOptions[0].dataset.cc : '';
      if (ccAtivo && !cc.disabled && temOpcao(ccAtivo)) { cc.value = ccAtivo; cc.dispatchEvent(new Event('change')); info.textContent = 'Centro de custo do cadastro do ativo.'; }
    });
    // Item de TI com centro de custo: sugere o dele (pode trocar).
    itemTi.addEventListener('change', function () {
      var ccItem = itemTi.selectedOptions[0] ? itemTi.selectedOptions[0].dataset.cc : '';
      if (ccItem && !cc.disabled && temOpcao(ccItem)) { cc.value = ccItem; cc.dispatchEvent(new Event('change')); info.textContent = 'Centro de custo do cadastro do item.'; }
    });
    var semMaquina = maquina.options[0];
    // Local (09/12/2026): todos os ativos da unidade escolhida (e os de "Todas"); sem unidade, desabilitado como a máquina.
    // Ao escolher um local com CC: sugere o dele, se o CC ainda não veio da máquina, do ativo ou do item de TI (pode trocar).
    var localSel = document.getElementById('ss-local'), localInfo = document.getElementById('ss-local-info'), semLocal = localSel.options[0];
    var filtrarLocais = filtro(localSel);
    function ccDoRecurso() {
      var s = [ativoSel, itemTi].filter(function (x) { return x.value && x.selectedOptions[0] && x.selectedOptions[0].dataset.cc; });
      return s.length > 0;
    }
    // Ferramentaria (17/12/2026): sem o campo Local.
    var localCampo = document.getElementById('ss-local-campo');
    function aplicarLocais(inicio) {
      var un = unidade.value, n = filtrarLocais(un, inicio);
      var semLocalNaUnidade = un === 'ferramentaria';
      localCampo.hidden = semLocalNaUnidade;
      if (semLocalNaUnidade && localSel.value) { localSel.value = ''; }
      localSel.disabled = !un || semLocalNaUnidade;
      semLocal.textContent = un ? 'Sem local específico' : 'Escolha primeiro a unidade';
      localInfo.textContent = un ? (n ? n + ' local(is) desta unidade. Pode ir sozinho ou junto do que foi escolhido acima.' : 'Nenhum local cadastrado nesta unidade (Ordens de serviço › Locais).') : '';
    }
    localSel.addEventListener('change', function () {
      var ccLocal = localSel.selectedOptions[0] ? localSel.selectedOptions[0].dataset.cc : '';
      if (ccLocal && !cc.disabled && !ccDoRecurso() && temOpcao(ccLocal)) { cc.value = ccLocal; cc.dispatchEvent(new Event('change')); info.textContent = 'Centro de custo do cadastro do local.'; }
    });

    function aplicarUnidade(inicio) {
      var un = unidade.value;
      // Prazo de entrega: só na Ferramentaria (obrigatório); as fotos passam a ser o passo 6.
      var prazoEtapa = document.getElementById('ss-prazo-etapa'), prazo = document.getElementById('ss-prazo'), passoFotos = document.getElementById('ss-passo-fotos');
      if (prazoEtapa) { prazoEtapa.hidden = un !== 'ferramentaria'; }
      if (passoFotos) passoFotos.textContent = un === 'ferramentaria' ? '6' : '5';
      var nAreas = filtrarAreas(un, inicio), nMaquinas = filtrarMaquinas(un, inicio);
      area.disabled = !un;
      area.options[0].textContent = un ? 'Escolha a área…' : 'Escolha primeiro a unidade';
      areaInfo.textContent = un && !nAreas ? 'Nenhuma área executante cadastrada nesta unidade.' : '';
      semMaquina.textContent = un ? 'Sem máquina (só o componente)' : 'Escolha primeiro a unidade';
      maquinaInfo.textContent = un ? (nMaquinas ? nMaquinas + ' máquina(s) desta unidade.' : 'Nenhuma máquina cadastrada nesta unidade.') : '';
      if (!inicio && nAreas === 1) { area.value = area.options[1].value; }
    }
    // Tipo: só os da unidade (e o que a SS já é).
    var filtrarTipos = (function () {
      var todas = Array.prototype.slice.call(tipoSs.options);
      return function (un) {
        var atual = tipoSs.value;
        todas.forEach(function (o) { if (o.parentNode) o.remove(); });
        var cabem = todas.filter(function (o) { return o.dataset.fixa || !un || o.dataset.unidades.split(',').indexOf(un) >= 0; });
        cabem.forEach(function (o) { tipoSs.add(o); });
        tipoSs.value = cabem.some(function (o) { return o.value === atual; }) ? atual : (cabem[0] ? cabem[0].value : '');
      };
    })();
    unidade.addEventListener('change', function () { aplicarUnidade(false); aplicarRecurso(false); aplicarLocais(false); filtrarTipos(unidade.value); });
    maquina.addEventListener('change', function () { aplicarMaquina(false); });
    cc.addEventListener('change', function () { if (!cc.disabled && cc.value) info.textContent = cc.value === ccUsuario ? 'Centro de custo do cadastro do solicitante.' : ''; });
    // Solicitante (abrir em nome de outra pessoa): o campo só aparece nas unidades em que o login pode trocar; a lista
    // mostra só quem é Solicitante da unidade escolhida; o CC sugerido passa a ser o do solicitante.
    var campoSol = document.getElementById('ss-solicitante-campo'), sol = document.getElementById('ss-solicitante');
    if (campoSol && sol) {
      var pessoas = Array.prototype.slice.call(sol.options).filter(function (o) { return o.value !== ''; });
      var aplicarSolicitante = function (inicio) {
        var un = unidade.value, atual = sol.value;
        var pode = un && campoSol.dataset.unidades.split(',').indexOf(un) >= 0;
        var eu = un && (campoSol.dataset.eu || '').split(',').indexOf(un) >= 0;
        campoSol.hidden = !pode;
        pessoas.forEach(function (o) { if (o.parentNode) o.remove(); });
        if (pode) pessoas.filter(function (o) { return o.dataset.unidades.split(',').indexOf(un) >= 0; }).forEach(function (o) { sol.add(o); });
        // Mantenedor que não é Solicitante desta unidade: sem "Eu mesmo", escolha obrigatória.
        var opEu = sol.querySelector('option[data-eu-mesmo]');
        if (opEu) opEu.textContent = pode && !eu ? 'Escolha o solicitante…' : 'Eu mesmo — ' + (campoSol.dataset.nome || '');
        sol.required = !!(pode && !eu);
        var ajuda = document.getElementById('ss-solicitante-ajuda');
        if (ajuda) ajuda.textContent = pode && !eu ? 'Você não é solicitante desta unidade: escolha em nome de quem a SS será aberta (solicitantes ativos).' : 'Abrir em nome de outra pessoa (solicitantes ativos desta unidade).';
        sol.value = Array.prototype.some.call(sol.options, function (o) { return o.value === atual; }) ? atual : '';
        if (!inicio || sol.value !== '') sol.dispatchEvent(new Event('change'));
      };
      sol.addEventListener('change', function () {
        ccUsuario = (sol.selectedOptions[0] && sol.selectedOptions[0].dataset.cc) || '';
        aplicarMaquina(false);
      });
      unidade.addEventListener('change', function () { aplicarSolicitante(false); });
      aplicarSolicitante(true);
    }
    aplicarUnidade(true);
    filtrarTipos(unidade.value);
    aplicarRecurso(true);
    aplicarLocais(true);
    aplicarMaquina(true);

    // Os avisos ficam destacados quando marcados.
    document.querySelectorAll('.ss-alerta input').forEach(function (c) {
      var marcar = function () { c.closest('.ss-alerta').classList.toggle('marcado', c.checked); };
      c.addEventListener('change', marcar); marcar();
    });

    // Sugestões do título (10/12/2026): sem unidade, nenhuma; com unidade, primeiro as da máquina e do local escolhidos
    // e depois as gerais da unidade (ou de "Todas"), sem repetir texto — a mesma conta de SugestaoDescricao::escolher.
    var sugestoes = JSON.parse(document.getElementById('ss-sugestoes-dados').textContent || '[]');
    var caixaSug = document.getElementById('ss-sugestoes'), botoesSug = document.getElementById('ss-sugestoes-botoes');
    function aplicarSugestoes() {
      var un = unidade.value;
      var maq = campos.maquina && !campos.maquina.hidden && maquina.value ? parseInt(maquina.value, 10) : null;
      var loc = localSel.value ? parseInt(localSel.value, 10) : null;
      var lista = [], vistos = {};
      function por(t) { var k = t.trim().toLowerCase(); if (!vistos[k]) { vistos[k] = 1; lista.push(t); } }
      if (un) {
        sugestoes.forEach(function (s) { if ((maq && s.maquina_id === maq) || (loc && s.local_id === loc)) por(s.texto); });
        sugestoes.forEach(function (s) { if (!s.maquina_id && !s.local_id && (s.unidade === un || s.unidade === 'ambos')) por(s.texto); });
      }
      botoesSug.textContent = '';
      lista.forEach(function (t) {
        var b = document.createElement('button');
        b.type = 'button'; b.className = 'ss-chip'; b.dataset.sugestao = t; b.textContent = t;
        botoesSug.appendChild(b);
      });
      caixaSug.hidden = lista.length === 0;
    }
    botoesSug.addEventListener('click', function (e) {
      var b = e.target.closest('[data-sugestao]');
      if (!b) return;
      var t = document.getElementById('ss-titulo');
      t.value = b.dataset.sugestao.slice(0, t.maxLength > 0 ? t.maxLength : undefined);
      t.dispatchEvent(new Event('input', { bubbles: true }));
      t.focus();
    });
    [unidade, maquina, localSel].forEach(function (el) { el.addEventListener('change', aplicarSugestoes); });
    recurso.addEventListener('change', aplicarSugestoes);
    aplicarSugestoes();
  })();
</script>
