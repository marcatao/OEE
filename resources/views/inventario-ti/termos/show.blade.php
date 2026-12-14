@extends('layouts.portal')

@section('titulo', $t->numeroFormatado())

@use('App\Services\InventarioTi\TermosResponsabilidade')

@section('conteudo')
{{-- Termo de responsabilidade no modelo do CONTRATO PARTICULAR DE COMODATO da empresa. UM modelo para a tela e a impressão
     (A4 numa folha, @media print do portal.css); o texto e os dados vêm do que foi CONGELADO na geração
     (TermosResponsabilidade::contratoDo) — os termos antigos, sem o texto congelado, mostram o atual. --}}
@php
  $dados = $t->conteudo ?? [];
  $contrato = TermosResponsabilidade::contratoDo($t);
  $quali = $dados['comodatario'] ?? [];
  $nome = mb_strtoupper($t->nome_assinante ?: ($dados['responsavel'] ?? (string) $t->usuario?->nome));
  $dia = \Carbon\Carbon::parse($t->assinado_em ?? $t->criado_em)->setTimezone(config('oee.fuso_exibicao'))->locale('pt_BR');
  $testemunhas = $t->testemunhas->keyBy('ordem');
  // Dado que falta = linha em branco limpa, sem rótulo (para completar à mão, se impresso assim).
  $lacuna = fn ($campo) => filled($quali[$campo] ?? null) ? e($quali[$campo]) : '<span class="termo-lacuna" aria-label="'.e(TermosResponsabilidade::CAMPOS_COMODATARIO[$campo]).' não informado"></span>';
@endphp
<section class="cartao termo">
  <div class="titulo-com-acao nao-imprimir">
    <p class="trilha">Tecnologia › @if (auth()->user()->pode('inventario_ti') && $t->item)<a href="{{ route('inventario-ti.show', $t->item_id) }}">{{ $t->item->codigo() }}</a>@else<a href="{{ route('inventario-ti.meus') }}">Meus equipamentos</a>@endif
      · {{ $t->numeroFormatado() }} <span class="etiqueta ti-termo-{{ $t->status }}">{{ $t->rotuloStatus() }}</span></p>
    <button class="botao secundario" type="button" onclick="window.print()">@include('layouts.partials.icone', ['nome' => 'imprimir']) Imprimir</button>
  </div>
  @include('manutencao._erros')
  @if (! empty($faltasDocumentos))
    {{-- Só para quem gera o termo (Administrador de TI): o que falta e onde completar. --}}
    <div class="aviso alerta nao-imprimir termo-faltas" role="status">
      <strong>Faltam dados para o contrato:</strong>
      <ul>
        @foreach ($faltasDocumentos as $f)
          <li>{{ $f['usuario']?->nome ?? '—' }} ({{ $f['papel'] }}): {{ implode(', ', $f['campos']) }}
            @if ($f['usuario'] && auth()->user()->podeSeguranca())
              — <a href="{{ route('cadastros.usuarios.edit', ['usuario' => $f['usuario']->id, 'documentos' => 1]) }}#dados-documentos">preencher em Dados para documentos</a>
            @endif
          </li>
        @endforeach
      </ul>
      <small>O termo já gerado não muda: o que for preenchido agora vem pronto no formulário de assinatura de cada um e nos próximos termos.</small>
    </div>
  @endif

  <h1>{{ mb_strtoupper($contrato['titulo']) }}</h1>

  <div class="termo-texto">
    <p>Pelo presente instrumento particular de COMODATO, de um lado <strong>{{ $contrato['comodante']['razao_social'] }}</strong>, {{ $contrato['comodante']['qualificacao'] }},
      de ora em diante denominada simplesmente <strong>COMODANTE</strong> e, de outro lado Sr.(a) <strong>{{ $nome }}</strong>, {!! $lacuna('cargo') !!}, {!! $lacuna('nacionalidade') !!},
      portador(a) da Cédula de Identidade nº {!! $lacuna('rg') !!} CPF/MF nº {!! $lacuna('cpf') !!}, residente na {!! $lacuna('endereco') !!},
      de ora em diante denominado(a) simplesmente de <strong>COMODATÁRIO</strong>, tem justo e contratado o seguinte:</p>
    <p>O COMODANTE dá em comodato ao COMODATÁRIO:</p>
    <p class="termo-objeto">{{ $contrato['objeto'] }}</p>
    @foreach ($contrato['clausulas'] as $clausula)<p>{{ $clausula }}</p>@endforeach
    <p>{{ $contrato['fechamento'] }}</p>
    <p class="termo-data">{{ $contrato['cidade'] }}, {{ $dia->translatedFormat('j \d\e F \d\e Y') }}.</p>
  </div>

  <div class="termo-assinaturas">
    <div>
      <small>COMODANTE</small>
      <div class="termo-espaco"></div>
      <div class="termo-linha"></div>
      <strong>{{ $contrato['comodante']['nome_curto'] }}</strong>
      <small class="suave nao-imprimir">Emitido por {{ $t->geradoPor?->nome ?? '—' }} em @dataHora($t->criado_em)</small>
    </div>
    <div>
      <small>COMODATÁRIO</small>
      <div class="termo-espaco">@if ($t->status === 'assinado')<img src="data:image/png;base64,{{ $t->imagem_png }}" alt="Assinatura de {{ $t->nome_assinante }}">@endif</div>
      <div class="termo-linha"></div>
      <strong>{{ $nome }}</strong>
      @if ($t->status === 'assinado')
        <small class="suave">Assinado eletronicamente em @dataHora($t->assinado_em){{ $t->presencial ? ' na presença de '.$t->registradoPor?->nome : ' pelo portal' }}{{ $t->assinado_ip ? ' · IP '.$t->assinado_ip : '' }}</small>
      @endif
    </div>
  </div>
  <p class="termo-testemunhas-titulo"><small>TESTEMUNHAS:</small></p>
  <div class="termo-assinaturas">
    @foreach ([1, 2] as $ordem)
      @php($te = $testemunhas->get($ordem))
      <div>
        <div class="termo-espaco">@if ($te?->assinou())<img src="data:image/png;base64,{{ $te->imagem_png }}" alt="Assinatura de {{ $te->nome }}">@endif</div>
        <div class="termo-linha"></div>
        <span>NOME: {{ mb_strtoupper($te?->nome ?: (string) $te?->usuario?->nome) }}</span>
        <span>RG nº @if (filled($te?->rg)){{ $te->rg }}@else<span class="termo-lacuna" aria-label="RG não informado"></span>@endif</span>
        @if ($te?->assinou())
          <small class="suave">Assinado eletronicamente em @dataHora($te->assinado_em){{ $te->presencial ? ' na presença de '.$te->registradoPor?->nome : ' pelo portal' }}</small>
        @elseif ($te)
          <small class="suave nao-imprimir">Aguardando a assinatura da testemunha</small>
        @else
          <small class="suave nao-imprimir">Testemunha {{ $ordem }} não definida</small>
        @endif
      </div>
    @endforeach
  </div>

  @if ($t->status === 'cancelado')
    <p class="erro">Termo cancelado em @dataHora($t->cancelado_em){{ $t->motivo_cancelamento ? ' — '.$t->motivo_cancelamento : '' }}.</p>
  @else
    {{-- Cada pessoa assina SÓ por ela mesma, com o próprio login: o comodatário no lugar dele, cada testemunha no dela. --}}
    @if ($podeAssinar)
      @include('inventario-ti.termos._form-comodatario')
    @endif
    @foreach ($testemunhas as $te)
      @if (! $te->assinou() && (int) $te->usuario_id === (int) auth()->id())
        @include('inventario-ti.termos._form-testemunha')
      @endif
    @endforeach
    @php($faltam = collect([$t->status === 'pendente' ? $t->usuario?->nome.' (comodatário)' : null])
      ->merge($testemunhas->reject->assinou()->map(fn ($te) => $te->usuario?->nome.' (testemunha '.$te->ordem.')'))->filter())
    @if ($faltam->isNotEmpty())
      <p class="suave nao-imprimir">Aguardando a assinatura de {{ $faltam->implode(', ') }} — cada um assina pelo portal com o próprio login (aviso no topo e em "Meus equipamentos").</p>
    @endif

    @if ($podeAnular)
      {{-- Só o Administrador de TI anula; depois gera um termo novo na tela do item (escolhendo as testemunhas). --}}
      <details class="termo-presencial nao-imprimir">
        <summary>Anular este termo</summary>
        <form method="post" action="{{ route('inventario-ti.termos.anular', $t) }}" class="formulario-vertical termo-assinar"
          onsubmit="return confirm('Anular o termo {{ $t->numeroFormatado() }}? Ele fica cancelado, com as assinaturas, para consulta.')">
          @csrf
          <p class="suave">Use quando os dados estão errados ou alguém assinou errado. Nada é apagado: este termo fica cancelado com o motivo.
            Depois, gere um termo novo na tela do item, escolhendo as testemunhas.</p>
          <label class="largo">Motivo <input name="motivo" maxlength="200" required placeholder="Ex.: dados do equipamento errados"></label>
          <div class="acoes"><button class="botao secundario" type="submit">Anular termo</button></div>
        </form>
      </details>
    @endif
  @endif
</section>
@endsection
