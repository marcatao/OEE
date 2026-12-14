@extends('layouts.portal')

@section('titulo', 'Importar Biblioteca')

@section('conteudo')
<section class="cartao">
  <p class="trilha">Segurança</p>
  <h1>Importar a Biblioteca da Intranet antiga</h1>
  <p class="suave">Copia a {{ config('biblioteca.nome') }} da Intranet (tabelas <code>INF_BIBLI_LIVRO</code>, <code>_AUTOR</code>,
    <code>_EDITORA</code>, <code>_CATEGORIA</code>, <code>_CAMINHO</code> (localização), <code>_DOADOR</code> e <code>_MOVIMENTO</code>
    (empréstimos)) para as tabelas novas do portal, com as capas. A Intranet só é <strong>lida</strong>.</p>
  <ul class="suave">
    <li><strong>Não duplica:</strong> livros pelo número (<code>CD_LIVRO</code>), empréstimos e cadastros pelo código da Intranet. Pode importar de novo: só traz o que falta.</li>
    <li><strong>Pessoas:</strong> pelo mesmo De-Para da Portaria e do Integra (Segurança › Importar Portaria). Código sem De-Para fica como “Intranet nº …” no empréstimo.</li>
    <li><strong>Empréstimos:</strong> em aberto na Intranet (status A/P) continuam em aberto; dois em aberto do mesmo livro = o mais antigo é encerrado na saída do mais novo.</li>
    <li><strong>Capas:</strong> arquivos <code>{número}.jpg</code> da pasta <code>{{ $pastaCapas }}</code> (o usuário do IIS precisa ler a pasta).
      @if ($buscaWeb) Os livros que ficarem sem capa podem ter a capa buscada na web (marque abaixo; demora mais).@endif</li>
  </ul>
  <p class="{{ $ok ? 'ok' : 'erro' }}"><strong>{{ $ok ? 'Intranet OK' : 'Sem acesso à Intranet' }}:</strong> {{ $mensagem }}</p>
  @unless ($temDePara)
    <p class="texto-alerta">O De-Para das pessoas está vazio: os empréstimos entram sem o usuário do portal. Carregue o De-Para em Segurança › Importar Portaria antes, se puder.</p>
  @endunless
</section>

<section class="cartao">
  <div class="titulo-com-acao">
    <h2>Importação</h2>
    <form method="post" action="{{ route('admin.biblioteca.importar.etapa') }}" data-bib-importar class="filtros">
      @csrf
      @if ($buscaWeb)
        <label class="opcao"><input type="checkbox" name="web" value="1" checked> Buscar na web as capas que faltarem</label>
      @endif
      <button class="botao" type="submit" @disabled(! $ok)>@include('layouts.partials.icone', ['nome' => 'atualizar'])
        <span>{{ $estado && $estado['etapa'] !== 'fim' ? 'Continuar a importação' : 'Importar da Intranet' }}</span></button>
    </form>
  </div>
  <p class="suave">Roda em etapas curtas: <strong>mantenha a página aberta até terminar</strong>. Se fechar, clique de novo: continua sem duplicar.
    Também dá para rodar no servidor: <code>php artisan biblioteca:importar</code>.</p>

  <div class="sinc-progresso" data-bib-progresso aria-live="polite" @if (! $estado) hidden @endif>
    <strong data-titulo>{{ $estado ? (\App\Services\Biblioteca\ImportadorBiblioteca::ETAPAS[$estado['etapa']] ?? '') : '' }}</strong>
    <ul data-contagem>
      @if ($estado)
        @foreach ($estado['contagem'] as $chave => $n)<li>{{ str_replace('_', ' ', $chave) }}: <strong>{{ $n }}</strong></li>@endforeach
      @endif
    </ul>
    @if ($estado && $estado['codigos_sem_de_para'])
      <details><summary>Pessoas da Intranet sem De-Para</summary>
        <small>@foreach ($estado['codigos_sem_de_para'] as $cd => $n){{ $cd }} ({{ $n }})@if (! $loop->last), @endif @endforeach</small></details>
    @endif
  </div>

  @if ($erroConferencia)<p class="erro">{{ $erroConferencia }}</p>@endif
  @if ($conferencia)
    <h3>Conferência</h3>
    <div class="rolagem" tabindex="0" role="region" aria-label="Conferência da biblioteca">
      <table class="tabela">
        <thead><tr><th>Tabela</th><th class="num">Na Intranet</th><th class="num">No portal</th></tr></thead>
        <tbody>
          @foreach ($conferencia as $tabela => $c)
            <tr><td><code>{{ $tabela }}</code></td>
              <td class="num">{{ is_int($c['origem']) ? number_format($c['origem'], 0, ',', '.') : $c['origem'] }}</td>
              <td class="num">{{ number_format($c['portal'], 0, ',', '.') }}</td></tr>
          @endforeach
        </tbody>
      </table>
    </div>
  @endif
</section>
<script src="{{ asset('oee/js/biblioteca.js') }}?v={{ @filemtime(public_path('oee/js/biblioteca.js')) }}" defer></script>
@endsection
