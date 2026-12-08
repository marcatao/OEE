{{--
  Aba "Consumo manual" da tela da OP (pedido do usuário em 08/12/2026): o consumo de materiais apontado no aplicativo
  ("Apontar consumo", antes o papel "Requisição de Material"), de todas as máquinas. Resumo por produto, aprovação do
  envio ao Protheus (o envio em si vem depois) e edição/exclusão (só pendente). Regra única: App\Services\ConsumoMateriais.
--}}
@use('App\Models\ConsumoMaterialItem')
@use('App\Support\Formato')
@php
  $u = auth()->user();
  $podeEditarConsumo = $u->pode('apontamentos');
  $podeAprovarConsumo = $u->pode('consumo_materiais_aprovar');
  $ativosConsumo = $consumos->reject(fn ($c) => $c->excluido());
  $pendentesConsumo = $ativosConsumo->where('status_protheus', 'pendente')->count();
  $aprovadosConsumo = $ativosConsumo->whereIn('status_protheus', ['aprovado', 'enviado'])->count();
  $kg = fn ($v) => Formato::quantidade((float) $v).' kg';
  $rotulos = ['consumo_material' => 'Material', 'consumo_master' => 'Master', 'consumo_aditivo' => 'Aditivo', 'consumo_moido' => 'Moído',
      'descarte' => 'Descarte', 'moido_gerado' => 'Moído (saída)', 'sobra_final' => 'Sobra final'];
@endphp

<div class="kpis" style="margin-top:0;margin-bottom:1.25rem">
  <div class="kpi">
    <div class="kpi-icone">@include('layouts.partials.icone', ['nome' => 'caixa'])</div>
    <div><span>Apontamentos</span><strong>{{ $ativosConsumo->count() }}</strong><small>feitos no aplicativo (sem os excluídos)</small></div>
  </div>
  <div class="kpi">
    <div class="kpi-icone">@include('layouts.partials.icone', ['nome' => 'alerta'])</div>
    <div><span>Pendentes de aprovação</span><strong>{{ $pendentesConsumo }}</strong><small>ainda podem ser editados</small></div>
  </div>
  <div class="kpi">
    <div class="kpi-icone">@include('layouts.partials.icone', ['nome' => 'barras'])</div>
    <div><span>Aprovados para o Protheus</span><strong>{{ $aprovadosConsumo }}</strong><small>travados para edição</small></div>
  </div>
</div>

@error('consumo')<p class="aviso erro">{{ $message }}</p>@enderror
@error('itens')<p class="aviso erro">{{ $message }}</p>@enderror

@if ($podeAprovarConsumo && $pendentesConsumo > 0)
  <form method="post" action="{{ route('consumos-materiais.aprovar', $op) }}" class="consumo-aprovar"
        onsubmit="return confirm(@js('Aprovar o envio ao Protheus de '.$pendentesConsumo.' '.($pendentesConsumo === 1 ? 'apontamento pendente' : 'apontamentos pendentes').'? Depois de aprovados, eles não podem mais ser editados no portal nem no aplicativo (dá para desfazer a aprovação enquanto não forem enviados).'))">
    @csrf
    <p><strong>{{ $pendentesConsumo }} {{ $pendentesConsumo === 1 ? 'apontamento pendente' : 'apontamentos pendentes' }}</strong> de aprovação.
      <span class="suave">O envio ao Protheus será feito depois; aprovar só libera e trava os apontamentos.</span></p>
    <button class="botao" type="submit">@include('layouts.partials.icone', ['nome' => 'check']) Aprovar envio ao Protheus</button>
  </form>
@endif

<h3 style="margin-top:0">Resumo por produto</h3>
@if ($resumoConsumo === [])
  <p class="suave">Nenhum consumo apontado nesta OP. O operador aponta pelo aplicativo, na tela da máquina ("Apontar consumo").</p>
@else
  <div class="rolagem" tabindex="0" role="region" aria-label="Resumo do consumo por produto">
  <table class="tabela">
    <thead><tr><th>Produto</th><th class="num">1º turno</th><th class="num">2º turno</th><th class="num">Outros</th>
      <th class="num">− Descarte</th><th class="num">− Moído</th><th class="num">− Sobra final</th><th class="num">= Líquido</th></tr></thead>
    <tbody>
    @foreach ($resumoConsumo as $r)
      <tr>
        <td><code>{{ $r['produto'] }}</code> {{ $r['descricao'] }}<small class="suave"> · {{ $r['apontamentos'] }} {{ $r['apontamentos'] === 1 ? 'apontamento' : 'apontamentos' }}</small></td>
        <td class="num">{{ $kg($r['turno_1']) }}</td>
        <td class="num">{{ $kg($r['turno_2']) }}</td>
        <td class="num suave">{{ $r['outros'] > 0 ? $kg($r['outros']) : '—' }}</td>
        <td class="num">{{ $kg($r['descarte']) }}</td>
        <td class="num">{{ $kg($r['moido_gerado']) }}</td>
        <td class="num">{{ $kg($r['sobra_final']) }}</td>
        <td class="num"><span @class(['consumo-liquido', 'consumo-negativo' => $r['liquido'] < 0])>{{ $kg($r['liquido']) }}</span></td>
      </tr>
    @endforeach
    </tbody>
  </table>
  </div>
  <p class="suave"><small>Conta: (1º turno + 2º turno + outros) − descarte − moído − sobra final, só dos apontamentos não excluídos.
    Consumo do turno = material + master + aditivo + moído. "Outros" = 3º turno ou fora de turno.</small></p>
@endif

<h3 style="margin-top:1.5rem">Apontamentos</h3>
@if ($consumos->isEmpty())
  <p class="suave">Nenhum apontamento.</p>
@else
  <div class="rolagem" tabindex="0" role="region" aria-label="Apontamentos de consumo da OP">
  <table class="tabela perdas-tabela">
    <thead><tr><th>Data</th><th>Turno</th><th>Máquina</th><th>Responsável</th><th>Produtos (kg)</th><th>Observação</th><th>Situação</th><th></th></tr></thead>
    <tbody>
    @foreach ($consumos as $c)
      @php $itens = $c->itens->reject(fn ($i) => $i->zerado()); @endphp
      <tr @class(['perda-excluida' => $c->excluido()])>
        <td>@dataHora($c->apontado_em)</td>
        <td>{{ $c->turno ? $c->turno.'º' : 'fora de turno' }}</td>
        <td>{{ $c->maquina?->codigo ?? '—' }}</td>
        <td>{{ $c->criadoPor?->nome ?? '—' }}<small class="suave">{{ $c->origem === 'aplicativo' ? ' · app' : '' }}</small>
          @if ($c->atualizado_por_id)<small class="suave auditoria-linha">editado por {{ $c->atualizadoPor?->nome ?? '—' }} em @dataHora($c->atualizado_em)</small>@endif</td>
        <td>
          <ul class="consumo-itens">
            @foreach ($itens as $i)
              <li><strong>{{ $i->descricao ?? $i->produto }}</strong>
                <small>{{ collect($rotulos)->map(fn ($rot, $campo) => (float) $i->{$campo} > 0 ? $rot.' '.Formato::quantidade((float) $i->{$campo}) : null)->filter()->implode(' · ') }}</small></li>
            @endforeach
          </ul>
        </td>
        <td>{{ $c->observacao }}</td>
        <td>
          @if ($c->excluido())
            <span class="etiqueta situacao-inativo">Excluído por {{ $c->excluidoPor?->nome ?? '-' }}</span> <small class="suave">@dataHora($c->excluido_em)</small>
          @else
            <span class="etiqueta consumo-status-{{ $c->status_protheus }}">{{ $c->rotuloStatus() }}</span>
            @if ($c->aprovado_em)<small class="suave auditoria-linha">por {{ $c->aprovadoPor?->nome ?? '—' }} em @dataHora($c->aprovado_em)</small>@endif
          @endif
        </td>
        <td>
          @if ($c->editavel() && $podeEditarConsumo)
            <form method="post" action="{{ route('consumos-materiais.destroy', $c->id) }}" onsubmit="return confirm(@js('Excluir este apontamento de consumo? Ele sai do resumo e fica na lista como excluído.'))">
              @csrf @method('delete')
              <button class="botao secundario pequeno" type="submit">@include('layouts.partials.icone', ['nome' => 'lixeira']) Excluir</button>
            </form>
          @elseif ($c->status_protheus === 'aprovado' && ! $c->excluido() && $podeAprovarConsumo)
            <form method="post" action="{{ route('consumos-materiais.desfazer', $c->id) }}" onsubmit="return confirm(@js('Desfazer a aprovação? O apontamento volta para pendente e pode ser editado de novo.'))">
              @csrf
              <button class="botao secundario pequeno" type="submit">Desfazer aprovação</button>
            </form>
          @endif
        </td>
      </tr>
      @if ($c->editavel() && $podeEditarConsumo)
        @php
          // Produtos do formulário: o empenho da OP + os que o apontamento já tem (mesmo fora do empenho).
          $doItem = $c->itens->keyBy(fn ($i) => (string) $i->produto);
          $produtosForm = collect($produtosConsumo)->map(fn ($p) => $p['descricao'] ?? $p['produto'])
              ->union($doItem->map(fn ($i) => $i->descricao ?? $i->produto));
        @endphp
        <tr class="consumo-linha-editar"><td colspan="8">
          <details class="consumo-editar">
            <summary>Editar este apontamento</summary>
            <form method="post" action="{{ route('consumos-materiais.update', $c->id) }}">
              @csrf @method('put')
              <div class="rolagem" tabindex="0" role="region" aria-label="Editar quantidades">
              <table class="tabela">
                <thead><tr><th>Produto</th>@foreach ($rotulos as $rot)<th class="num">{{ $rot }}</th>@endforeach</tr></thead>
                <tbody>
                @foreach ($produtosForm as $codigo => $descricao)
                  <tr>
                    <td><code>{{ $codigo }}</code> {{ $descricao }}<input type="hidden" name="itens[{{ $loop->index }}][produto]" value="{{ $codigo }}"></td>
                    @foreach ($rotulos as $campo => $rot)
                      @php $valor = (float) ($doItem[$codigo]->{$campo} ?? 0); @endphp
                      <td class="num"><input type="text" inputmode="decimal" name="itens[{{ $loop->parent->index }}][{{ $campo }}]"
                        value="{{ $valor > 0 ? Formato::quantidade($valor) : '' }}" placeholder="0" aria-label="{{ $rot }} de {{ $codigo }} (kg)"></td>
                    @endforeach
                  </tr>
                @endforeach
                </tbody>
              </table>
              </div>
              <label class="campo-largo">Observação <input type="text" name="observacao" maxlength="500" value="{{ $c->observacao }}"></label>
              <div class="acoes"><button class="botao" type="submit">Salvar alterações</button></div>
            </form>
          </details>
        </td></tr>
      @endif
    @endforeach
    </tbody>
  </table>
  </div>
@endif
