@extends('layouts.portal')

@section('titulo', 'Conferir visibilidade do Integra')

@section('conteudo')
<section class="cartao">
  <p class="trilha">Segurança › <a href="{{ route('admin.integra.importar') }}">Importar Integra</a></p>
  <h1>Conferir quem vê o quê</h1>
  <p class="suave">Escolha uma pessoa: a tela compara as postagens publicadas que ela vê <strong>hoje na Intranet</strong> (a mesma
    regra de lá: autora, postagem para o grupo 33 ou membro de um grupo da postagem) com as que ela verá <strong>no portal</strong>
    (público pelos grupos do Entra ID do De-Para). Use antes de liberar a produção: o ideal é nenhuma diferença.</p>
  <form method="get" action="{{ route('admin.integra.visibilidade') }}" class="filtros">
    <label>Pessoa
      <select name="usuario" data-busca required data-rotulo="Pessoa">
        <option value="">Escolha…</option>
        @foreach ($usuarios as $x)
          <option value="{{ $x->id }}" @selected((int) $usuario?->id === (int) $x->id)>{{ $x->nome }} — {{ $x->email }}</option>
        @endforeach
      </select></label>
    <button class="botao" type="submit">Conferir</button>
  </form>
</section>

@if ($erro)
  <section class="cartao"><p class="erro">{{ $erro }}</p></section>
@elseif ($resultado)
  @php
    $semDiferenca = $resultado['so_intranet'] === [] && $resultado['so_portal'] === [];
  @endphp
  <section class="cartao">
    <h2>{{ $usuario->nome }}</h2>
    @if ($resultado['codigos'] === [])
      <p class="texto-alerta"><strong>Sem De-Para:</strong> nenhum código da Intranet está ligado a esta pessoa (planilha de usuários).
        Na Intranet ela só veria as postagens para o grupo 33.</p>
    @else
      <p class="suave">Código(s) na Intranet: {{ implode(', ', $resultado['codigos']) }}</p>
    @endif
    <div class="kpis">
      <div class="kpi"><span>Vê na Intranet</span><strong>{{ number_format($resultado['intranet'], 0, ',', '.') }}</strong></div>
      <div class="kpi"><span>Vê no portal</span><strong>{{ number_format($resultado['portal'], 0, ',', '.') }}</strong></div>
      <div class="kpi"><span>Iguais</span><strong>{{ number_format($resultado['iguais'], 0, ',', '.') }}</strong></div>
      <div class="kpi"><span>Ainda não importadas</span><strong>{{ number_format($resultado['nao_importadas'], 0, ',', '.') }}</strong></div>
    </div>
    @if ($semDiferenca)
      <p class="ok"><strong>Tudo certo:</strong> a pessoa vê no portal exatamente as postagens importadas que via na Intranet.</p>
    @endif
  </section>

  @foreach ([['so_intranet', 'Via na Intranet e NÃO verá no portal', 'Acerte o De-Para do grupo (planilha de grupos) ou peça a inclusão da pessoa no grupo do Entra ID; depois "Aplicar nas postagens".'],
             ['so_portal', 'Verá no portal e NÃO via na Intranet', 'O grupo do Entra ID ligado ao grupo da Intranet tem mais gente que o grupo antigo. Confira se está certo.']] as [$chave, $titulo, $dica])
    @continue($resultado[$chave] === [])
    <section class="cartao">
      <h2>{{ $titulo }} ({{ count($resultado[$chave]) }})</h2>
      <p class="suave">{{ $dica }}</p>
      <div class="rolagem" tabindex="0" role="region" aria-label="{{ $titulo }}">
        <table class="tabela">
          <thead><tr><th class="num">Postagem</th><th>Motivo</th></tr></thead>
          <tbody>
            @foreach ($resultado[$chave] as $linha)
              <tr><td class="num"><a href="{{ route('integra.show', $linha['id']) }}">{{ $linha['id'] }}</a></td><td>{{ $linha['motivo'] }}</td></tr>
            @endforeach
          </tbody>
        </table>
      </div>
    </section>
  @endforeach
@endif
@endsection
