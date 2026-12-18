@extends('layouts.portal')

@section('titulo', 'Aprovadores de compras')

@section('conteudo')
@php($moeda = fn ($v) => \App\Support\Formato::moeda((float) $v))
@php($data = fn ($d) => \App\Services\Compras\PainelPedidosCompra::data($d))
<section class="cartao">
  <p class="trilha">Compras</p>
  <h1>Aprovadores</h1>
  <p class="suave">Aprovadores da alçada dos pedidos de compra no Protheus e o usuário do portal de cada um. O vínculo aparece em
    "Quem pode aprovar" e na alçada de cada pedido. Sem vínculo feito aqui, o portal usa o usuário cujo <strong>ID Protheus</strong>
    é o usuário do aprovador (automático).
    <small>@if ($ultimaSincronizacao)Alçadas sincronizadas com o Protheus em @dataHora($ultimaSincronizacao).@endif</small></p>

  <div class="pc-cartoes">
    <a class="tempo-cartao pc-pendentes {{ $vinculo === '' ? 'ativo' : '' }}" href="{{ route('compras.aprovadores', array_filter(['busca' => $busca])) }}">
      <span class="pc-rotulo">Aprovadores</span><strong>{{ $totais['todos'] }}</strong><small>nas alçadas copiadas</small></a>
    <a class="tempo-cartao pc-aprovados {{ $vinculo === 'com' ? 'ativo' : '' }}" href="{{ route('compras.aprovadores', array_filter(['busca' => $busca, 'vinculo' => 'com'])) }}">
      <span class="pc-rotulo">Com usuário do portal</span><strong>{{ $totais['com'] }}</strong><small>vinculados</small></a>
    <a class="tempo-cartao pc-aprovacao {{ $vinculo === 'sem' ? 'ativo' : '' }}" href="{{ route('compras.aprovadores', array_filter(['busca' => $busca, 'vinculo' => 'sem'])) }}">
      <span class="pc-rotulo">Sem usuário</span><strong>{{ $totais['sem'] }}</strong>
      <small>{{ $totais['sem_aguardando'] }} com pedidos esperando</small></a>
  </div>

  <form class="filtros" method="get" action="{{ route('compras.aprovadores') }}">
    <label class="pcc-centro">Buscar
      <input type="search" name="busca" value="{{ $busca }}" maxlength="60" placeholder="Nome, código, usuário do Protheus ou do portal"></label>
    @if ($vinculo !== '')<input type="hidden" name="vinculo" value="{{ $vinculo }}">@endif
    <button class="botao" type="submit">Buscar</button>
    @if ($busca !== '' || $vinculo !== '')<a class="botao secundario" href="{{ route('compras.aprovadores') }}">Limpar</a>@endif
  </form>
</section>

<section class="cartao">
  @if ($lista->isEmpty())
    <p class="suave">@if ($totais['todos'] === 0)Nenhuma alçada de aprovação sincronizada ainda. Sincronize "Pedidos de compra" em
      Segurança › Banco de dados.@else Nenhum aprovador com esse filtro.@endif</p>
  @else
    <div class="rolagem" tabindex="0" role="region" aria-label="Aprovadores">
    <table class="tabela pca-tabela">
      <thead><tr><th>Aprovador no Protheus</th><th class="num">Esperando aprovação</th><th class="num">Aprovou</th><th>Última aprovação</th><th>Usuário do portal</th></tr></thead>
      <tbody>
      @foreach ($lista as $a)
        <tr id="aprovador-{{ $a['codigo'] }}">
          <td class="quebra"><strong>{{ $a['nome'] }}</strong>
            <br><small class="suave">código {{ $a['codigo'] }}@if ($a['usuarios_protheus']) · usuário Protheus {{ implode(', ', $a['usuarios_protheus']) }}@endif
              @if ($a['grupos']) · grupo {{ implode(', ', $a['grupos']) }}@endif</small></td>
          <td class="num">@if ($a['aguardando']){{ $a['aguardando'] }} {{ $a['aguardando'] === 1 ? 'pedido' : 'pedidos' }}<br><small class="suave">{{ $moeda($a['valor_aguardando']) }}</small>@else — @endif</td>
          <td class="num">{{ $a['aprovados'] ?: '—' }}</td>
          <td>{{ $data($a['ultima_aprovacao']) }}</td>
          <td>
            <form method="post" action="{{ route('compras.aprovadores.vincular') }}" class="pca-vinculo">@csrf
              <input type="hidden" name="codigo" value="{{ $a['codigo'] }}">
              <select name="usuario_id" data-busca aria-label="Usuário do portal de {{ $a['nome'] }}">
                <option value="">— Automático (pelo ID Protheus) —</option>
                @foreach ($usuarios as $u)
                  <option value="{{ $u->id }}" @selected($a['origem'] === 'manual' && (int) $a['usuario']?->id === (int) $u->id)>{{ $u->nome }} · {{ $u->email }}</option>
                @endforeach
              </select>
              <button class="botao secundario pequeno" type="submit">Salvar</button>
            </form>
            <small class="pca-situacao">
              @if ($a['origem'] === 'manual')<span class="pc-situacao pc-aprovado">Vinculado</span> {{ $a['usuario']->nome }}
              @elseif ($a['origem'] === 'id_protheus')<span class="pc-situacao pc-encerrado">Automático</span> {{ $a['usuario']->nome }} (ID Protheus)
              @else<span class="pc-situacao pc-aprovacao">Sem usuário</span>@endif
              @if ($a['alterado_em'])<span class="suave"> · alterado em @dataHora($a['alterado_em'])@if ($a['alterado_por']) por {{ $a['alterado_por'] }}@endif</span>@endif
            </small>
          </td>
        </tr>
      @endforeach
      </tbody>
    </table>
    </div>
  @endif
</section>
@endsection
