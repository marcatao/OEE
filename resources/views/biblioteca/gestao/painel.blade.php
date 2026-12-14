@extends('layouts.portal')

@section('titulo', 'Balcão · Biblioteca')

@section('conteudo')
{{-- Balcão da biblioteca (Gestão de RH): emprestar rápido, atrasados, reservas esperando e o que está emprestado. --}}
<div class="bib">
  @include('biblioteca._nav')

  <div class="bib-kpis">
    <div class="kpi"><span class="kpi-icone">@include('layouts.partials.icone', ['nome' => 'livro'])</span>
      <div><span>No acervo</span><strong>{{ number_format($numeros['acervo'], 0, ',', '.') }}</strong></div></div>
    <div class="kpi"><span class="kpi-icone">@include('layouts.partials.icone', ['nome' => 'check'])</span>
      <div><span>Disponíveis</span><strong>{{ number_format($numeros['disponiveis'], 0, ',', '.') }}</strong></div></div>
    <a class="kpi" href="{{ route('biblioteca.gestao.emprestimos', ['situacao' => 'abertos']) }}"><span class="kpi-icone">@include('layouts.partials.icone', ['nome' => 'usuarios'])</span>
      <div><span>Emprestados</span><strong>{{ $numeros['emprestados'] }}</strong></div></a>
    <a class="kpi" href="{{ route('biblioteca.gestao.emprestimos', ['situacao' => 'atrasados']) }}"><span class="kpi-icone {{ $numeros['atrasados'] ? 'alerta' : '' }}">@include('layouts.partials.icone', ['nome' => 'alerta'])</span>
      <div><span>Atrasados</span><strong>{{ $numeros['atrasados'] }}</strong></div></a>
    <div class="kpi"><span class="kpi-icone">@include('layouts.partials.icone', ['nome' => 'sino'])</span>
      <div><span>Reservas esperando</span><strong>{{ $reservas->count() }}</strong></div></div>
  </div>

  <section class="cartao" aria-labelledby="bib-rapido">
    <h2 id="bib-rapido">Emprestar</h2>
    <form method="post" action="{{ route('biblioteca.gestao.emprestar') }}" class="bib-form-linha">
      @csrf
      <input type="hidden" name="voltar" value="painel">
      <label class="bib-form-largo">Livro (só os disponíveis)
        <select name="livro_id" data-busca required data-rotulo="Livro">
          <option value="">Digite o título ou o número…</option>
          @foreach ($disponiveis as $l)
            <option value="{{ $l->id }}" @selected((int) old('livro_id') === (int) $l->id)>{{ $l->codigoFormatado() }} — {{ $l->titulo }}{{ $l->autor ? ' — '.$l->autor->nome : '' }}</option>
          @endforeach
        </select>
      </label>
      <label class="bib-form-largo">Para quem
        <select name="usuario_id" data-busca required data-rotulo="Para quem">
          <option value="">Escolha a pessoa…</option>
          @foreach ($leitores as $p)
            <option value="{{ $p->id }}" @selected((int) old('usuario_id') === (int) $p->id)>{{ $p->nome }}</option>
          @endforeach
        </select>
      </label>
      <button class="botao" type="submit">@include('layouts.partials.icone', ['nome' => 'livro']) Emprestar</button>
    </form>
    <p class="suave"><small>{{ $regras }}</small></p>
  </section>

  @if ($reservas->isNotEmpty())
    <section class="cartao" aria-labelledby="bib-reservas">
      <h2 id="bib-reservas">Reservas esperando</h2>
      <ul class="bib-lista">
        @foreach ($reservas as $r)
          @php($livroR = $r->livro)
          <li>
            <a href="{{ route('biblioteca.livro', $livroR) }}" class="bib-lista-livro">
              @include('biblioteca._capa', ['livro' => $livroR, 'classe' => 'mini'])
              <span><strong>{{ $livroR->titulo }}</strong><small class="suave">Nº {{ $livroR->codigoFormatado() }}</small></span>
            </a>
            <span class="bib-lista-quem">{{ $r->usuario?->nome }}<small class="suave">reservou @dataHora($r->criado_em)</small></span>
            @include('biblioteca._situacao', ['livro' => $livroR])
            <span class="bib-lista-acoes">
              @if ($livroR->disponivel())
                <form method="post" action="{{ route('biblioteca.gestao.emprestar') }}">
                  @csrf
                  <input type="hidden" name="voltar" value="painel">
                  <input type="hidden" name="livro_id" value="{{ $livroR->id }}">
                  <input type="hidden" name="usuario_id" value="{{ $r->usuario_id }}">
                  <button class="botao pequeno" type="submit">Emprestar para {{ \Illuminate\Support\Str::before(trim((string) $r->usuario?->nome).' ', ' ') }}</button>
                </form>
              @endif
              <form method="post" action="{{ route('biblioteca.reservas.cancelar', $r) }}" data-confirmar-envio="Cancelar a reserva de {{ $r->usuario?->nome }}?">
                @csrf @method('DELETE')
                <button class="botao secundario pequeno" type="submit">Cancelar</button>
              </form>
            </span>
          </li>
        @endforeach
      </ul>
    </section>
  @endif

  <section class="cartao" aria-labelledby="bib-abertos">
    <div class="titulo-com-acao">
      <h2 id="bib-abertos">Emprestados agora</h2>
      <a class="botao secundario pequeno" href="{{ route('biblioteca.gestao.emprestimos') }}">Todos os empréstimos</a>
    </div>
    @if ($abertos->isEmpty())
      <p class="suave">Nenhum livro emprestado agora.</p>
    @else
      <ul class="bib-lista">
        @foreach ($abertos as $e)
          @php($faltam = $e->diasParaDevolver())
          <li @class(['atrasado' => $faltam < 0])>
            <a href="{{ route('biblioteca.livro', $e->livro) }}" class="bib-lista-livro">
              @include('biblioteca._capa', ['livro' => $e->livro, 'classe' => 'mini'])
              <span><strong>{{ $e->livro->titulo }}</strong><small class="suave">Nº {{ $e->livro->codigoFormatado() }}</small></span>
            </a>
            <span class="bib-lista-quem">{{ $e->nomeLeitor() }}<small class="suave">saiu @dataHora($e->saida_em)</small></span>
            <span @class(['bib-prazo', 'erro' => $faltam < 0, 'texto-alerta' => $faltam >= 0 && $faltam <= 2])>
              @if ($faltam < 0)
                {{ -$faltam }} {{ -$faltam === 1 ? 'dia' : 'dias' }} de atraso
              @elseif ($faltam === 0)
                Vence hoje
              @else
                até {{ $e->devolucao_prevista->format('d/m') }} ({{ $faltam }} d)
              @endif
            </span>
            <span class="bib-lista-acoes">
              <a class="botao pequeno" href="{{ route('biblioteca.livro', $e->livro) }}#bib-balcao-titulo">Devolver / prorrogar</a>
            </span>
          </li>
        @endforeach
      </ul>
    @endif
  </section>

  <section class="cartao bib-avisos" id="bib-avisos" aria-labelledby="bib-avisos-titulo">
    <div class="titulo-com-acao">
      <div>
        <h2 id="bib-avisos-titulo">Notificações da biblioteca</h2>
        <p class="suave">Toda <strong>segunda-feira às 08:00</strong>: a Gestão de RH ({{ $gestaoRh->count() }} {{ $gestaoRh->count() === 1 ? 'pessoa' : 'pessoas' }})
          recebe a lista dos livros com devolução atrasada e cada leitor atrasado recebe o lembrete para devolver — por e-mail e pelo Teams.
          Desligar aqui também tira os avisos da biblioteca do sino de todos.</p>
      </div>
      <span @class(['etiqueta', 'bib-sit', 'bib-sit-disponivel' => $configuracao->aviso_atrasos_ativo, 'bib-sit-indisponivel' => ! $configuracao->aviso_atrasos_ativo])>
        {{ $configuracao->aviso_atrasos_ativo ? 'Ligadas' : 'Desligadas' }}</span>
    </div>
    <div class="acoes">
      <form method="post" action="{{ route('biblioteca.gestao.avisos') }}"
            data-confirmar-envio="{{ $configuracao->aviso_atrasos_ativo ? 'Desligar as notificações da biblioteca para todos?' : 'Ligar as notificações da biblioteca?' }}">
        @csrf
        <input type="hidden" name="ativo" value="{{ $configuracao->aviso_atrasos_ativo ? 0 : 1 }}">
        <button @class(['botao', 'secundario' => $configuracao->aviso_atrasos_ativo]) type="submit">
          @include('layouts.partials.icone', ['nome' => 'sino']) {{ $configuracao->aviso_atrasos_ativo ? 'Desligar notificações' : 'Ligar notificações' }}</button>
      </form>
      @if ($configuracao->aviso_atrasos_ativo)
        <form method="post" action="{{ route('biblioteca.gestao.avisos.enviar') }}" data-confirmar-envio="Enviar agora o aviso dos livros atrasados?">
          @csrf
          <button class="botao secundario" type="submit">@include('layouts.partials.icone', ['nome' => 'envelope']) Enviar agora</button>
        </form>
      @endif
    </div>
    @if ($configuracao->aviso_atrasos_resultado)
      <p class="suave"><small>Último envio{{ $configuracao->aviso_atrasos_enviado_em ? ' em ' : '' }}@if ($configuracao->aviso_atrasos_enviado_em)@dataHora($configuracao->aviso_atrasos_enviado_em)@endif: {{ $configuracao->aviso_atrasos_resultado }}</small></p>
    @endif
  </section>

  @if ($devolvidos->isNotEmpty())
    <section class="cartao" aria-labelledby="bib-devolvidos">
      <h2 id="bib-devolvidos">Devolvidos por último</h2>
      <div class="rolagem" tabindex="0" role="region" aria-label="Devolvidos por último">
        <table class="tabela">
          <thead><tr><th>Livro</th><th>Leitor</th><th>Devolvido</th><th class="num">Multa</th></tr></thead>
          <tbody>
            @foreach ($devolvidos as $d)
              <tr>
                <td class="quebra"><a href="{{ route('biblioteca.livro', $d->livro) }}">{{ $d->livro->titulo }}</a></td>
                <td>{{ $d->nomeLeitor() }}</td>
                <td>@dataHora($d->devolvido_em)</td>
                <td class="num">{{ (float) $d->multa > 0 ? 'R$ '.number_format((float) $d->multa, 2, ',', '.') : '—' }}</td>
              </tr>
            @endforeach
          </tbody>
        </table>
      </div>
    </section>
  @endif
</div>
@endsection
