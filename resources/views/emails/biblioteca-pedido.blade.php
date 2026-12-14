@extends('emails.layout', ['topo' => config('biblioteca.nome')])

@section('corpo')
<p style="margin:0 0 12px;font-size:18px;font-weight:600;">Novo pedido de livro</p>
<p style="margin:0 0 14px;"><strong>{{ $leitor?->nome ?? 'Um colaborador' }}</strong> pediu um livro da biblioteca. Separe o livro e registre o empréstimo no Balcão.</p>

<table cellpadding="6" cellspacing="0" style="border-collapse:collapse;width:100%;font-size:14px;">
  <tr><td style="color:#5b6b62;width:38%;">Livro</td><td><strong>{{ $livro->tituloCompleto() }}</strong></td></tr>
  <tr><td style="color:#5b6b62;">Número</td><td>{{ $livro->codigoFormatado() }}</td></tr>
  @if ($livro->autor)<tr><td style="color:#5b6b62;">Autor</td><td>{{ $livro->autor->nome }}</td></tr>@endif
  @if ($livro->editora)<tr><td style="color:#5b6b62;">Editora</td><td>{{ $livro->editora->nome }}</td></tr>@endif
  @if ($livro->categoria)<tr><td style="color:#5b6b62;">Categoria</td><td>{{ $livro->categoria->nome }}</td></tr>@endif
  <tr><td style="color:#5b6b62;">Onde está</td><td>{{ $livro->localizacao?->nome ?? 'Localização não informada' }}</td></tr>
  <tr><td style="color:#5b6b62;">Pedido por</td><td>{{ $leitor?->nome ?? '—' }}@if ($leitor?->cargo || $leitor?->setor) — {{ collect([$leitor->cargo, $leitor->setor])->filter()->join(', ') }}@endif</td></tr>
  @if ($leitor)<tr><td style="color:#5b6b62;">E-mail</td><td>{{ $leitor->email_contato ?: $leitor->email }}</td></tr>@endif
  <tr><td style="color:#5b6b62;">Data do pedido</td><td>@dataHora($reserva->criado_em)</td></tr>
  @if ($reserva->observacao)<tr><td style="color:#5b6b62;">Observação</td><td>{{ $reserva->observacao }}</td></tr>@endif
  @if ($fila > 1)<tr><td style="color:#5b6b62;">Pedidos esperando este livro</td><td>{{ $fila }}</td></tr>@endif
</table>

<p style="margin:16px 0 0;"><a href="{{ route('biblioteca.livro', $livro) }}">Abrir o livro e emprestar</a> · <a href="{{ route('biblioteca.gestao.painel') }}">Balcão da biblioteca</a></p>
<p style="margin:12px 0 0;font-size:12px;color:#5b6b62;">Responder este e-mail fala direto com quem pediu. Aviso da biblioteca (pode ser desligado no Balcão).</p>
@endsection
